<?php
require_once '../config.php';
require_once '../includes/sitemap-helper.php';
require_once '../includes/blog-editor-helper.php';

checkLogin();
require_permission('blog.view', true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header("Location: ../index.php?page=blog");
    exit;
}

require_csrf_token_from_post();

if (isset($_POST['post_ids']) && is_array($_POST['post_ids']) && isset($_POST['action'])) {
    $ids = array_map('intval', $_POST['post_ids']);
    $action = $_POST['action'];

    if (empty($ids)) {
        header("Location: ../index.php?page=blog");
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    if ($action === 'delete') {
        require_permission('blog.delete', true);
        // Fetch slugs for sitemap removal
        $stmt = $pdo->prepare("SELECT title, slug FROM blog_posts WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        $posts = $stmt->fetchAll();

        // Delete from database
        $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id IN ($placeholders)");
        $stmt->execute($ids);

        ActivityLogger::log('bulk_blog_deleted', 'Blog', count($ids) . ' blog posts bulk-deleted');

        // Remove from sitemap
        foreach ($posts as $post) {
            if (!empty($post['slug'])) {
                sitemapRemove($post['slug']);
            }
        }
    } elseif ($action === 'publish') {
        require_permission('blog.publish', true);
        $dataStmt = $pdo->prepare("SELECT id, title, meta_title, meta_description, content, featured_image, image_alt_text, slug, created_at
            FROM blog_posts WHERE id IN ($placeholders)");
        $dataStmt->execute($ids);
        $posts = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        $validIds = [];
        $skipped = 0;
        foreach ($posts as $post) {
            $check = validateBlogPublishChecklist($post);
            if (!empty($check['valid'])) {
                $validIds[] = (int)$post['id'];
            } else {
                $skipped++;
            }
        }

        if (!empty($validIds)) {
            $validPlaceholders = implode(',', array_fill(0, count($validIds), '?'));
            $stmt = $pdo->prepare("UPDATE blog_posts SET status = 'Published' WHERE id IN ($validPlaceholders)");
            $stmt->execute($validIds);

            $slugStmt = $pdo->prepare("SELECT slug, created_at FROM blog_posts WHERE id IN ($validPlaceholders)");
            $slugStmt->execute($validIds);
            $published_posts = $slugStmt->fetchAll();
            foreach ($published_posts as $post) {
                if (!empty($post['slug'])) {
                    sitemapAddOrUpdate($post['slug'], $post['created_at']);
                }
            }
        }

        $_SESSION['blog_flash_message'] = "Published " . count($validIds) . " post(s).";
        if ($skipped > 0) {
            $_SESSION['blog_flash_message'] .= " Skipped {$skipped} post(s) due to SEO checklist.";
            $_SESSION['blog_flash_type'] = 'warning';
        } else {
            $_SESSION['blog_flash_type'] = 'success';
        }
        ActivityLogger::log('bulk_blog_published', 'Blog', count($validIds) . " blog posts bulk-published, {$skipped} skipped by checklist");
    } elseif ($action === 'draft') {
        require_permission('blog.publish', true);
        $stmt = $pdo->prepare("UPDATE blog_posts SET status = 'Draft' WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        ActivityLogger::log('bulk_blog_drafted', 'Blog', count($ids) . ' blog posts moved to Draft');

        // Fetch slugs and remove from sitemap
        $slugStmt = $pdo->prepare("SELECT slug FROM blog_posts WHERE id IN ($placeholders)");
        $slugStmt->execute($ids);
        $draft_posts = $slugStmt->fetchAll();
        foreach ($draft_posts as $post) {
             if (!empty($post['slug'])) {
                sitemapRemove($post['slug']);
             }
        }
    }
}

header("Location: ../index.php?page=blog");
exit;
