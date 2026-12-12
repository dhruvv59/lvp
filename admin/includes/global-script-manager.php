<?php

function ensureGlobalScriptsTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $sql = "CREATE TABLE IF NOT EXISTS global_scripts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        script_name VARCHAR(191) NOT NULL DEFAULT '',
        script_type VARCHAR(50) NOT NULL DEFAULT 'custom',
        position ENUM('header','footer') NOT NULL DEFAULT 'footer',
        page_scope ENUM('all','specific') NOT NULL DEFAULT 'all',
        target_paths TEXT DEFAULT NULL,
        script_code LONGTEXT NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_by INT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_active_position (is_active, position),
        INDEX idx_sort_order (sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec($sql);
    $ready = true;
}

function normalizeScriptPath(string $value): string
{
    $value = trim(strtolower($value));
    if ($value === '') {
        return '/';
    }

    if (preg_match('#^https?://#i', $value) === 1) {
        $parsedPath = parse_url($value, PHP_URL_PATH);
        $value = is_string($parsedPath) ? $parsedPath : '/';
    }

    $value = strtok($value, '?#');
    if ($value === false || $value === '') {
        return '/';
    }

    if ($value[0] !== '/') {
        $value = '/' . $value;
    }

    if ($value !== '/' && substr($value, -1) === '/') {
        $value = rtrim($value, '/');
    }

    $value = preg_replace('#\.(php|html)$#', '', $value);
    if ($value === '' || $value === false) {
        return '/';
    }

    return $value;
}

function normalizeScriptTargetPattern(string $value): string
{
    $value = trim(strtolower($value));
    if ($value === '') {
        return '';
    }

    $hasWildcard = strpos($value, '*') !== false;
    if ($hasWildcard) {
        $value = str_replace('\\', '/', $value);
    }

    if (preg_match('#^https?://#i', $value) === 1) {
        $parsedPath = parse_url($value, PHP_URL_PATH);
        $value = is_string($parsedPath) ? $parsedPath : '/';
    }

    $value = strtok($value, '?#');
    if ($value === false || $value === '') {
        return '';
    }

    if ($value[0] !== '/') {
        $value = '/' . $value;
    }

    if (substr($value, -1) === '/' && $value !== '/' && substr($value, -2) !== '/*') {
        $value = rtrim($value, '/');
    }

    if (substr($value, -2) !== '/*') {
        $value = preg_replace('#\.(php|html)$#', '', $value);
    }

    return $value === '' ? '/' : $value;
}

function parseScriptTargetPatterns(?string $raw): array
{
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $normalized = [];
    $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
    foreach ($parts as $part) {
        $pattern = normalizeScriptTargetPattern($part);
        if ($pattern === '') {
            continue;
        }
        $normalized[$pattern] = true;
    }

    return array_keys($normalized);
}

function scriptTargetMatches(string $currentPath, string $pattern, array $context = []): bool
{
    $currentPath = normalizeScriptPath($currentPath);
    $pattern = normalizeScriptTargetPattern($pattern);

    if ($pattern === '' || $pattern === '/') {
        return $currentPath === '/';
    }

    // Special case: blog posts are routed as top-level slugs (e.g. /my-post),
    // so "/blog/*" should match current and future blog detail URLs.
    if ($pattern === '/blog/*' && !empty($context['is_blog_post'])) {
        return true;
    }

    if (strpos($pattern, '*') !== false) {
        $escaped = preg_quote($pattern, '#');
        $regex = '#^' . str_replace('\*', '.*', $escaped) . '$#';
        return preg_match($regex, $currentPath) === 1;
    }

    return $currentPath === $pattern;
}

function isScriptVisibleForPath(array $script, string $currentPath, array $context = []): bool
{
    $scope = $script['page_scope'] ?? 'all';
    if ($scope === 'all') {
        return true;
    }

    $patterns = parseScriptTargetPatterns($script['target_paths'] ?? '');
    if (empty($patterns)) {
        return false;
    }

    foreach ($patterns as $pattern) {
        if (scriptTargetMatches($currentPath, $pattern, $context)) {
            return true;
        }
    }

    return false;
}

function getActiveGlobalScripts(PDO $pdo, string $currentPath, array $context = []): array
{
    ensureGlobalScriptsTable($pdo);

    $stmt = $pdo->query("SELECT id, script_name, script_type, position, page_scope, target_paths, script_code, is_active, sort_order
        FROM global_scripts
        WHERE is_active = 1
        ORDER BY sort_order ASC, id DESC");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $payload = [
        'header' => [],
        'footer' => [],
    ];

    foreach ($rows as $row) {
        if (!isScriptVisibleForPath($row, $currentPath, $context)) {
            continue;
        }

        $position = ($row['position'] ?? 'footer') === 'header' ? 'header' : 'footer';
        $payload[$position][] = [
            'id' => (int)($row['id'] ?? 0),
            'name' => (string)($row['script_name'] ?? ''),
            'type' => (string)($row['script_type'] ?? 'custom'),
            'code' => (string)($row['script_code'] ?? ''),
        ];
    }

    return $payload;
}

function getAllGlobalScripts(PDO $pdo): array
{
    ensureGlobalScriptsTable($pdo);

    $stmt = $pdo->query("SELECT id, script_name, script_type, position, page_scope, target_paths, script_code, is_active, sort_order, created_at, updated_at
        FROM global_scripts
        ORDER BY sort_order ASC, id DESC");

    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}
