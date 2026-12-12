<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/admin/config.php';
require_once __DIR__ . '/admin/includes/global-script-manager.php';
require_once __DIR__ . '/admin/includes/global-script-generator.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function isPublishedBlogPath(PDO $pdo, string $currentPath): bool
{
    $normalizedPath = normalizeScriptPath($currentPath);
    $slug = ltrim($normalizedPath, '/');

    if ($slug === '' || strpos($slug, '/') !== false || $slug === 'blog') {
        return false;
    }

    static $cache = [];
    if (array_key_exists($slug, $cache)) {
        return $cache[$slug];
    }

    $stmt = $pdo->prepare("SELECT 1 FROM blog_posts WHERE status = 'Published' AND slug = ? LIMIT 1");
    $stmt->execute([$slug]);
    $cache[$slug] = (bool)$stmt->fetchColumn();

    return $cache[$slug];
}

try {
    $requestedPath = $_GET['path'] ?? ($_SERVER['REQUEST_URI'] ?? '/');
    $requestedPath = is_string($requestedPath) ? $requestedPath : '/';
    $currentPath = normalizeScriptPath($requestedPath);
    $siteBasePath = normalizeScriptPath((string)(defined('SITE_URL') ? SITE_URL : '/'));

    // Local setup may run under /mb. Convert /mb/contact -> /contact for matching.
    if ($siteBasePath !== '/' && $siteBasePath !== '' && $siteBasePath !== false) {
        if ($currentPath === $siteBasePath) {
            $currentPath = '/';
        } elseif (strpos($currentPath, $siteBasePath . '/') === 0) {
            $trimmedPath = substr($currentPath, strlen($siteBasePath));
            $currentPath = $trimmedPath === '' ? '/' : $trimmedPath;
        }
    }

    if (!file_exists(getGlobalScriptsGeneratedFilePath())) {
        regenerateGlobalScriptsGeneratedFile($pdo);
    }
    $scripts = getActiveGlobalScriptsFromGenerated($currentPath, [
        'is_blog_post' => isPublishedBlogPath($pdo, $currentPath),
    ]);

    echo json_encode([
        'success' => true,
        'path' => $currentPath,
        'header' => $scripts['header'] ?? [],
        'footer' => $scripts['footer'] ?? [],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load global scripts.',
    ]);
}
