<?php
namespace App\Controllers;

use App\Core\Mcp\Audit;
use App\Core\Session;
use App\Core\WorklogRateLimit;
use App\Models\OAuth;
use App\Models\Worklog;

require_once dirname(__DIR__) . '/models/OAuth.php';
require_once dirname(__DIR__) . '/core/WorklogRateLimit.php';
require_once dirname(__DIR__) . '/core/Mcp/Audit.php';
require_once dirname(__DIR__) . '/config/config.php';

/** OAuth 2.1 sign-in for the MCP server: authorization code with PKCE, public clients only. */
final class OauthController extends BaseController {
    private const AUTHORIZE_FIELDS = ['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope'];

    public function __construct() {
        if (!OAuth::enabled()) {
            http_response_code(404);
            exit('Page not found.');
        }
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
    }

    // ---------- discovery ----------

    public function resource(): void {
        $this->json(['resource' => OAuth::resource(), 'authorization_servers' => [OAuth::issuer()],
            'scopes_supported' => ['mcp', 'offline_access'], 'bearer_methods_supported' => ['header'], 'resource_name' => 'vuyanimagibisela.co.za']);
    }

    public function metadata(): void {
        $base = OAuth::issuer();
        $this->json([
            'issuer' => $base,
            'authorization_endpoint' => "$base/oauth/authorize",
            'token_endpoint' => "$base/oauth/token",
            'registration_endpoint' => "$base/oauth/register",
            'revocation_endpoint' => "$base/oauth/revoke",
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'client_id_metadata_document_supported' => true,
            'scopes_supported' => ['mcp', 'offline_access'],
        ]);
    }

    // ---------- browser ----------

