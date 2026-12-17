<?php
namespace App\Controllers;

use App\Core\Mcp\Server;
use App\Core\WorklogRateLimit;
use App\Models\OAuth;

require_once dirname(__DIR__) . '/models/OAuth.php';
require_once dirname(__DIR__) . '/core/WorklogRateLimit.php';
require_once dirname(__DIR__) . '/core/Mcp/Server.php';

/** The MCP endpoint. Every request needs a bearer token; browser sessions are not accepted. */
final class McpController extends BaseController {
    private const MAX_BODY = 1048576;

    public function index(): void {
        if (!OAuth::enabled()) {
            http_response_code(404);
            exit('Page not found.');
        }
        header('Cache-Control: no-store, private');
        try {
            WorklogRateLimit::check('mcp-ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 300);
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            $token = preg_match('/^Bearer +(\S+)$/Di', $header, $match) ? $match[1] : '';
            $connection = $token === '' ? null : (new OAuth())->authenticate($token);
            if ($connection === null) {
                // Claude starts sign-in from this header, and only on a 401.
                header('WWW-Authenticate: Bearer ' . ($token === '' ? '' : 'error="invalid_token", ') . 'resource_metadata="' . OAuth::issuer() . '/oauth/resource", scope="mcp"');
                $this->reply(401, ['error' => 'Sign in required.']);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                header('Allow: POST');
                $this->reply(405, ['error' => 'Method not allowed.']);
            }
            WorklogRateLimit::check("mcp-token:$connection", 120);
            $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
            if (strlen($raw) > self::MAX_BODY) $this->reply(413, ['error' => 'Request too large.']);
            [$status, $body] = (new Server($connection))->handle($raw, $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '');
            $this->reply($status, $body);
        } catch (\Throwable $error) {
            $limited = $error->getCode() === 429;
            if (!$limited) error_log('MCP: ' . $error->getMessage());
            $this->reply($limited ? 429 : 503, ['error' => $limited ? 'Too many requests. Try again in a minute.' : 'Temporarily unavailable.']);
        }
    }

    private function reply(int $status, ?array $body): never {
        http_response_code($status);
        if ($body !== null) {
            header('Content-Type: application/json');
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
}
