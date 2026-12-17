<?php
namespace App\Models;

use App\Core\Env;
use PDO;

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/Worklog.php';
require_once dirname(__DIR__) . '/core/Env.php';

/** OAuth 2.1 clients, codes and tokens for the MCP server. Only the workLOG owner can hold a token. */
class OAuth extends BaseModel {
    public const ACCESS_SECONDS = 3600;
    private const CODE_SECONDS = 600;
    private const REFRESH_DAYS = 30;
    /** Parallel refreshes can send the previous token; a later replay is treated as theft. */
    private const REPLAY_GRACE_SECONDS = 60;
    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';
    private const LOOPBACK = '~^http://(localhost|127\.0\.0\.1)(?::\d{1,5})?/callback$~D';

    /**
     * Claude's published client documents, pinned so the server never fetches a
     * caller-supplied URL. Any other client uses dynamic registration.
     */
    private const PUBLISHED = [
        'https://claude.ai/oauth/mcp-oauth-client-metadata' => ['Claude', [self::CALLBACK]],
        'https://claude.ai/oauth/claude-code-client-metadata' => ['Claude Code', ['http://localhost/callback', 'http://127.0.0.1/callback']],
    ];

    public function __construct() {
        parent::__construct();
        if (!$this->db) throw new \RuntimeException('Sign-in is unavailable.', 503);
    }

    public static function enabled(): bool {
        return Env::bool('MCP_ENABLED', false) && Worklog::ownerId() > 0;
    }

    /** Public origin plus base path. Also the OAuth issuer. */
    public static function issuer(): string {
        return rtrim((string) Env::required('APP_URL'), '/') . Env::get('APP_BASE_URL', '');
    }

    public static function resource(): string {
        return self::issuer() . '/mcp';
    }