    public function authorize(): void {
        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        if (!$post && $_SERVER['REQUEST_METHOD'] !== 'GET') $this->methodNotAllowed('GET, POST');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
        try {
            $this->limit('authorize', 120);
            $oauth = new OAuth();
            $request = [];
            foreach (self::AUTHORIZE_FIELDS as $name) $request[$name] = $this->input($post ? $_POST : $_GET, $name);
            $client = $oauth->client($request['client_id']);
            // Until both are known to be good, errors must not be sent to the redirect address.
            if (!$client) $this->page(400, 'This app is not recognised. Remove the connector in Claude and add it again.');
            if (!OAuth::redirectAllowed($client, $request['redirect_uri'])) $this->page(400, 'This app asked to send you to an address that is not allowed.');

            if ($request['response_type'] !== 'code') $this->back($request, ['error' => 'unsupported_response_type']);
            if ($request['code_challenge_method'] !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $request['code_challenge'])) {
                $this->back($request, ['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.']);
            }
            if ($request['resource'] !== '' && rtrim($request['resource'], '/') !== OAuth::resource()) $this->back($request, ['error' => 'invalid_target']);

            if (!Session::isAuthenticated()) {
                // Carried in the URL: an expired session is destroyed during this same request.
                $return = BASE_URL . '/oauth/authorize?' . http_build_query(array_filter($request, fn($value) => $value !== ''));
                header('Location: ' . BASE_URL . '/auth?return=' . urlencode($return));
                return;
            }
            $userId = (int) Session::getUserId();
            if (!Worklog::allowed() || !$oauth->isOwner($userId)) {
                Audit::write(null, 'authorize', 'denied');
                $this->page(403, 'Only the owner of this site can connect Claude to it. Sign in with the owner account and try again.');
            }
            if (!$post) {
                $this->page(200, null, ['client' => $client, 'request' => $request, 'csrf' => Session::generateCsrfToken(),
                    'host' => (string) parse_url($request['redirect_uri'], PHP_URL_HOST), 'loopback' => OAuth::isLoopback($request['redirect_uri'])]);
            }
            if (!Session::verifyCsrfToken($this->input($_POST, 'csrf_token'))) $this->page(403, 'This page expired. Go back to Claude and connect again.');
            if ($this->input($_POST, 'decision') !== 'approve') $this->back($request, ['error' => 'access_denied']);
            $scope = array_intersect(['mcp', 'offline_access'], explode(' ', $request['scope']));
            $code = $oauth->issueCode($client['client_id'], $userId, $request['redirect_uri'], $request['code_challenge'], implode(' ', $scope) ?: 'mcp');
            $this->back($request, ['code' => $code]);
        } catch (\Throwable $error) {
            $limited = $error->getCode() === 429;
            if (!$limited) error_log('OAuth authorize: ' . $error->getMessage());
            $this->page($limited ? 429 : 503, $limited ? 'Too many attempts. Try again in a minute.' : 'Sign-in is unavailable. Try again later.');
        }
    }

    // ---------- app endpoints ----------

    public function token(): void {
        $this->endpoint('token', 60, function (OAuth $oauth) {
            $grant = $this->input($_POST, 'grant_type');
            $client = $this->input($_POST, 'client_id');
            $resource = $this->input($_POST, 'resource');
            if ($resource !== '' && rtrim($resource, '/') !== OAuth::resource()) $this->json(['error' => 'invalid_target'], 400);
            $tokens = match ($grant) {
                'authorization_code' => $oauth->redeemCode($this->input($_POST, 'code'), $client, $this->input($_POST, 'redirect_uri'), $this->input($_POST, 'code_verifier')),
                'refresh_token' => $oauth->refresh($this->input($_POST, 'refresh_token'), $client),
                default => $this->json(['error' => 'unsupported_grant_type'], 400),
            };
            if (!$tokens) $this->json(['error' => 'invalid_grant'], 400);
            $this->json(['token_type' => 'Bearer', 'expires_in' => OAuth::ACCESS_SECONDS] + $tokens);
        });
    }

    public function register(): void {
        $this->endpoint('register', 20, function (OAuth $oauth) {
            $body = json_decode((string) file_get_contents('php://input', false, null, 0, 16385), true);
            if (!is_array($body)) $this->json(['error' => 'invalid_client_metadata'], 400);
            try {
                $client = $oauth->register($body['client_name'] ?? null, $body['redirect_uris'] ?? null);
            } catch (\InvalidArgumentException $error) {
                $this->json(['error' => $error->getMessage()], 400);
            }
            $this->json(['client_id' => $client['client_id'], 'client_name' => $client['name'], 'redirect_uris' => $client['redirect_uris'],
                'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => 'none'], 201);
        });
    }

    public function revoke(): void {
        $this->endpoint('revoke', 60, function (OAuth $oauth) {
            $oauth->revokeToken($this->input($_POST, 'token'), $this->input($_POST, 'client_id'));
            $this->json(new \stdClass()); // Same answer for unknown tokens (RFC 7009).
        });
    }

    // ---------- helpers ----------

    private function endpoint(string $name, int $limit, callable $handler): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->methodNotAllowed('POST');
        try {
            $this->limit($name, $limit);
            $handler(new OAuth());
        } catch (\Throwable $error) {
            if ($error->getCode() === 429) $this->json(['error' => 'temporarily_unavailable'], 429);
            error_log("OAuth $name: " . $error->getMessage());
            $this->json(['error' => 'server_error'], 503);
        }
    }

    private function limit(string $name, int $limit): void {
        WorklogRateLimit::check("oauth-$name:" . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $limit);
    }

    /** A string field, or '' when it is missing, an array, or unreasonably long. */
    private function input(array $source, string $name): string {
        $value = $source[$name] ?? '';
        return is_string($value) && strlen($value) <= 2000 ? $value : '';
    }

    private function back(array $request, array $result): never {
        if ($request['state'] !== '') $result['state'] = $request['state'];
        header('Location: ' . $request['redirect_uri'] . '?' . http_build_query($result), true, 302);
        exit;
    }

    private function page(int $status, ?string $problem, array $data = []): never {
        http_response_code($status);
        $this->view('oauth/consent', ['problem' => $problem, 'action' => BASE_URL . '/oauth/authorize'] + $data);
        exit;
    }

    private function json($body, int $status = 200): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function methodNotAllowed(string $allow): never {
        header("Allow: $allow");
        $this->json(['error' => 'invalid_request'], 405);
    }
}
