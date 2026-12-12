<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/blog-editor-helper.php';
checkLogin();
require_permission('blog.publish', true);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }
    require_csrf_token_from_post();
    $result = processScheduledPosts($pdo);
    echo json_encode([
        'success' => true,
        'processed' => $result['count'],
        'ids' => $result['ids']
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

