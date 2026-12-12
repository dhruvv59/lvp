<?php
require_once '../config.php';
require_once '../includes/sitemap-helper.php';

checkLogin();
require_permission('blog.create', true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header("Location: ../index.php?page=blog");
    exit;
}

require_csrf_token_from_post();

if (isset($_POST['id'])) {
    $id = (int)$_POST['id'];

    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($post) {
        $newTitle = $post['title'] . ' (Copy)';
        $newSlug = $post['slug'] . '-copy-' . time();
        $status = 'Draft';

        $insertStmt = $pdo->prepare("INSERT INTO blog_posts (title, slug, content, meta_title, meta_description, status, category_id, featured_image, author_id, tags) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $insertStmt->execute([
            $newTitle,
            $newSlug,
            $post['content'],
            $post['meta_title'],
            $post['meta_description'],
            $status,
            $post['category_id'],
            $post['featured_image'],
            $post['author_id'],
            $post['tags']
        ]);
        
        $newId = $pdo->lastInsertId();
    }
}

header("Location: ../index.php?page=blog");
exit;
