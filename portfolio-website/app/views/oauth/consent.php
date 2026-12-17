<?php $e = static fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Connect an app - Vuyani Magibisela</title>
    <style>
        :root { color-scheme: light dark; --bg: #f9f9f9; --card: #fff; --text: #1f2937; --muted: #5b6472; --line: #8b93a1; --accent: #2563eb; --warn: #92400e; }
        @media (prefers-color-scheme: dark) { :root { --bg: #1a1a1a; --card: #2d2d2d; --text: #f9f9f9; --muted: #b3bac5; --line: #7a818d; --warn: #fbbf24; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1rem; background: var(--bg); color: var(--text); font: 1rem/1.5 system-ui, sans-serif; }
        main { width: 100%; max-width: 28rem; padding: 1.75rem; background: var(--card); border-radius: 12px; }
        h1 { margin: 0 0 1rem; font-size: 1.4rem; line-height: 1.25; overflow-wrap: anywhere; }
        ul { padding-left: 1.2rem; }
        .muted { color: var(--muted); }
        .warn { color: var(--warn); }
        .actions { display: flex; gap: .75rem; margin-top: 1.5rem; }
        button { flex: 1; min-height: 44px; border: 1px solid var(--line); border-radius: 8px; background: transparent; color: inherit; font: inherit; cursor: pointer; }
        button.primary { background: var(--accent); border-color: var(--accent); color: #fff; font-weight: 600; }
        button:focus-visible { outline: 3px solid var(--text); outline-offset: 2px; }
    </style>
</head>
<body>
<main>
<?php if ($problem !== null): ?>
    <h1>Could not connect</h1>
    <p><?= $e($problem) ?></p>
<?php else: ?>
    <h1>Connect <?= $e($client['name']) ?> to your site?</h1>
    <p>It will be able to read:</p>
    <ul>
        <li>workLOG tasks, time and morning recaps</li>
        <li>contact messages, including names and email addresses</li>
        <li>blog posts and projects, including drafts</li>
    </ul>
    <p>After you approve, you will be sent to <strong><?= $e($host) ?></strong>.</p>
    <?php if ($loopback): ?>
        <p class="warn">The app is running on this computer. Approve only if you just started connecting it yourself.</p>
    <?php endif; ?>
    <p class="muted">You can disconnect it at any time in Admin, under Connected Apps.</p>
    <form method="post" action="<?= $e($action) ?>">
        <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
        <?php foreach ($request as $name => $value): ?>
            <input type="hidden" name="<?= $e($name) ?>" value="<?= $e($value) ?>">
        <?php endforeach; ?>
        <div class="actions">
            <button type="submit" name="decision" value="deny">Deny</button>
            <button type="submit" name="decision" value="approve" class="primary">Approve</button>
        </div>
    </form>
<?php endif; ?>
</main>
</body>
</html>
