<?php
require_once __DIR__ . '/admin/config.php';

header('Content-Type: application/xml; charset=UTF-8');

$baseUrl = 'https://www.lvprenewables.ie';
$urls = [];

/**
 * Keep one entry per final URL.
 */
function addSitemapUrl(array &$urls, string $loc, string $lastmod, string $priority): void
{
    $urls[$loc] = [
        'lastmod' => $lastmod,
        'priority' => $priority
    ];
}

/**
 * Convert local file mtime to ISO 8601.
 */
function fileLastmod(string $path): string
{
    $mtime = @filemtime($path);
    return $mtime ? gmdate('c', $mtime) : gmdate('c');
}

// Home
addSitemapUrl($urls, $baseUrl . '/', fileLastmod(__DIR__ . '/index.php'), '1.00');

// Static pages from root HTML files.
$staticHtmlFiles = glob(__DIR__ . '/*.html') ?: [];
foreach ($staticHtmlFiles as $filePath) {
    $fileName = basename($filePath);
    $slug = pathinfo($fileName, PATHINFO_FILENAME);

    // Internal fragments should not be indexed.
    if ($slug === 'gallery_content') {
        continue;
    }

    addSitemapUrl($urls, $baseUrl . '/' . $slug, fileLastmod($filePath), '0.80');
}

// Core dynamic pages.
addSitemapUrl($urls, $baseUrl . '/blog', fileLastmod(__DIR__ . '/blog.php'), '0.80');

// Published blog posts.
try {
    $sql = "SELECT slug, COALESCE(updated_at, created_at) AS lastmod
            FROM blog_posts
            WHERE status = 'Published' AND slug IS NOT NULL AND slug != ''";
    $stmt = $pdo->query($sql);
    $posts = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    foreach ($posts as $post) {
        $slug = trim((string)($post['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }

        $postLastmod = !empty($post['lastmod']) ? date('c', strtotime($post['lastmod'])) : gmdate('c');
        addSitemapUrl($urls, $baseUrl . '/' . $slug, $postLastmod, '0.64');
    }
} catch (Throwable $e) {
    // Keep sitemap available even if DB query fails.
}

ksort($urls);

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($urls as $loc => $meta) {
    $safeLoc = htmlspecialchars($loc, ENT_XML1, 'UTF-8');
    $safeLastmod = htmlspecialchars($meta['lastmod'], ENT_XML1, 'UTF-8');
    $safePriority = htmlspecialchars($meta['priority'], ENT_XML1, 'UTF-8');

    echo "  <url>\n";
    echo "    <loc>{$safeLoc}</loc>\n";
    echo "    <lastmod>{$safeLastmod}</lastmod>\n";
    echo "    <priority>{$safePriority}</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";

