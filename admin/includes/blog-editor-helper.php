<?php
require_once __DIR__ . '/sitemap-helper.php';

function convertBrowserLocalToServerDatetime(string $input, ?int $browserOffsetMinutes = null): ?string
{
    $input = trim($input);
    if ($input === '') {
        return null;
    }

    $local = DateTime::createFromFormat('Y-m-d\TH:i', $input, new DateTimeZone('UTC'));
    if (!$local) {
        return null;
    }

    if ($browserOffsetMinutes !== null) {
        $local->modify(($browserOffsetMinutes >= 0 ? '+' : '') . $browserOffsetMinutes . ' minutes');
    }
    $local->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return $local->format('Y-m-d H:i:s');
}

function ensureBlogEditorTables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS blog_post_revisions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        revision_note VARCHAR(255) DEFAULT '',
        snapshot_json LONGTEXT NOT NULL,
        created_by VARCHAR(255) DEFAULT 'System',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_post_id_created_at (post_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function getUniqueSlug(PDO $pdo, string $baseSlug, ?int $excludeId = null): string
{
    $baseSlug = trim(strtolower($baseSlug), '-');
    if ($baseSlug === '') {
        $baseSlug = 'post';
    }

    $candidate = $baseSlug;
    $suffix = 2;
    while (!isSlugAvailable($pdo, $candidate, $excludeId)) {
        $candidate = $baseSlug . '-' . $suffix;
        $suffix++;
    }
    return $candidate;
}

function isSlugAvailable(PDO $pdo, string $slug, ?int $excludeId = null): bool
{
    $slug = trim($slug);
    if ($slug === '') {
        return false;
    }

    $sql = "SELECT COUNT(*) FROM blog_posts WHERE slug = ?";
    $params = [$slug];
    if ($excludeId) {
        $sql .= " AND id != ?";
        $params[] = $excludeId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() === 0;
}

function saveBlogRevision(PDO $pdo, int $postId, string $createdBy = 'System', string $note = 'Manual save'): void
{
    ensureBlogEditorTables($pdo);

    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ? LIMIT 1");
    $stmt->execute([$postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$post) {
        return;
    }

    $snapshot = json_encode($post, JSON_UNESCAPED_UNICODE);
    if ($snapshot === false) {
        return;
    }

    $ins = $pdo->prepare("INSERT INTO blog_post_revisions (post_id, revision_note, snapshot_json, created_by) VALUES (?, ?, ?, ?)");
    $ins->execute([$postId, $note, $snapshot, $createdBy ?: 'System']);
}

function restoreBlogRevision(PDO $pdo, int $postId, int $revisionId): bool
{
    ensureBlogEditorTables($pdo);

    $currentStmt = $pdo->prepare("SELECT slug, status FROM blog_posts WHERE id = ? LIMIT 1");
    $currentStmt->execute([$postId]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: ['slug' => '', 'status' => 'Draft'];

    $stmt = $pdo->prepare("SELECT snapshot_json FROM blog_post_revisions WHERE id = ? AND post_id = ? LIMIT 1");
    $stmt->execute([$revisionId, $postId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['snapshot_json'])) {
        return false;
    }

    $snapshot = json_decode($row['snapshot_json'], true);
    if (!is_array($snapshot)) {
        return false;
    }

    $allowed = [
        'title', 'slug', 'excerpt', 'content',
        'meta_title', 'meta_description', 'focus_keyword', 'robots_index',
        'category_id', 'tags', 'author', 'status', 'created_at',
        'featured_image', 'image_alt_text'
    ];

    $data = [];
    foreach ($allowed as $field) {
        $data[$field] = $snapshot[$field] ?? null;
    }

    $sql = "UPDATE blog_posts SET
        title = ?, slug = ?, excerpt = ?, content = ?,
        meta_title = ?, meta_description = ?, focus_keyword = ?, robots_index = ?,
        category_id = ?, tags = ?, author = ?, status = ?, created_at = ?,
        featured_image = ?, image_alt_text = ?
        WHERE id = ?";

    $upd = $pdo->prepare($sql);
    $ok = $upd->execute([
        $data['title'] ?? '',
        $data['slug'] ?? '',
        $data['excerpt'] ?? '',
        $data['content'] ?? '',
        $data['meta_title'] ?? '',
        $data['meta_description'] ?? '',
        $data['focus_keyword'] ?? '',
        (int)($data['robots_index'] ?? 1),
        (int)($data['category_id'] ?? 0),
        $data['tags'] ?? '',
        $data['author'] ?? 'Admin',
        $data['status'] ?? 'Draft',
        $data['created_at'] ?? date('Y-m-d H:i:s'),
        $data['featured_image'] ?? '',
        $data['image_alt_text'] ?? '',
        $postId
    ]);

    if (!$ok) {
        return false;
    }

    $restoredSlug = (string)($data['slug'] ?? '');
    $restoredStatus = (string)($data['status'] ?? 'Draft');
    $previousSlug = (string)($current['slug'] ?? '');

    if ($previousSlug !== '' && rtrim($previousSlug, '/') !== rtrim($restoredSlug, '/')) {
        sitemapRemove($previousSlug);
    }
    if ($restoredStatus === 'Published' && $restoredSlug !== '') {
        sitemapAddOrUpdate($restoredSlug, date('c'));
    } elseif ($restoredSlug !== '') {
        sitemapRemove($restoredSlug);
    }

    return true;
}

function processScheduledPosts(PDO $pdo): array
{
    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("SELECT id, slug FROM blog_posts WHERE status = 'Scheduled' AND created_at <= ?");
    $stmt->execute([$now]);
    $duePosts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($duePosts)) {
        return ['count' => 0, 'ids' => []];
    }

    $ids = [];
    $upd = $pdo->prepare("UPDATE blog_posts SET status = 'Published' WHERE id = ?");
    foreach ($duePosts as $post) {
        $upd->execute([(int)$post['id']]);
        if (!empty($post['slug'])) {
            sitemapAddOrUpdate($post['slug'], date('c'));
        }
        $ids[] = (int)$post['id'];
    }

    return ['count' => count($ids), 'ids' => $ids];
}

function pingSearchEngines(string $sitemapUrl): array
{
    $results = [];
    $endpoints = [
        'Bing' => 'https://www.bing.com/ping?sitemap=' . rawurlencode($sitemapUrl),
    ];

    foreach ($endpoints as $name => $url) {
        $ok = false;
        $message = 'Request failed';

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 4
            ]
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp !== false) {
            $ok = true;
            $message = 'Ping sent';
        } else {
            $httpCode = null;
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $httpCode = $m[1];
            }
            $message = $httpCode ? ('HTTP ' . $httpCode) : 'No response';
        }

        $results[] = [
            'engine' => $name,
            'ok' => $ok,
            'message' => $message
        ];
    }

    return $results;
}

