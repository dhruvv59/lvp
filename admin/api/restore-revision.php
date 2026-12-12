<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/blog-editor-helper.php';
checkLogin();
require_permission('blog.edit', true);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }
    require_csrf_token_from_post();

    $postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $revisionId = isset($_POST['revision_id']) ? (int)$_POST['revision_id'] : 0;
    if ($postId <= 0 || $revisionId <= 0) {
        throw new Exception('post_id and revision_id are required');
    }

    $ok = restoreBlogRevision($pdo, $postId, $revisionId);
    if (!$ok) {
        throw new Exception('Unable to restore this revision');
    }

    saveBlogRevision($pdo, $postId, $_SESSION['admin_name'] ?? 'Admin', 'Revision restored');

    echo json_encode([
        'success' => true,
        'message' => 'Revision restored successfully'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

