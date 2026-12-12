<?php
header('Content-Type: application/json');
require_once '../config.php';

try {
    if (!isset($_GET['slug'])) {
        throw new Exception("Slug is required");
    }

    $slug = $_GET['slug'];

    // Fetch Post with Author and Category
    // Fix: Alias created_at as published_at
    $sql = "SELECT p.*, p.created_at as published_at, c.name as category_name 
            FROM blog_posts p 
            LEFT JOIN blog_categories c ON p.category_id = c.id 
            WHERE p.slug = ? AND p.status = 'Published' 
            LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$slug]);
    
    $post = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($post) {
        // Increment View Count (Optional but good for stats)
        // $pdo->exec("UPDATE blog_posts SET views = views + 1 WHERE id = " . $post['id']);

        // Fetch Related Posts (same category, excluding current)
        // Fix: Use created_at
        $relatedSql = "SELECT title, slug, featured_image, created_at as published_at 
                       FROM blog_posts 
                       WHERE category_id = ? AND id != ? AND status = 'Published' 
                       ORDER BY created_at DESC LIMIT 3";
        $relatedStmt = $pdo->prepare($relatedSql);
        $relatedStmt->execute([$post['category_id'], $post['id']]);
        $relatedPosts = $relatedStmt->fetchAll(PDO::FETCH_ASSOC);

        // Previous/Next Links (Simple id based for now)
        $prevPost = $pdo->query("SELECT title, slug FROM blog_posts WHERE id < " . $post['id'] . " AND status='Published' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $nextPost = $pdo->query("SELECT title, slug FROM blog_posts WHERE id > " . $post['id'] . " AND status='Published' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'post' => $post,
            'related' => $relatedPosts,
            'prev' => $prevPost,
            'next' => $nextPost
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Post not found']);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

