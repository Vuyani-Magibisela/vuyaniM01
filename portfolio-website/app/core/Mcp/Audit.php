<?php
namespace App\Core\Mcp;

use App\Core\Database;

/** Records which tool ran and on which record. Never pass it content, search text or tokens. */
final class Audit {
    public static function write(?int $tokenId, string $tool, string $outcome, ?string $ref = null): void {
        try {
            $db = Database::connect();
            $db->prepare('INSERT INTO mcp_audit_log (token_id,tool,outcome,record_ref,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())')
                ->execute([$tokenId, mb_substr($tool, 0, 64), $outcome, $ref === null ? null : mb_substr($ref, 0, 64)]);
            if (random_int(1, 200) === 1) $db->exec('DELETE FROM mcp_audit_log WHERE created_at < UTC_TIMESTAMP() - INTERVAL 180 DAY');
        } catch (\Throwable $error) {
            error_log('MCP audit: ' . $error->getMessage());
        }
    }
}
