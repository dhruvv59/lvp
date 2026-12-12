<?php
header('Content-Type: application/json');
require_once '../config.php';

try {
    // optional pagination
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $offset = ($page - 1) * $limit;

    // Fetch Published Posts with Category Name
    // We use LEFT JOIN to get the category name from the 'blog_categories' table
    // Fix: Using 'created_at' as 'published_at' for consistency with frontend
    $sql = "SELECT p.id, p.title, p.slug, p.excerpt, p.featured_image, p.author, p.created_at as published_at, c.name as category 
            FROM blog_posts p 
            LEFT JOIN blog_categories c ON p.category_id = c.id 
            WHERE p.status = 'Published' 
            ORDER BY p.created_at DESC 
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $stmt->execute();
    
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get Total Count
    $countStmt = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published'");
    $total = $countStmt->fetchColumn();

    echo json_encode([
        'success' => true,
        'posts' => $posts,
        'total' => $total,
        'pages' => ceil($total / $limit)
    ]);

} catch (PDOException $e) {
    // Return empty array on error to prevent breaking frontend 
    // (though console log will show 500)
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

