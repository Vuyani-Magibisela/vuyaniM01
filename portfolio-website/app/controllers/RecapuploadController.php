<?php

namespace App\Controllers;

use App\Core\WorklogRateLimit;
use App\Core\WorklogRecaps;
use App\Models\Worklog;

require_once dirname(__DIR__) . '/core/WorklogRateLimit.php';
require_once dirname(__DIR__) . '/core/WorklogRecaps.php';
require_once dirname(__DIR__) . '/models/Worklog.php';

final class RecapuploadController extends BaseController
{
    public function index(): void
    {
        header('Cache-Control: no-store, private');
        header('Content-Type: application/json; charset=utf-8');
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                header('Allow: POST');
                throw new \RuntimeException('Method not allowed.', 405);
            }
            WorklogRateLimit::check('recap-upload:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 60);
            $storage = new WorklogRecaps(Worklog::ownerId());
            $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            if (!str_starts_with($authorization, 'Bearer ') || !$storage->acceptsKey(substr($authorization, 7))) {
                throw new \RuntimeException('Invalid recap upload key.', 401);
            }
            $raw = file_get_contents('php://input', false, null, 0, 262145);
            if ($raw === false || strlen($raw) > 262144) {
                throw new \RuntimeException('Recap payload is too large.', 413);
            }
            $body = json_decode($raw, true);
            if (!is_array($body) || !is_string($body['date'] ?? null)
                || !is_string($body['html'] ?? null) || trim($body['html']) === '') {
                throw new \RuntimeException('Expected a recap date and HTML.', 422);
            }
            $storage->save($body['date'], $body['html']);
            echo json_encode(['ok' => true, 'date' => $body['date']]);
        } catch (\Throwable $error) {
            $code = (int) $error->getCode();
            if (!in_array($code, [401, 405, 413, 422, 429, 503], true)) {
                error_log('workLOG recap upload: ' . $error->getMessage());
                $code = 500;
            }
            http_response_code($code);
            echo json_encode(['error' => $code === 500 ? 'Could not save the recap.' : $error->getMessage()]);
        }
    }
}
