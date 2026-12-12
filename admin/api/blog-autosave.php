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

    ensureBlogEditorTables($pdo);
    processScheduledPosts($pdo);

    $id = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : null;
    $title = trim((string)($_POST['title'] ?? ''));
    $slugInput = trim((string)($_POST['slug'] ?? ''));
    $slug = $slugInput !== '' ? $slugInput : strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-'));
    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9-]+/', '-', $slug), '-'));
    $slug = getUniqueSlug($pdo, $slug, $id ?: null);

    $excerpt = trim((string)($_POST['excerpt'] ?? ''));
    $content = (string)($_POST['content'] ?? '');
    $metaTitle = trim((string)($_POST['meta_title'] ?? ''));
    $metaDesc = trim((string)($_POST['meta_description'] ?? ''));
    $focusKeyword = trim((string)($_POST['focus_keyword'] ?? ''));
    $robotsIndex = isset($_POST['robots_index']) && (string)$_POST['robots_index'] === '1' ? 1 : 0;
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $tags = trim((string)($_POST['tags'] ?? ''));
    $author = trim((string)($_POST['author'] ?? ($_SESSION['admin_name'] ?? 'Admin')));
    $publishedAtInput = trim((string)($_POST['published_at'] ?? ''));
    $publishedTzOffset = isset($_POST['published_tz_offset']) ? (int)$_POST['published_tz_offset'] : null;
    $existingCreatedAt = trim((string)($_POST['existing_created_at'] ?? ''));
    $publishedAt = $publishedAtInput !== ''
        ? (convertBrowserLocalToServerDatetime($publishedAtInput, $publishedTzOffset) ?: date('Y-m-d H:i:s', strtotime($publishedAtInput)))
        : ($existingCreatedAt !== '' ? $existingCreatedAt : date('Y-m-d H:i:s'));
    $imagePath = trim((string)($_POST['existing_image'] ?? ''));
    $imageAlt = trim((string)($_POST['image_alt_text'] ?? ''));

    $status = 'Draft';
    $previousSlug = null;
    if ($id) {
        $stmt = $pdo->prepare("SELECT status, slug FROM blog_posts WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $status = (string)($row['status'] ?? 'Draft');
            $previousSlug = $row['slug'] ?? null;
        }
    }
    if ($status === 'Published') {
        // Keep published status stable only when date is immediate/past.
        if ($publishedAtInput !== '' && strtotime($publishedAt) > time()) {
            $status = 'Scheduled';
        } else {
            $status = 'Published';
        }
    } elseif ($status === 'Scheduled' && $publishedAtInput !== '' && strtotime($publishedAt) <= time()) {
        $status = 'Published';
    } elseif (!in_array($status, ['Published', 'Scheduled'], true)) {
        $status = 'Draft';
    }

    if ($id) {
        $upd = $pdo->prepare("UPDATE blog_posts SET
                title=?, slug=?, excerpt=?, content=?,
                meta_title=?, meta_description=?, focus_keyword=?, robots_index=?,
                category_id=?, tags=?, author=?, status=?, created_at=?,
                featured_image=?, image_alt_text=?
                WHERE id=?");
        $upd->execute([
            $title, $slug, $excerpt, $content,
            $metaTitle, $metaDesc, $focusKeyword, $robotsIndex,
            $categoryId, $tags, $author, $status, $publishedAt,
            $imagePath, $imageAlt, $id
        ]);
    } else {
        $ins = $pdo->prepare("INSERT INTO blog_posts (
                title, slug, excerpt, content,
                meta_title, meta_description, focus_keyword, robots_index,
                category_id, tags, author, status, created_at,
                featured_image, image_alt_text
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->execute([
            $title, $slug, $excerpt, $content,
            $metaTitle, $metaDesc, $focusKeyword, $robotsIndex,
            $categoryId, $tags, $author, 'Draft', $publishedAt,
            $imagePath, $imageAlt
        ]);
        $id = (int)$pdo->lastInsertId();
        $status = 'Draft';
    }

    // Keep sitemap consistent during autosave.
    if ($previousSlug && rtrim((string)$previousSlug, '/') !== rtrim((string)$slug, '/')) {
        sitemapRemove((string)$previousSlug);
    }
    if ($status === 'Published') {
        sitemapAddOrUpdate($slug, date('c'));
    } else {
        sitemapRemove($slug);
    }

    echo json_encode([
        'success' => true,
        'id' => $id,
        'status' => $status,
        'saved_at' => date('c')
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