    private function run(string $sql, array $values = []): \PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($values);
        return $stmt;
    }

    /** Sessions are not involved: checks configuration and the live account. */
    public function isOwner(int $userId): bool {
        return $userId > 0 && $userId === Worklog::ownerId()
            && (bool) $this->run("SELECT 1 FROM users WHERE id=? AND role='admin' AND is_active=1", [$userId])->fetchColumn();
    }

    // ---------- clients ----------

    public function client(string $id): ?array {
        if (isset(self::PUBLISHED[$id])) {
            return ['client_id' => $id, 'name' => self::PUBLISHED[$id][0], 'redirect_uris' => self::PUBLISHED[$id][1]];
        }
        $row = $this->run('SELECT client_id,name,redirect_uris FROM oauth_clients WHERE client_id=? AND revoked_at IS NULL', [$id])->fetch(PDO::FETCH_ASSOC);
        return $row ? ['redirect_uris' => json_decode($row['redirect_uris'], true)] + $row : null;
    }

    public static function isLoopback(string $uri): bool {
        return preg_match(self::LOOPBACK, $uri) === 1;
    }

    /** Exact match, except that the port of a loopback address is chosen per session. */
    public static function redirectAllowed(array $client, string $uri): bool {
        if (in_array($uri, $client['redirect_uris'], true)) return true;
        if (!preg_match(self::LOOPBACK, $uri, $wanted)) return false;
        foreach ($client['redirect_uris'] as $registered) {
            if (preg_match(self::LOOPBACK, $registered, $known) && $known[1] === $wanted[1]) return true;
        }
        return false;
    }

    public function register($name, $uris): array {
        if (!is_array($uris) || !$uris || !array_is_list($uris) || count($uris) > 5) throw new \InvalidArgumentException('invalid_redirect_uri');
        foreach ($uris as $uri) {
            if (!is_string($uri) || ($uri !== self::CALLBACK && !self::isLoopback($uri))) throw new \InvalidArgumentException('invalid_redirect_uri');
        }
        $name = is_string($name) ? mb_substr(trim($name), 0, 100) : '';
        $client = ['client_id' => bin2hex(random_bytes(16)), 'name' => $name !== '' ? $name : 'Unnamed app', 'redirect_uris' => $uris];
        // Registration is open, so drop clients that never finished connecting.
        $this->run('DELETE FROM oauth_clients WHERE created_at < UTC_TIMESTAMP() - INTERVAL 30 DAY
            AND NOT EXISTS (SELECT 1 FROM oauth_tokens t WHERE t.client_id=oauth_clients.client_id)');
        $this->run('INSERT INTO oauth_clients (client_id,name,redirect_uris,created_at) VALUES (?,?,?,UTC_TIMESTAMP())',
            [$client['client_id'], $client['name'], json_encode($uris, JSON_UNESCAPED_SLASHES)]);
        return $client;
    }

    // ---------- codes and tokens ----------

    public function issueCode(string $clientId, int $userId, string $redirect, string $challenge, string $scope): string {
        $code = bin2hex(random_bytes(32));
        $this->run('DELETE FROM oauth_codes WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        $this->run('INSERT INTO oauth_codes (code_hash,client_id,user_id,redirect_uri,code_challenge,resource,scope,expires_at)
            VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP() + INTERVAL ' . self::CODE_SECONDS . ' SECOND)',
            [hash('sha256', $code), $clientId, $userId, $redirect, $challenge, self::resource(), $scope]);
        return $code;
    }

    /** Returns new tokens, or null when the grant is not valid. */
    public function redeemCode(string $code, string $clientId, string $redirect, string $verifier): ?array {
        $hash = hash('sha256', $code);
        $row = $this->run('SELECT *, expires_at > UTC_TIMESTAMP() AS fresh FROM oauth_codes WHERE code_hash=?', [$hash])->fetch(PDO::FETCH_ASSOC);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!$row || $row['client_id'] !== $clientId || $row['redirect_uri'] !== $redirect
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) || !hash_equals($row['code_challenge'], $challenge)) return null;
        // Marking it used in one statement lets only one of two racing requests win.
        $claimed = $this->run('UPDATE oauth_codes SET used_at=UTC_TIMESTAMP() WHERE code_hash=? AND used_at IS NULL', [$hash])->rowCount() === 1;
        if (!$claimed) {
            $this->run('UPDATE oauth_tokens SET revoked_at=UTC_TIMESTAMP() WHERE code_hash=? AND revoked_at IS NULL', [$hash]);
            return null;
        }
        $client = $this->client($clientId);
        if (!$row['fresh'] || !$client || $row['resource'] !== self::resource() || !$this->isOwner((int) $row['user_id'])) return null;
        [$access, $refresh] = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];
        $this->run('INSERT INTO oauth_tokens (client_id,client_name,user_id,scope,resource,code_hash,token_hash,refresh_hash,access_expires_at,refresh_expires_at,created_at)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP() + INTERVAL ' . self::ACCESS_SECONDS . ' SECOND,UTC_TIMESTAMP() + INTERVAL ' . self::REFRESH_DAYS . ' DAY,UTC_TIMESTAMP())',
            [$clientId, $client['name'], $row['user_id'], $row['scope'], $row['resource'], $hash, hash('sha256', $access), hash('sha256', $refresh)]);
        return ['access_token' => $access, 'refresh_token' => $refresh, 'scope' => $row['scope']];
    }

    public function refresh(string $token, string $clientId): ?array {
        $hash = hash('sha256', $token);
        $this->db->beginTransaction();
        try {
            $row = $this->run('SELECT * FROM oauth_tokens WHERE refresh_hash=? AND client_id=? AND revoked_at IS NULL AND refresh_expires_at > UTC_TIMESTAMP() FOR UPDATE',
                [$hash, $clientId])->fetch(PDO::FETCH_ASSOC);
            $result = null;
            if (!$row) {
                $this->run('UPDATE oauth_tokens SET revoked_at=UTC_TIMESTAMP() WHERE previous_refresh_hash=? AND client_id=? AND revoked_at IS NULL
                    AND rotated_at < UTC_TIMESTAMP() - INTERVAL ' . self::REPLAY_GRACE_SECONDS . ' SECOND', [$hash, $clientId]);
            } elseif ($row['resource'] === self::resource() && $this->isOwner((int) $row['user_id'])) {
                [$access, $refresh] = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];
                $this->run('UPDATE oauth_tokens SET token_hash=?,refresh_hash=?,previous_refresh_hash=?,rotated_at=UTC_TIMESTAMP(),
                    access_expires_at=UTC_TIMESTAMP() + INTERVAL ' . self::ACCESS_SECONDS . ' SECOND,
                    refresh_expires_at=UTC_TIMESTAMP() + INTERVAL ' . self::REFRESH_DAYS . ' DAY WHERE id=?',
                    [hash('sha256', $access), hash('sha256', $refresh), $hash, $row['id']]);
                $result = ['access_token' => $access, 'refresh_token' => $refresh, 'scope' => $row['scope']];
            }
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Returns the connection ID, or null when the access token is not valid. */
    public function authenticate(string $token): ?int {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $row = $this->run('SELECT id,user_id FROM oauth_tokens WHERE token_hash=? AND resource=? AND revoked_at IS NULL AND access_expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $token), self::resource()])->fetch(PDO::FETCH_ASSOC);
        if (!$row || !$this->isOwner((int) $row['user_id'])) return null;
        $this->run('UPDATE oauth_tokens SET last_used_at=UTC_TIMESTAMP() WHERE id=?', [$row['id']]);
        return (int) $row['id'];
    }

    public function revokeToken(string $token, string $clientId): void {
        $hash = hash('sha256', $token);
        $this->run('UPDATE oauth_tokens SET revoked_at=UTC_TIMESTAMP() WHERE (token_hash=? OR refresh_hash=?) AND client_id=? AND revoked_at IS NULL', [$hash, $hash, $clientId]);
    }

    // ---------- admin ----------

    public function connections(int $userId): array {
        return $this->run('SELECT id,client_name,client_id,created_at,last_used_at FROM oauth_tokens
            WHERE user_id=? AND revoked_at IS NULL AND refresh_expires_at > UTC_TIMESTAMP() ORDER BY created_at DESC', [$userId])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function revokeConnection(int $id, int $userId): void {
        $this->run('UPDATE oauth_tokens SET revoked_at=UTC_TIMESTAMP() WHERE id=? AND user_id=? AND revoked_at IS NULL', [$id, $userId]);
    }
}
