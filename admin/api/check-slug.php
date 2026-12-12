<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/blog-editor-helper.php';
checkLogin();
require_permission('blog.edit', true);

try {
    $rawSlug = trim((string)($_GET['slug'] ?? ''));
    $excludeId = isset($_GET['exclude_id']) ? (int)$_GET['exclude_id'] : null;

    $slug = strtolower(preg_replace('/[^a-z0-9-]+/', '-', $rawSlug));
    $slug = trim(preg_replace('/-{2,}/', '-', $slug), '-');

    if ($slug === '') {
        echo json_encode([
            'success' => true,
            'available' => false,
            'slug' => '',
            'suggestion' => 'post'
        ]);
        exit;
    }

    $available = isSlugAvailable($pdo, $slug, $excludeId);
    $suggestion = $available ? $slug : getUniqueSlug($pdo, $slug, $excludeId);

    echo json_encode([
        'success' => true,
        'available' => $available,
        'slug' => $slug,
        'suggestion' => $suggestion
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

