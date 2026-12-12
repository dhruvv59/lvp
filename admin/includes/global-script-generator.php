<?php
require_once __DIR__ . '/global-script-manager.php';

function getGlobalScriptsGeneratedFilePath(): string
{
    return dirname(__DIR__, 2) . '/global-scripts-generated.php';
}

function buildGlobalScriptsGeneratedPayload(PDO $pdo): array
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
        $position = ($row['position'] ?? 'footer') === 'header' ? 'header' : 'footer';
        $payload[$position][] = [
            'id' => (int)($row['id'] ?? 0),
            'script_name' => (string)($row['script_name'] ?? ''),
            'script_type' => (string)($row['script_type'] ?? 'custom'),
            'page_scope' => (string)($row['page_scope'] ?? 'all'),
            'target_paths' => (string)($row['target_paths'] ?? ''),
            'script_code' => (string)($row['script_code'] ?? ''),
        ];
    }

    return $payload;
}

function regenerateGlobalScriptsGeneratedFile(PDO $pdo): bool
{
    $payload = buildGlobalScriptsGeneratedPayload($pdo);
    $targetFile = getGlobalScriptsGeneratedFilePath();
    $tmpFile = $targetFile . '.tmp';

    $content = "<?php\n";
    $content .= "// AUTO-GENERATED FILE. DO NOT EDIT MANUALLY.\n";
    $content .= "// Regenerated from admin script manager.\n\n";
    $content .= 'return ' . var_export($payload, true) . ";\n";

    if (file_put_contents($tmpFile, $content, LOCK_EX) === false) {
        return false;
    }

    if (!@rename($tmpFile, $targetFile)) {
        @unlink($tmpFile);
        return false;
    }

    return true;
}

function loadGlobalScriptsGeneratedPayload(): array
{
    $file = getGlobalScriptsGeneratedFilePath();
    if (!file_exists($file)) {
        return ['header' => [], 'footer' => []];
    }

    $payload = require $file;
    if (!is_array($payload)) {
        return ['header' => [], 'footer' => []];
    }

    return [
        'header' => is_array($payload['header'] ?? null) ? $payload['header'] : [],
        'footer' => is_array($payload['footer'] ?? null) ? $payload['footer'] : [],
    ];
}

function getActiveGlobalScriptsFromGenerated(string $currentPath, array $context = []): array
{
    $generated = loadGlobalScriptsGeneratedPayload();
    $result = [
        'header' => [],
        'footer' => [],
    ];

    foreach (['header', 'footer'] as $position) {
        foreach ($generated[$position] as $script) {
            if (!is_array($script) || !isScriptVisibleForPath($script, $currentPath, $context)) {
                continue;
            }

            $result[$position][] = [
                'id' => (int)($script['id'] ?? 0),
                'name' => (string)($script['script_name'] ?? ''),
                'type' => (string)($script['script_type'] ?? 'custom'),
                'code' => (string)($script['script_code'] ?? ''),
            ];
        }
    }

    return $result;
}
