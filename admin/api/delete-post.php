<?php
require_once '../config.php';
require_once '../includes/sitemap-helper.php';
checkLogin();
require_permission('blog.delete', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header("Location: ../index.php?page=blog");
    exit;
}
require_csrf_token_from_post();

if (isset($_POST['id'])) {
    $id = (int)$_POST['id'];

    $stmt = $pdo->prepare("SELECT title, slug FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);
    $post = $stmt->fetch();

    $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);

    $postTitle = $post['title'] ?? "Post #$id";
    ActivityLogger::log('blog_deleted', 'Blog', "Blog post deleted: '$postTitle'", $id, $postTitle);

    if ($post && !empty($post['slug'])) {
        sitemapRemove($post['slug']);
    }
}

header("Location: ../index.php?page=blog");
exit;

