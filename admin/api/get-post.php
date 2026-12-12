<?php
header('Content-Type: application/json');
require_once '../config.php';

if (!isset($_GET['slug'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Slug is required']);
    exit;
}

try {
    $slug = $_GET['slug'];
    
    // Fetch Single Post
    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE slug = ? AND status = 'Published'");
    $stmt->execute([$slug]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($post) {
        echo json_encode(['success' => true, 'post' => $post]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Post not found']);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