function optimizeUploadedBlogImage(array $file, string $uploadDir): ?array
{
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return null;
    }

    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    // Determine extension from original name and MIME
    $origName = $file['name'] ?? '';
    $rawExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if ($rawExt === 'jpeg') {
        $ext = 'jpg';
    } elseif (in_array($rawExt, ['jpg', 'png', 'webp', 'gif'], true)) {
        $ext = $rawExt;
    } else {
        $imgInfo = @getimagesize($file['tmp_name']);
        $mime = $imgInfo['mime'] ?? '';
        if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
            $ext = 'jpg';
        } elseif ($mime === 'image/png') {
            $ext = 'png';
        } elseif ($mime === 'image/webp') {
            $ext = 'webp';
        } elseif ($mime === 'image/gif') {
            $ext = 'gif';
        } else {
            return null;
        }
    }

    $fileName = 'blog_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $targetPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;
    $relativeUploadPath = 'assets/uploads/blog/' . $fileName;

    // Check if GD is available for non-destructive proportional scaling
    $gdAvailable = extension_loaded('gd') && function_exists('imagecreatetruecolor');
    $optimized = false;

    if ($gdAvailable) {
        $source = null;
        if ($ext === 'jpg' && function_exists('imagecreatefromjpeg')) {
            $source = @imagecreatefromjpeg($file['tmp_name']);
        } elseif ($ext === 'png' && function_exists('imagecreatefrompng')) {
            $source = @imagecreatefrompng($file['tmp_name']);
        } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
            $source = @imagecreatefromwebp($file['tmp_name']);
        } elseif ($ext === 'gif' && function_exists('imagecreatefromgif')) {
            $source = @imagecreatefromgif($file['tmp_name']);
        }

        if ($source) {
            $srcW = imagesx($source);
            $srcH = imagesy($source);

            if ($srcW > 0 && $srcH > 0) {
                // Scale proportionally without cropping to preserve 100% of the image
                $maxWidth = 1600;
                if ($srcW > $maxWidth) {
                    $targetW = $maxWidth;
                    $targetH = (int)round($srcH * ($maxWidth / $srcW));
                } else {
                    $targetW = $srcW;
                    $targetH = $srcH;
                }

                $dest = imagecreatetruecolor($targetW, $targetH);

                // Preserve transparency for PNG / WebP / GIF
                if ($ext === 'png' || $ext === 'webp') {
                    imagealphablending($dest, false);
                    imagesavealpha($dest, true);
                    $transparent = imagecolorallocatealpha($dest, 255, 255, 255, 127);
                    imagefilledrectangle($dest, 0, 0, $targetW, $targetH, $transparent);
                } elseif ($ext === 'gif') {
                    $transparentIndex = imagecolortransparent($source);
                    if ($transparentIndex >= 0) {
                        imagepalettecopy($dest, $source);
                        imagefill($dest, 0, 0, $transparentIndex);
                        imagecolortransparent($dest, $transparentIndex);
                        imagetruecolortopalette($dest, true, 256);
                    }
                }

                imagecopyresampled($dest, $source, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

                if ($ext === 'png' && function_exists('imagepng')) {
                    $optimized = @imagepng($dest, $targetPath, 8);
                } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                    $optimized = @imagewebp($dest, $targetPath, 85);
                } elseif ($ext === 'gif' && function_exists('imagegif')) {
                    $optimized = @imagegif($dest, $targetPath);
                } elseif (function_exists('imagejpeg')) {
                    $optimized = @imagejpeg($dest, $targetPath, 85);
                }

                imagedestroy($dest);
            }
            imagedestroy($source);
        }
    }

    // Direct fallback if GD is not available or if GD processing fails:
    // Move uploaded file directly preserving original file format (webp, png, jpg, jpeg, gif)
    if (!$optimized) {
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            if (!@copy($file['tmp_name'], $targetPath)) {
                return null;
            }
        }
    }

    return [
        'file_name' => $fileName,
        'target_path' => $targetPath,
        'relative_path' => $relativeUploadPath
    ];
}

