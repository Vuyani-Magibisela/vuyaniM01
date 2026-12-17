<?php
$e = static fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$when = static fn(?string $utc) => $utc === null ? 'Never' : (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
    ->setTimezone(new DateTimeZone('Africa/Johannesburg'))->format('j M Y, H:i');
ob_start();
?>
<div class="admin-page">
    <div class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-plug"></i> Connected Apps</h1>
            <p>Apps that can read your workLOG, recaps, messages, posts and projects</p>
        </div>
    </div>

    <?php if (!$enabled): ?>
        <div class="alert alert-info"><i class="fas fa-info-circle"></i> The Claude connection is switched off. Nothing below can reach your data.</div>
    <?php endif; ?>

    <?php if (!$connections): ?>
        <div class="card"><div class="card-body"><p>No apps are connected.</p></div></div>
    <?php endif; ?>

    <?php foreach ($connections as $connection): ?>
        <div class="card" style="margin-bottom: 1rem;">
            <div class="card-body" style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between;">
                <div>
                    <h3 class="card-title"><?= $e($connection['client_name']) ?></h3>
                    <p>Connected <?= $e($when($connection['created_at'])) ?> · Last used <?= $e($when($connection['last_used_at'])) ?></p>
                </div>
                <form method="post" action="<?= $e($baseUrl) ?>/admin/revokeConnectedApp/<?= (int) $connection['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrf_token) ?>">
                    <button type="submit" class="btn btn-danger">Disconnect</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php
$content = ob_get_clean();
require_once dirname(__DIR__) . '/layouts/admin.php';
