<?php
header('Content-Type: application/json');
require_once '../config.php';
checkLogin();
require_permission('blog.edit', true);

try {
    $query = trim((string)($_GET['q'] ?? ''));
    $postId = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
    $limit = isset($_GET['limit']) ? max(1, min(20, (int)$_GET['limit'])) : 8;

    if ($query === '') {
        echo json_encode(['success' => true, 'items' => []]);
        exit;
    }

    $like = '%' . $query . '%';
    $sql = "SELECT id, title, slug, excerpt, focus_keyword
            FROM blog_posts
            WHERE status = 'Published'
              AND slug IS NOT NULL
              AND slug != ''
              AND (title LIKE ? OR excerpt LIKE ? OR tags LIKE ? OR focus_keyword LIKE ?)";
    $params = [$like, $like, $like, $like];

    if ($postId > 0) {
        $sql .= " AND id != ?";
        $params[] = $postId;
    }

    $sql .= " ORDER BY created_at DESC LIMIT " . (int)$limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'items' => $items
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