function blogLinkMetricsFromHtml(string $html): array
{
    $links = [];
    preg_match_all('/<a[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $html, $matches);
    if (!empty($matches[1]) && is_array($matches[1])) {
        $links = $matches[1];
    }

    $internal = 0;
    $external = 0;
    foreach ($links as $href) {
        $href = trim((string)$href);
        if ($href === '') {
            continue;
        }
        if (preg_match('/^(https?:)?\/\//i', $href)) {
            if (stripos($href, 'lvprenewables.ie') !== false) {
                $internal++;
            } else {
                $external++;
            }
        } else {
            $internal++;
        }
    }

    return [
        'internal_links' => $internal,
        'external_links' => $external,
    ];
}

function blogWordCountFromHtml(string $html): int
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    if ($text === '') {
        return 0;
    }
    $parts = preg_split('/\s+/', $text);
    return is_array($parts) ? count(array_filter($parts, static fn($w) => $w !== '')) : 0;
}

function validateBlogPublishChecklist(array $payload): array
{
    $title = trim((string)($payload['title'] ?? ''));
    $metaTitle = trim((string)($payload['meta_title'] ?? ''));
    $metaDescription = trim((string)($payload['meta_description'] ?? ''));
    $contentHtml = (string)($payload['content'] ?? '');
    $imageAltText = trim((string)($payload['image_alt_text'] ?? ''));
    $featuredImage = trim((string)($payload['featured_image'] ?? ''));

    $errors = [];
    if ($title === '') {
        $errors[] = 'Title is required.';
    }
    if ($metaTitle === '') {
        $errors[] = 'Meta title is required.';
    }
    if ($metaDescription === '') {
        $errors[] = 'Meta description is required.';
    }
    if ($featuredImage === '') {
        $errors[] = 'Featured image is required.';
    }
    if ($imageAltText === '') {
        $errors[] = 'Image alt text is required.';
    }

    $wordCount = blogWordCountFromHtml($contentHtml);
    if ($wordCount < 300) {
        $errors[] = 'Content must have at least 300 words.';
    }

    preg_match_all('/<h2[\s>]/i', $contentHtml, $h2Matches);
    $h2Count = isset($h2Matches[0]) && is_array($h2Matches[0]) ? count($h2Matches[0]) : 0;
    if ($h2Count < 2) {
        $errors[] = 'Content must have at least 2 H2 headings.';
    }

    $linkMetrics = blogLinkMetricsFromHtml($contentHtml);
    if ((int)$linkMetrics['internal_links'] < 1) {
        $errors[] = 'At least one internal link is required.';
    }

    return [
        'valid' => count($errors) === 0,
        'errors' => $errors,
        'metrics' => [
            'word_count' => $wordCount,
            'h2_count' => $h2Count,
            'internal_links' => (int)$linkMetrics['internal_links'],
            'external_links' => (int)$linkMetrics['external_links'],
        ],
    ];
}

