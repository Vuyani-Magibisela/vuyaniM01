<?php
// Render the homepage in isolation. No database changes or HTTP requests.
if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__) . '/app/config/config.php';
require_once dirname(__DIR__) . '/app/core/Helpers.php';

function renderHomepage(array $latestPosts): string
{
    ob_start();
    require dirname(__DIR__) . '/app/views/home/index.php';
    return ob_get_clean();
}

function checkHome(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$base = rtrim(BASE_URL, '/');
$empty = renderHomepage([]);
checkHome(!str_contains($empty, 'class="latest"'), 'No latest link when the blog is empty');
checkHome(str_contains($empty, 'href="' . $base . '/blog"'), 'Blog navigation must remain available');

$html = renderHomepage([
    [
        'title' => 'Example & <test> — subtitle',
        'slug' => 'sample-post',
        'featured_image' => '/public/images/blog/uploads/test.png',
        'published_at' => '2026-01-01 13:00:00',
    ],
    [
        'title' => 'No cover',
        'slug' => 'post-without-image',
        'featured_image' => null,
    ],
]);

checkHome(substr_count($html, 'href="' . $base . '/blog/article/sample-post"') === 2, 'Hero and article URLs');
checkHome(str_contains($html, 'Example &amp; &lt;test&gt;'), 'Escaped article text');
checkHome(str_contains($html, 'src="' . $base . '/images/blog/uploads/test.png"'), 'Legacy image prefix');
checkHome(str_contains($html, 'src="' . $base . '/images/studio/vm.svg"'), 'Cover fallback');
checkHome(str_contains($html, 'src="' . $base . '/studio/home.js?'), 'Homepage bundle prefix');
checkHome(!str_contains($html, 'www.vuyanimagibisela.co.za/public/'), 'Environment-aware links');
echo "Homepage render passed for " . ($base ?: '/') . PHP_EOL;
