<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/blog-editor-helper.php';
checkLogin();
require_permission('blog.edit', true);

try {
    ensureBlogEditorTables($pdo);
    $postId = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
    if ($postId <= 0) {
        throw new Exception('Invalid post id');
    }

    $stmt = $pdo->prepare("SELECT id, revision_note, created_by, created_at
                           FROM blog_post_revisions
                           WHERE post_id = ?
                           ORDER BY id DESC
                           LIMIT 50");
    $stmt->execute([$postId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'items' => $rows
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

