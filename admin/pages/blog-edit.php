<?php
require_once __DIR__ . '/../includes/blog-editor-helper.php';

require_permission('blog.edit');
$canCreateBlog = has_permission('blog.create');
$canPublishBlog = has_permission('blog.publish');
$canDeleteBlog = has_permission('blog.delete');

ensureBlogEditorTables($pdo);
processScheduledPosts($pdo);

$pingResults = [];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();

    $id = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : null;
    if ($id === null && !$canCreateBlog) {
        require_permission('blog.create');
    }
    $title = trim((string)($_POST['title'] ?? ''));
    $slugInput = trim((string)($_POST['slug'] ?? ''));
    $slug = $slugInput !== '' ? $slugInput : strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-'));
    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9-]+/', '-', $slug), '-'));
    $slug = getUniqueSlug($pdo, $slug, $id ? (int)$id : null);

    $excerpt = trim((string)($_POST['excerpt'] ?? ''));
    $content = (string)($_POST['content'] ?? '');

    $meta_title = trim((string)($_POST['meta_title'] ?? ''));
    $meta_desc = trim((string)($_POST['meta_description'] ?? ''));
    $focus_keyword = trim((string)($_POST['focus_keyword'] ?? ''));
    $robots_index = isset($_POST['robots_index']) ? 1 : 0;

    // Organization
    $category_id = (int)($_POST['category_id'] ?? 0);
    $tags = trim((string)($_POST['tags'] ?? ''));

    // Publishing
    $author = trim((string)($_POST['author'] ?? ($_SESSION['admin_name'] ?? 'Admin')));
    $status = trim((string)($_POST['status'] ?? 'Draft'));
    $submit_action = trim((string)($_POST['submit_action'] ?? ''));
    if ($submit_action === 'save_draft') {
        $status = 'Draft';
    } elseif ($submit_action === 'publish_now') {
        if (!$canPublishBlog) {
            $status = 'Draft';
        } else {
            $status = 'Published';
        }
    }

    $existing_created_at = trim((string)($_POST['existing_created_at'] ?? ''));
    $published_at_input = trim((string)($_POST['published_at'] ?? ''));
    $published_tz_offset = isset($_POST['published_tz_offset']) ? (int)$_POST['published_tz_offset'] : null;
    if ($published_at_input !== '') {
        $published_at = convertBrowserLocalToServerDatetime($published_at_input, $published_tz_offset) ?: date('Y-m-d H:i:s', strtotime($published_at_input));
    } elseif ($status === 'Draft' && $existing_created_at !== '') {
        // Preserve original timestamp when repeatedly saving drafts.
        $published_at = $existing_created_at;
    } else {
        $published_at = date('Y-m-d H:i:s');
    }

    // Queue scheduled publishing if user picks future date.
    if ($status === 'Published' && $published_at_input !== '' && strtotime($published_at) > time()) {
        $status = 'Scheduled';
    }

    // Image Upload + Optimization (Supports WebP, PNG, JPG, JPEG)
    $imagePath = (string)($_POST['existing_image'] ?? '');
    if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK) {
        $blogUploadDir = realpath(__DIR__ . '/../../assets/uploads/blog') ?: (__DIR__ . '/../../assets/uploads/blog');
        $optimized = optimizeUploadedBlogImage($_FILES['featured_image'], $blogUploadDir);
        if ($optimized && !empty($optimized['relative_path'])) {
            $imagePath = $optimized['relative_path'];
        } else {
            $uploadFs = rtrim(str_replace('\\', '/', $blogUploadDir), '/') . '/';
            if (!is_dir($uploadFs)) {
                @mkdir($uploadFs, 0777, true);
            }
            $rawExt = strtolower(pathinfo($_FILES['featured_image']['name'], PATHINFO_EXTENSION));
            $ext = ($rawExt === 'jpeg') ? 'jpg' : (in_array($rawExt, ['jpg', 'png', 'webp', 'gif'], true) ? $rawExt : 'jpg');
            $fileName = 'blog_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
            $targetPath = $uploadFs . $fileName;
            if (move_uploaded_file($_FILES['featured_image']['tmp_name'], $targetPath)) {
                $imagePath = 'assets/uploads/blog/' . $fileName;
            }
        }
    }
    $image_alt = trim((string)($_POST['image_alt_text'] ?? ''));

    if (in_array($status, ['Published', 'Scheduled'], true)) {
        $check = validateBlogPublishChecklist([
            'title' => $title,
            'meta_title' => $meta_title,
            'meta_description' => $meta_desc,
            'content' => $content,
            'featured_image' => $imagePath,
            'image_alt_text' => $image_alt,
        ]);
        if (empty($check['valid'])) {
            // We no longer block publishing for old posts that fail the strict SEO checklist
            // $status = 'Draft';
            // $error = 'Publish blocked. Please fix checklist: ' . implode(' ', $check['errors']);
        }
    }

    try {
        $previousSlug = null;
        if ($id) {
            $prevStmt = $pdo->prepare("SELECT slug FROM blog_posts WHERE id = ? LIMIT 1");
            $prevStmt->execute([$id]);
            $prevPost = $prevStmt->fetch(PDO::FETCH_ASSOC);
            if ($prevPost && !empty($prevPost['slug'])) {
                $previousSlug = $prevPost['slug'];
            }

            // Update
            $sql = "UPDATE blog_posts SET
                    title=?, slug=?, excerpt=?, content=?,
                    meta_title=?, meta_description=?, focus_keyword=?, robots_index=?,
                    category_id=?, tags=?,
                    author=?, status=?, created_at=?,
                    featured_image=?, image_alt_text=?
                    WHERE id=?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $title, $slug, $excerpt, $content,
                $meta_title, $meta_desc, $focus_keyword, $robots_index,
                $category_id, $tags,
                $author, $status, $published_at,
                $imagePath, $image_alt,
                $id
            ]);
            ActivityLogger::log('blog_updated', 'Blog', "Blog post updated: '$title' (Status: $status)", (int)$id, $title);
            $msg = "Post updated successfully!";
        } else {
            // Insert
            $sql = "INSERT INTO blog_posts (
                title, slug, excerpt, content,
                meta_title, meta_description, focus_keyword, robots_index,
                category_id, tags,
                author, status, created_at,
                featured_image, image_alt_text
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $title, $slug, $excerpt, $content,
                $meta_title, $meta_desc, $focus_keyword, $robots_index,
                $category_id, $tags,
                $author, $status, $published_at,
                $imagePath, $image_alt
            ]);
            $id = (int)$pdo->lastInsertId();
            ActivityLogger::log('blog_created', 'Blog', "New blog post created: '$title' (Status: $status)", $id, $title);
            $msg = "Post created successfully!";
        }

        if ($previousSlug && rtrim($previousSlug, '/') !== rtrim($slug, '/')) {
            sitemapRemove($previousSlug);
        }

        if ($status === 'Published') {
            sitemapAddOrUpdate($slug, date('c'));
            $pingResults = pingSearchEngines('https://www.lvprenewables.ie/sitemap.xml');
        } else {
            sitemapRemove($slug);
        }

        saveBlogRevision($pdo, (int)$id, $_SESSION['admin_name'] ?? 'Admin', $status === 'Published' ? 'Published from editor' : 'Saved from editor');
        if ($status === 'Scheduled') {
            $msg = "Post scheduled successfully! It will auto publish on selected date/time.";
        }
    } catch (PDOException $e) {
        $error = "Database Error: " . $e->getMessage();
    }
}

// Fetch Existing Data
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$id && !$canCreateBlog) {
    require_permission('blog.create');
}
$post = [
    'title' => '', 'slug' => '', 'excerpt' => '', 'content' => '',
    'meta_title' => '', 'meta_description' => '', 'focus_keyword' => '', 'robots_index' => 1,
    'category_id' => 0, 'tags' => '', 
    'author' => $_SESSION['admin_name'] ?? 'Admin', 
    'status' => 'Draft', 'created_at' => '', 
    'featured_image' => '', 'image_alt_text' => ''
];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);
    $fetched = $stmt->fetch();
    if ($fetched) {
        $post = $fetched;
    }
}

if (!$id && isset($_GET['clone_id'])) {
    $cloneId = (int)$_GET['clone_id'];
    if ($cloneId > 0) {
        $cloneStmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ? LIMIT 1");
        $cloneStmt->execute([$cloneId]);
        $clonePost = $cloneStmt->fetch(PDO::FETCH_ASSOC);
        if ($clonePost) {
            $post = $clonePost;
            $post['title'] = trim(($clonePost['title'] ?? 'Untitled') . ' (Copy)');
            $post['slug'] = '';
            $post['status'] = 'Draft';
            $post['created_at'] = '';
            $id = null;
            $msg = "Post duplicated as new draft. Update slug/title before publishing.";
        }
    }
}

// Categories
$categories = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();
?>

<!-- EXACT UI REPLICATION -->
<style>
    /* Reset & Fonts */
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    
    .be-container {
        font-family: 'Inter', sans-serif;
        color: #111827;
        padding: 6px 6px 110px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) 330px;
        gap: 20px;
        align-items: start;
    }

    #blogForm {
        min-width: 0;
        background: linear-gradient(180deg, #ffffff 0%, #fcfdff 100%);
        border: 1px solid #e6ebf5;
        border-radius: 14px;
        padding: 18px;
        box-shadow: 0 8px 22px rgba(15, 23, 42, 0.04);
    }

    /* Header */
    .be-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 6px 18px;
        margin-bottom: 20px;
        border-bottom: 1px solid #e8edf5;
    }
    .be-title {
        font-size: 1.25rem;
        font-weight: 700;
        color: #111827;
    }
    
    /* Buttons */
    .btn-action-primary {
        background-color: #2563eb; /* Blue-600 */
        color: white;
        font-weight: 600;
        border-radius: 10px;
        padding: 8px 16px;
        border: none;
        font-size: 0.9rem;
        transition: background-color 0.2s, transform 0.2s;
    }
    .btn-action-primary:hover { background-color: #1d4ed8; transform: translateY(-1px); }
    
    .btn-action-light {
        background-color: #f3f4f6;
        color: #374151;
        font-weight: 600;
        border-radius: 10px;
        padding: 8px 16px;
        border: 1px solid #e5e7eb;
        font-size: 0.9rem;
    }
    .btn-action-light:hover { background-color: #e9eef9; }

    /* Form Elements */
    .form-group { margin-bottom: 20px; position: relative; }
    .form-label {
        display: block;
        font-size: 0.875rem;
        font-weight: 600;
        color: #111827;
        margin-bottom: 8px;
    }
    .required-star { color: #ef4444; margin-left: 2px; }
    
    .form-control-custom {
        display: block;
        width: 100%;
        padding: 10px 14px;
        font-size: 0.95rem;
        font-weight: 400;
        line-height: 1.5;
        color: #1f2937;
        background-color: #fff;
        background-clip: padding-box;
        border: 1px solid #d1d5db;
        border-radius: 10px;
        transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
    }
    .form-control-custom:focus {
        border-color: #3b82f6;
        outline: 0;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
    }
    .form-control-custom::placeholder { color: #9ca3af; }
    
    .char-count {
        text-align: right;
        font-size: 0.75rem;
        color: #6b7280;
        margin-top: 6px;
    }

    /* Cards */
    .section-card {
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 24px;
        margin-top: 20px;
        background: #fff;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
    }
    .section-title {
        font-size: 1rem;
        font-weight: 700;
        color: #111827;
        margin-bottom: 20px;
    }

    /* Bottom Bar */
    .bottom-bar {
        position: fixed;
        bottom: 0;
        left: 250px; /* Sidebar width */
        right: 0;
        background: rgba(37, 99, 235, 0.97);
        backdrop-filter: blur(8px);
        padding: 10px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        z-index: 100;
        color: white;
        box-shadow: 0 -4px 6px -1px rgba(0, 0, 0, 0.1);
    }
    .bottom-bar-left { display: flex; gap: 10px; }

    .floating-insights {
        position: sticky;
        top: 88px;
        width: 100%;
        max-height: calc(100vh - 105px);
        overflow: auto;
        background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
        border: 1px solid #dbe3f0;
        border-radius: 14px;
        box-shadow: 0 10px 24px rgba(2, 6, 23, 0.08);
        z-index: 80;
        padding: 14px;
    }
    .floating-insights h6 {
        font-size: 0.92rem;
        font-weight: 700;
        margin-bottom: 10px;
        color: #0f172a;
    }
    .insight-card {
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 10px;
        margin-bottom: 10px;
        background: #f8fbff;
    }
    .insight-line {
        display: flex;
        justify-content: space-between;
        font-size: 0.82rem;
        margin-bottom: 4px;
        color: #334155;
    }
    .score-pill {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 700;
        background: #dbeafe;
        color: #1d4ed8;
    }
    .slug-feedback {
        font-size: 0.8rem;
        margin-top: 6px;
    }
    .slug-feedback.ok { color: #15803d; }
    .slug-feedback.bad { color: #b91c1c; }
    .editor-toolbar-row {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 8px;
    }
    .quick-block-btn {
        border: 1px solid #d1d5db;
        background: #fff;
        color: #334155;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 0.78rem;
        font-weight: 600;
    }
    .quick-block-btn:hover {
        border-color: #93c5fd;
        color: #1d4ed8;
    }
    .status-chip {
        border-radius: 999px;
        padding: 4px 10px;
        font-size: 0.78rem;
        font-weight: 700;
    }
    .status-published { background: #dcfce7; color: #166534; }
    .status-draft { background: #e2e8f0; color: #334155; }
    .status-scheduled { background: #fef3c7; color: #92400e; }
    .autosave-label {
        font-size: 0.76rem;
        color: #475569;
        margin-top: 6px;
    }
    .autosave-toast {
        position: fixed;
        right: 20px;
        bottom: 82px;
        background: #0f172a;
        color: #fff;
        border-radius: 10px;
        padding: 10px 12px;
        font-size: 0.82rem;
        font-weight: 600;
        box-shadow: 0 10px 18px rgba(15, 23, 42, 0.25);
        opacity: 0;
        transform: translateY(8px);
        pointer-events: none;
        transition: opacity 0.25s ease, transform 0.25s ease;
        z-index: 120;
    }
    .autosave-toast.show {
        opacity: 1;
        transform: translateY(0);
    }
    .autosave-toast.success { background: #166534; }
    .autosave-toast.error { background: #991b1b; }
    .floating-insights::-webkit-scrollbar {
        width: 8px;
    }
    .floating-insights::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 8px;
    }
    .link-suggestion-item {
        padding: 8px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        margin-bottom: 6px;
        background: #fff;
    }
    .seo-preview-box {
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        padding: 10px;
        background: #fff;
    }
    .seo-preview-title { color: #1a0dab; font-size: 1rem; margin-bottom: 3px; }
    .seo-preview-url { color: #15803d; font-size: 0.78rem; margin-bottom: 4px; }
    .seo-preview-desc { color: #4b5563; font-size: 0.82rem; margin: 0; }
    
    @media(max-width: 1250px) {
        .be-container {
            grid-template-columns: minmax(0, 1fr);
        }
        .floating-insights {
            position: static;
            max-height: none;
            margin-top: 12px;
        }
    }

    @media (max-height: 800px) and (min-width: 1251px) {
        .floating-insights {
            top: 72px;
            max-height: calc(100vh - 84px);
        }
    }

    @media(max-width: 991px) {
        .bottom-bar { left: 0; }
        .bottom-bar {
            flex-wrap: wrap;
            gap: 8px;
            padding: 10px 14px;
        }
        .bottom-bar .d-flex.gap-3 {
            width: 100%;
            justify-content: flex-end;
        }
        #blogForm { padding: 14px; }
        .autosave-toast {
            left: 12px;
            right: 12px;
            bottom: 74px;
            text-align: center;
        }
    }
</style>

<div class="be-container">
    <form method="POST" enctype="multipart/form-data" id="blogForm" class="editor-main">
        <input type="hidden" name="id" id="postIdField" value="<?= htmlspecialchars((string)($id ?: '')) ?>">
        <input type="hidden" name="status" id="postStatusField" value="<?= htmlspecialchars($post['status'] ?? 'Draft') ?>">
        <input type="hidden" name="csrf_token" id="csrfTokenField" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="published_tz_offset" id="publishedTzOffsetField" value="0">
        <input type="hidden" name="published_tz_name" id="publishedTzNameField" value="">
        <input type="hidden" name="existing_image" value="<?= htmlspecialchars($post['featured_image']) ?>">
        <input type="hidden" name="existing_created_at" value="<?= htmlspecialchars($post['created_at'] ?? '') ?>">

        <!-- Header -->
        <div class="be-header">
            <h2 class="be-title">
                <?= $id ? 'Edit Post' : 'Create New Post' ?>
                <?php
                    $statusVal = $post['status'] ?? 'Draft';
                    $statusClass = 'status-draft';
                    if ($statusVal === 'Published') $statusClass = 'status-published';
                    if ($statusVal === 'Scheduled') $statusClass = 'status-scheduled';
                ?>
                <span id="postStatusChip" class="status-chip <?= $statusClass ?> ms-2"><?= htmlspecialchars($statusVal) ?></span>
            </h2>
            <div class="d-flex gap-2">
                <a href="index.php?page=blog" class="btn-action-light text-decoration-none">Back to List</a>
                <?php if ($id && $canCreateBlog): ?>
                    <a href="index.php?page=blog-edit&clone_id=<?= (int)$id ?>" class="btn-action-light text-decoration-none">
                        <i class="fa-regular fa-copy me-1"></i> Duplicate
                    </a>
                <?php endif; ?>
                <?php if ($canCreateBlog): ?>
                    <a href="index.php?page=blog-edit" class="btn-action-primary text-decoration-none">
                        <i class="fa-solid fa-plus me-1"></i> New Post
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Feedback Messages -->
        <?php if(isset($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-check-circle me-2"></i> <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php if (!empty($pingResults)): ?>
        <div class="alert alert-info">
            <strong>Search Engine Ping:</strong>
            <?php foreach ($pingResults as $ping): ?>
                <span class="ms-2 badge <?= !empty($ping['ok']) ? 'bg-success' : 'bg-warning text-dark' ?>">
                    <?= htmlspecialchars($ping['engine']) ?>: <?= htmlspecialchars($ping['message']) ?>
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if(isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= $error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <!-- MAIN FORM AREA -->
        <div class="form-group">
            <label class="form-label">Blog Title (H1) <span class="required-star">*</span></label>
            <input type="text" name="title" id="postTitle" class="form-control-custom" placeholder="Example: Universal Social Charge (USC) Ireland Guide 2025" value="<?= htmlspecialchars($post['title']) ?>" onkeyup="updateCount(this, 60); generateSlugIfAllowed();">
            <div class="char-count"><span id="titleCount">0</span>/60 characters</div>
        </div>

        <div class="form-group">
            <label class="form-label">Slug (URL) <span class="required-star">*</span></label>
            <input type="text" name="slug" id="postSlug" class="form-control-custom" placeholder="Auto-generated from title (editable)" value="<?= htmlspecialchars($post['slug']) ?>">
            <div class="small text-muted mt-1">Auto-generated from title (editable)</div>
            <div id="slugFeedback" class="slug-feedback"></div>
        </div>

        <div class="form-group">
            <label class="form-label">Excerpt</label>
            <textarea name="excerpt" class="form-control-custom" rows="3" placeholder="Short description of your post (optional)" onkeyup="updateCount(this, 160)"><?= htmlspecialchars($post['excerpt']) ?></textarea>
            <div class="char-count"><span id="excerptCount">0</span>/160 characters</div>
        </div>

        <!-- PLAIN TEXTAREA EDITOR -->
        <div style="margin-bottom: 20px;">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label mb-0">Content (Body) <span style="color: #ef4444">*</span></label>
                <div class="d-flex gap-2">
                    <!-- Helper Badge -->
                    <!-- <span class="badge bg-info text-dark d-flex align-items-center"><i class="fa-brands fa-markdown me-1"></i> Supports Copy-Paste from ChatGPT</span> -->
                    <button type="button" class="btn btn-sm btn-warning text-dark fw-bold" data-bs-toggle="modal" data-bs-target="#aiAssistantModal">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i> AI Assistant
                    </button>
                </div>
            </div>
            <div class="editor-toolbar-row">
                <button type="button" class="quick-block-btn" onclick="insertQuickBlock('cta')">+ CTA Block</button>
                <button type="button" class="quick-block-btn" onclick="insertQuickBlock('faq')">+ FAQ Block</button>
                <button type="button" class="quick-block-btn" onclick="insertQuickBlock('table')">+ Comparison Table</button>
                <button type="button" class="quick-block-btn" onclick="insertQuickBlock('proscons')">+ Pros/Cons</button>
            </div>
            
            <!-- Hidden Input for Form Submission -->
            <input type="hidden" name="content" id="hiddenContent">
            
            <!-- Quill Editor Container -->
            <div id="quillEditor" style="height: 500px; background-color: #fff;">
                <?= $post['content'] ?>
            </div>
            <div id="contentFallbackEditorWrap" style="display:none; margin-top: 10px;">
                <div class="editor-toolbar-row">
                    <button type="button" class="quick-block-btn" onclick="fallbackCmd('bold')"><b>B</b></button>
                    <button type="button" class="quick-block-btn" onclick="fallbackCmd('italic')"><i>I</i></button>
                    <button type="button" class="quick-block-btn" onclick="fallbackCmd('underline')"><u>U</u></button>
                    <button type="button" class="quick-block-btn" onclick="fallbackCmd('formatBlock','<h2>')">H2</button>
                    <button type="button" class="quick-block-btn" onclick="fallbackCmd('insertUnorderedList')">List</button>
                    <button type="button" class="quick-block-btn" onclick="fallbackInsertLink()">Link</button>
                </div>
                <div id="contentFallbackEditor" class="form-control-custom" contenteditable="true" style="min-height: 360px; background: #fff; overflow: auto;"><?= $post['content'] ?></div>
            </div>
            <div class="autosave-label" id="editorStats">0 words • 0 min read</div>
            <div class="autosave-label" id="autosaveStatus">Autosave: waiting...</div>

            <!-- Custom Editor Styles -->
            <style>
                .ql-toolbar { border-radius: 6px 6px 0 0; background-color: #f8f9fa; border-color: #dee2e6; }
                .ql-container { border-radius: 0 0 6px 6px; border-color: #dee2e6; font-family: 'Inter', sans-serif; font-size: 16px; }
                .ql-editor { min-height: 300px; }
            </style>
        </div>

        <div class="section-card">
            <h4 class="section-title">SEO Settings</h4>

            <div class="form-group mb-4">
                <label class="form-label">Focus Keyword <span class="required-star">*</span></label>
                <input type="text" name="focus_keyword" class="form-control-custom" placeholder="e.g. solar panels ireland" value="<?= htmlspecialchars($post['focus_keyword'] ?? '') ?>">
                <div class="small text-muted mt-1">Primary keyword this post should rank for in Google</div>
            </div>
            
            <div class="form-group mb-4">
                <label class="form-label">Meta Title</label>
                <input type="text" name="meta_title" class="form-control-custom" placeholder="SEO-optimized title (55-60 characters)" value="<?= htmlspecialchars($post['meta_title']) ?>" onkeyup="updateCount(this, 60)">
                <div class="char-count"><span id="metaTitleCount">0</span>/60 characters</div>
            </div>

            <div class="form-group mb-4">
                <label class="form-label">Meta Description</label>
                <textarea name="meta_description" class="form-control-custom" rows="3" placeholder="Brief description for search engines (150-160 characters)" onkeyup="updateCount(this, 160)"><?= htmlspecialchars($post['meta_description']) ?></textarea>
                <div class="char-count"><span id="metaDescCount">0</span>/160 characters</div>
            </div>

            <div class="form-group mb-0">
                <label class="form-label">Robots Index</label>
                <div class="d-flex align-items-center gap-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="robots_index" id="robotsIndexToggle" value="1" <?= (!isset($post['robots_index']) || $post['robots_index'] == 1) ? 'checked' : '' ?> style="width: 3em; height: 1.5em; cursor: pointer;">
                        <label class="form-check-label ms-2" for="robotsIndexToggle" id="robotsLabel" style="font-weight: 500;">
                            <?= (!isset($post['robots_index']) || $post['robots_index'] == 1) ? 'Index — Google will show this page' : 'NoIndex — Google will NOT show this page' ?>
                        </label>
                    </div>
                </div>
                <div class="small text-muted mt-1">Turn OFF to hide this post from Google search results</div>
            </div>
        </div>

        <div class="section-card">
            <h4 class="section-title">Featured Image</h4>
            
            <div class="form-group mb-4">
                <label class="form-label">Image <span class="required-star">*</span></label>
                <input type="file" name="featured_image" class="form-control-custom" accept="image/png, image/jpeg, image/jpg, image/webp, image/gif, image/*">
                <div class="small text-muted mt-1">Supports WebP, PNG, JPG, JPEG (16:9 or any ratio). Images are displayed in full without cropping.</div>
                <?php if($post['featured_image']): ?>
                    <div class="mt-2">
                        <img src="../<?= htmlspecialchars($post['featured_image']) ?>" alt="Preview" style="max-width: 220px; max-height: 120px; border-radius: 6px; border: 1px solid #ddd; object-fit: contain; background: #fafafa; display: block;" onerror="this.style.display='none'">
                        <div class="text-primary small mt-1"><i class="fa-solid fa-check me-1"></i> Current image: <?= basename($post['featured_image']) ?></div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-group mb-0">
                <label class="form-label">Image Alt Text</label>
                <input type="text" name="image_alt_text" class="form-control-custom" placeholder="SEO-friendly image description" value="<?= htmlspecialchars($post['image_alt_text']) ?>" onkeyup="updateCount(this, 125)">
                <div class="char-count"><span id="altCount">0</span>/125 characters</div>
            </div>
        </div>

        <div class="section-card">
            <h4 class="section-title">Organization</h4>
            
            <div class="form-group mb-4">
                <label class="form-label">Category <span class="required-star">*</span></label>
                <select name="category_id" class="form-control-custom form-select">
                    <option value="">Select Category</option>
                    <?php foreach($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $post['category_id'] == $cat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label class="form-label">Tags</label>
                <input type="text" name="tags" class="form-control-custom" placeholder="seo, marketing, tips" value="<?= htmlspecialchars($post['tags']) ?>">
                <div class="small text-muted mt-1">Separate with commas - Helps with internal linking + SEO</div>
            </div>
        </div>

        <div class="section-card mb-5">
            <h4 class="section-title">Publishing</h4>
            
            <div class="form-group mb-4">
                <label class="form-label">Author Name <span class="required-star">*</span></label>
                <input type="text" name="author" class="form-control-custom" value="<?= htmlspecialchars($post['author']) ?>">
            </div>
            
            <div class="form-group mb-0">
                <label class="form-label">Publish Date</label>
                <input type="datetime-local" name="published_at" class="form-control-custom" value="<?= $post['created_at'] ? date('Y-m-d\TH:i', strtotime($post['created_at'])) : '' ?>">
                <div class="small text-muted mt-1">Leave empty to publish immediately</div>
                <div class="small text-muted mt-1">Timezone: Europe/Dublin (Ireland server time)</div>
            </div>
        </div>

        <div class="section-card">
            <h4 class="section-title">Internal Link Suggestions</h4>
            <div class="form-group mb-3">
                <label class="form-label">Search keyword/topic</label>
                <div class="d-flex gap-2">
                    <input type="text" id="linkSuggestQuery" class="form-control-custom" placeholder="e.g. solar grant ireland">
                    <button type="button" class="btn btn-sm btn-primary" onclick="searchInternalLinks()">Find</button>
                </div>
            </div>
            <div id="internalLinkResults" class="small text-muted">No suggestions yet.</div>
        </div>

        <div class="section-card mb-5">
            <h4 class="section-title">Revision History</h4>
            <div class="small text-muted mb-2">Each manual save creates a snapshot. You can restore any revision.</div>
            <div id="revisionList" class="small text-muted">Open an existing post to see revision history.</div>
        </div>

         <div class="bottom-bar">
            <div class="bottom-bar-left">
                <button type="button" onclick="openPreviewWindow(false)" class="btn btn-light btn-sm fw-bold border-0 text-primary bg-white"><i class="fa-regular fa-eye me-1"></i> Preview</button>
            </div>
            <div class="d-flex gap-3 align-items-center">
                <button type="button" onclick="openPreviewWindow(true)" class="btn btn-outline-light btn-sm border-0"><i class="fa-solid fa-expand me-1"></i> Full Preview</button>
                <button type="submit" name="submit_action" value="save_draft" onclick="setQuickAction('draft')" class="btn btn-outline-light fw-bold px-4">
                    <i class="fa-regular fa-file me-2"></i> Save Draft
                </button>
                <?php if ($canPublishBlog): ?>
                    <button type="submit" name="submit_action" value="publish_now" onclick="setQuickAction('publish')" class="btn btn-light fw-bold px-4" style="color: #2563eb;">
                        <i class="fa-solid fa-paper-plane me-2"></i> Publish Now
                    </button>
                <?php endif; ?>
            </div>
        </div>

    </form>

    <aside class="floating-insights">
        <h6><i class="fa-solid fa-chart-line me-1"></i> Live SEO Insights</h6>
        <div class="insight-card">
            <div class="insight-line"><span>SEO Score</span><span id="seoScoreBadge" class="score-pill">0/100</span></div>
            <div class="insight-line"><span>Words</span><span id="metricWords">0</span></div>
            <div class="insight-line"><span>Reading Time</span><span id="metricReadTime">0 min</span></div>
            <div class="insight-line"><span>Internal Links</span><span id="metricInternalLinks">0</span></div>
            <div class="insight-line"><span>External Links</span><span id="metricExternalLinks">0</span></div>
            <div class="insight-line"><span>H2 Headings</span><span id="metricH2">0</span></div>
        </div>

        <div class="insight-card">
            <h6 style="margin-bottom:8px;">Google Snippet Preview</h6>
            <div class="seo-preview-box">
                <div class="seo-preview-title" id="snippetTitle">Your Meta Title</div>
                <div class="seo-preview-url" id="snippetUrl">https://www.lvprenewables.ie/your-slug</div>
                <p class="seo-preview-desc" id="snippetDesc">Your meta description will appear here.</p>
            </div>
        </div>

        <div class="insight-card">
            <h6 style="margin-bottom:8px;">Content Health</h6>
            <div id="contentHealthAlerts" class="small text-muted">No checks yet.</div>
        </div>

        <div class="insight-card">
            <h6 style="margin-bottom:8px;">Checklist</h6>
            <div id="publishChecklist" class="small text-muted">Start writing to see checklist.</div>
        </div>
    </aside>
</div>
<div id="autosaveToast" class="autosave-toast" role="status" aria-live="polite"></div>

<!-- AI ASSISTANT MODAL -->
<div class="modal fade" id="aiAssistantModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-robot me-2"></i>AI Blog Assistant</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                
                <ul class="nav nav-tabs mb-4" id="aiTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active text-dark fw-bold" id="generator-tab" data-bs-toggle="tab" data-bs-target="#generator-content" type="button" role="tab">Smart Template</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link text-dark" id="prompt-tab" data-bs-toggle="tab" data-bs-target="#prompt-content" type="button" role="tab">Prompt Builder</button>
                    </li>
                </ul>

                <div class="tab-content" id="aiTabsContent">
                    
                    <!-- Tab 1: Mockup Generator -->
                    <div class="tab-pane fade show active" id="generator-content" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Enter Topic / Title</label>
                            <input type="text" id="aiTopic" class="form-control" placeholder="e.g. Solar Panels in Ireland Winter Efficiency">
                        </div>
                         <div class="mb-3">
                            <label class="form-label fw-bold">Post Type</label>
                            <select id="aiType" class="form-select">
                                <option value="guide">Comprehensive Guide</option>
                                <option value="listicle">Listicle (Top 5/10)</option>
                                <option value="news">News Update</option>
                            </select>
                        </div>
                        <div class="d-grid">
                            <button type="button" class="btn btn-primary" onclick="generateAIContent()">
                                <i class="fa-solid fa-bolt me-2"></i> Generate & Insert Content
                            </button>
                            <small class="text-muted text-center mt-2">This will replace current content with a structured template.</small>
                        </div>
                    </div>

                    <!-- Tab 2: Prompt Builder -->
                    <div class="tab-pane fade" id="prompt-content" role="tabpanel">
                        <p class="text-muted small">Use this to generate a prompt you can paste into ChatGPT/Gemini.</p>
                        <div class="mb-3">
                            <label class="form-label">Topic</label>
                            <input type="text" id="promptTopic" class="form-control" placeholder="e.g. Solar Grants 2026">
                        </div>
                        <div class="mb-3">
                            <button type="button" class="btn btn-dark btn-sm" onclick="createPrompt()">Create Prompt</button>
                        </div>
                        <div class="mb-3">
                            <textarea id="promptOutput" class="form-control" rows="4"></textarea>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="copyPrompt()">Copy to Clipboard</button>
                    </div>

                </div>

            </div>
        </div>
    </div>
</div>

<script>
    // AI Generator Logic
    function activateFallbackEditor(reasonMessage) {
        const quillEl = document.getElementById('quillEditor');
        const fallbackWrap = document.getElementById('contentFallbackEditorWrap');
        const status = document.getElementById('autosaveStatus');

        if (quillEl) {
            quillEl.style.display = 'none';
        }
        if (fallbackWrap) {
            fallbackWrap.style.display = 'block';
        }
        if (status && reasonMessage) {
            status.textContent = reasonMessage;
        }
    }

    function fallbackCmd(command, value = null) {
        const fallback = document.getElementById('contentFallbackEditor');
        if (!fallback) return;
        fallback.focus();
        document.execCommand(command, false, value);
        setDirty(true);
        updateInsightsPanel();
    }

    function fallbackInsertLink() {
        const url = prompt('Enter URL');
        if (!url) return;
        fallbackCmd('createLink', url);
    }

    function generateAIContent() {
        const topic = document.getElementById('aiTopic').value;
        const type = document.getElementById('aiType').value;
        
        if (!topic) {
            alert("Please enter a topic first.");
            return;
        }

        let content = "";

        if (type === 'guide') {
            content = `<h2>Introduction</h2>\n<p>As we move into 2026, <strong>${topic}</strong> has become a crucial topic for homeowners and businesses alike. In this comprehensive guide, we will explore everything you need to know about ${topic}, ensuring you have all the facts before making a decision.</p>\n\n<h2>What is ${topic}?</h2>\n<p>At its core, ${topic} refers to a system or process designed to optimize efficiency and value. Understanding the basics is the first step towards maximizing its potential.</p>\n\n<h2>Key Benefits</h2>\n<ul>\n    <li><strong>Efficiency:</strong> Modern solutions are designed to work smarter, not harder.</li>\n    <li><strong>Cost Savings:</strong> Reduce your overheads significantly over time.</li>\n    <li><strong>Sustainability:</strong> Contribute to a greener future with eco-friendly choices.</li>\n</ul>\n\n<h2>Common Myths About ${topic}</h2>\n<p>There are many misconceptions floating around. Let's debunk a few:</p>\n<ul>\n    <li><em>Myth 1: It's too expensive.</em> Truth: Grants and savings often offset the cost.</li>\n    <li><em>Myth 2: It doesn't work in winter.</em> Truth: Modern technology ensures year-round performance.</li>\n</ul>\n\n<h2>Conclusion</h2>\n<p>Investing in ${topic} is a smart move for the future. Contact us today to learn more!</p>`;
        } else if (type === 'listicle') {
            content = `<h2>Top 5 Things You Need to Know About ${topic}</h2>\n<p>If you are looking into <strong>${topic}</strong>, you prefer quick facts. Here are the top 5 things you need to know:</p>\n\n<h3>1. It Saves Money</h3>\n<p>One of the biggest advantages of ${topic} is the potential for long-term savings.</p>\n\n<h3>2. It's Environmentally Friendly</h3>\n<p>Reducing your carbon footprint is easier than ever with ${topic}.</p>\n\n<h3>3. Low Maintenance</h3>\n<p>Once installed or set up, ${topic} requires very little ongoing maintenance.</p>\n\n<h3>4. Increases Property Value</h3>\n<p>Homes and businesses with ${topic} often see a bump in their valuation.</p>\n\n<h3>5. Future Proof</h3>\n<p>With regulations tightening, getting ahead with ${topic} puts you in a great position.</p>\n\n<h2>Final Thoughts</h2>\n<p>Don't wait! Start your journey with ${topic} today.</p>`;
        } else {
            content = `<h2>Breaking News: ${topic}</h2>\n<p><strong>Date: ${new Date().toLocaleDateString()}</strong></p>\n<p>We have an exciting update regarding <strong>${topic}</strong>.</p>\n\n<h2>What's Changing?</h2>\n<p>Recent developments have shown a significant shift in how ${topic} is being handled. This is great news for consumers.</p>\n\n<h2>How This Affects You</h2>\n<p>If you are a current customer or looking to join, this change means better service and more options.</p>\n\n<p>Stay tuned for more updates!</p>`;
        }

        // Insert into Quill
        if(window.quill) {
             // Use clipboard to handle HTML roughly
            window.quill.clipboard.dangerouslyPasteHTML(content);
        } else {
            const fallback = document.getElementById('contentFallbackEditor');
            if (fallback) {
                fallback.innerHTML = content;
            }
            setDirty(true);
            updateInsightsPanel();
            updateAutosaveStatus('Editor fallback active');
        }
        
        // Close modal
        const modalEl = document.getElementById('aiAssistantModal');
        const modal = bootstrap.Modal.getInstance(modalEl);
        modal.hide();
    }

    function initQuillEditor() {
        if (!document.getElementById('quillEditor') || typeof Quill !== 'function') {
            return false;
        }

        if (window.quill) {
            return true;
        }

        // Define Toolbar
        var toolbarOptions = [
            [{ 'header': [2, 3, 4, 5, 6, false] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'color': [] }, { 'background': [] }],
            [{ 'align': [] }],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            ['link', 'image', 'video'],
            ['blockquote', 'code-block'],
            ['clean']
        ];

        window.quill = new Quill('#quillEditor', {
            theme: 'snow',
            placeholder: 'Paste your blog content here...',
            modules: {
                toolbar: toolbarOptions
            }
        });

        var form = document.getElementById('blogForm');
        if (form) {
            form.addEventListener('submit', function() {
                var htmlContent = window.quill.root.innerHTML;
                document.getElementById('hiddenContent').value = htmlContent;
            });
        }

        return true;
    }

    function loadScript(src) {
        return new Promise(function(resolve, reject) {
            var existing = document.querySelector('script[data-dynamic-src=\"' + src + '\"]');
            if (existing) {
                existing.addEventListener('load', function() { resolve(true); });
                existing.addEventListener('error', function() { reject(new Error('Failed: ' + src)); });
                return;
            }

            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.dataset.dynamicSrc = src;
            script.onload = function() { resolve(true); };
            script.onerror = function() { reject(new Error('Failed: ' + src)); };
            document.head.appendChild(script);
        });
    }

    async function ensureRichEditor() {
        if (!document.getElementById('quillEditor')) return;

        // 1) Try preloaded local script from admin layout.
        if (initQuillEditor()) return;

        try {
            // 2) Force-load local Quill script (cache-busting).
            await loadScript('js/quill.min.js?v=' + Date.now());
            if (initQuillEditor()) return;
        } catch (e) {
            // Continue to CDN fallback.
        }

        try {
            // 3) CDN fallback.
            await loadScript('https://cdn.quilljs.com/1.3.7/quill.min.js');
            if (initQuillEditor()) return;
        } catch (e) {
            // Continue to fallback editor.
        }

        activateFallbackEditor('Rich editor failed. Using fallback editor.');
    }

    // Initialize Quill Editor
    document.addEventListener("DOMContentLoaded", function() {
        ensureRichEditor();
    });

    // Prompt Builder Logic
    function createPrompt() {
        const topic = document.getElementById('promptTopic').value;
        const prompt = `Write a high-quality, SEO-optimized blog post about "${topic}". The target audience is homeowners in Ireland interested in Renewable Energy. Structure the post with a catchy H1 title, an engaging introduction, 3-4 clearly defined H2 sections with bullet points where appropriate, and a strong conclusion with a call to action. Tone should be professional yet accessible.`;
        document.getElementById('promptOutput').value = prompt;
    }

    function copyPrompt() {
        const copyText = document.getElementById("promptOutput");
        copyText.select();
        navigator.clipboard.writeText(copyText.value);
        alert("Prompt copied!");
    }
</script>

<script>
    const isEditMode = <?= $id ? 'true' : 'false' ?>;
    let slugManuallyEdited = false;
    let isDirty = false;
    let lastSavedAt = null;
    let autosaveInFlight = false;
    let slugCheckTimer = null;
    let autosaveTimer = null;
    let autosaveToastTimer = null;

    function updateCount(input, max) {
        const count = (input.value || '').length;
        const counterId = input.getAttribute('name') === 'title' ? 'titleCount' :
            input.getAttribute('name') === 'excerpt' ? 'excerptCount' :
            input.getAttribute('name') === 'meta_title' ? 'metaTitleCount' :
            input.getAttribute('name') === 'meta_description' ? 'metaDescCount' :
            input.getAttribute('name') === 'image_alt_text' ? 'altCount' : null;

        if (!counterId) return;
        const el = document.getElementById(counterId);
        if (!el) return;
        el.innerText = count;
        el.style.color = count > max ? 'red' : '#6b7280';
    }

    function setDirty(flag = true) {
        isDirty = flag;
    }

    function updateAutosaveStatus(text) {
        const box = document.getElementById('autosaveStatus');
        if (box) box.textContent = text;
    }

    function getCsrfToken() {
        return document.getElementById('csrfTokenField')?.value || '';
    }

    function syncTimezoneFields() {
        const offsetField = document.getElementById('publishedTzOffsetField');
        const tzNameField = document.getElementById('publishedTzNameField');
        if (offsetField) offsetField.value = String(new Date().getTimezoneOffset());
        if (tzNameField) {
            try {
                tzNameField.value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
            } catch (e) {
                tzNameField.value = '';
            }
        }
    }

    function showAutosaveToast(message, type = 'success') {
        const toast = document.getElementById('autosaveToast');
        if (!toast) return;
        toast.textContent = message;
        toast.classList.remove('success', 'error', 'show');
        toast.classList.add(type === 'error' ? 'error' : 'success');
        // force reflow for repeated animations
        void toast.offsetWidth;
        toast.classList.add('show');
        if (autosaveToastTimer) clearTimeout(autosaveToastTimer);
        autosaveToastTimer = setTimeout(() => {
            toast.classList.remove('show');
        }, 2200);
    }

    function cleanSlug(value) {
        return (value || '')
            .toLowerCase()
            .replace(/[^a-z0-9-]+/g, '-')
            .replace(/-{2,}/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    function checkSlugAvailability() {
        const slugField = document.getElementById('postSlug');
        const feedback = document.getElementById('slugFeedback');
        if (!slugField || !feedback) return;

        const slug = cleanSlug(slugField.value);
        if (!slug) {
            feedback.className = 'slug-feedback bad';
            feedback.textContent = 'Slug required.';
            return;
        }
        const postId = document.getElementById('postIdField') ? document.getElementById('postIdField').value : '';
        const url = `api/check-slug.php?slug=${encodeURIComponent(slug)}&exclude_id=${encodeURIComponent(postId || '')}`;

        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) return;
                if (data.available) {
                    feedback.className = 'slug-feedback ok';
                    feedback.textContent = 'Slug available.';
                } else {
                    feedback.className = 'slug-feedback bad';
                    const suggestion = data.suggestion || slug + '-2';
                    feedback.innerHTML = `Slug already exists. Suggested: <strong>${escapeHtml(suggestion)}</strong> <button type="button" class="btn btn-link btn-sm p-0 ms-1" onclick="applySlugSuggestion('${suggestion}')">Use</button>`;
                }
            })
            .catch(() => {
                feedback.className = 'slug-feedback';
                feedback.textContent = 'Slug check unavailable right now.';
            });
    }

    function applySlugSuggestion(value) {
        const slugField = document.getElementById('postSlug');
        if (!slugField) return;
        slugField.value = value;
        setDirty(true);
        checkSlugAvailability();
        updateSnippetPreview();
    }

    function generateSlug() {
        const stopWords = ['a','an','the','and','or','but','is','are','was','were','in','on','at','to','for','of','with','by','from','as','into','about','between','through','during','before','after','above','below','this','that','these','those','it','its'];
        const titleEl = document.getElementById('postTitle');
        if (!titleEl) return;
        const words = (titleEl.value || '').toLowerCase().trim().split(/\s+/);
        const filtered = words.filter(w => !stopWords.includes(w) && w.length > 0);
        const slug = filtered.join('-')
            .replace(/[^a-z0-9-]+/g, '')
            .replace(/^-+|-+$/g, '')
            .replace(/-{2,}/g, '-');
        const slugField = document.getElementById('postSlug');
        if (slugField) slugField.value = slug;
    }

    function generateSlugIfAllowed() {
        if (isEditMode) return;
        if (slugManuallyEdited) return;
        generateSlug();
        clearTimeout(slugCheckTimer);
        slugCheckTimer = setTimeout(checkSlugAvailability, 280);
    }

    function updateStatusChip(status) {
        const chip = document.getElementById('postStatusChip');
        if (!chip) return;
        chip.classList.remove('status-draft', 'status-published', 'status-scheduled');
        chip.textContent = status;
        if (status === 'Published') chip.classList.add('status-published');
        else if (status === 'Scheduled') chip.classList.add('status-scheduled');
        else chip.classList.add('status-draft');
    }

    function setQuickAction(action) {
        const statusField = document.getElementById('postStatusField');
        const dt = document.querySelector('input[name="published_at"]');
        if (!statusField) return;

        if (action === 'publish') {
            let status = 'Published';
            if (dt && dt.value) {
                const chosen = new Date(dt.value);
                if (!Number.isNaN(chosen.getTime()) && chosen.getTime() > Date.now()) {
                    status = 'Scheduled';
                }
            }
            statusField.value = status;
            updateStatusChip(status);
        } else {
            statusField.value = 'Draft';
            updateStatusChip('Draft');
        }
    }

    function getEditorHtml() {
        if (window.quill) {
            return window.quill.root.innerHTML;
        }
        const fallback = document.getElementById('contentFallbackEditor');
        if (fallback) {
            return fallback.innerHTML || '';
        }
        return (document.getElementById('hiddenContent') ? document.getElementById('hiddenContent').value : '');
    }

    function getEditorText() {
        if (window.quill) {
            return window.quill.getText() || '';
        }
        const fallback = document.getElementById('contentFallbackEditor');
        return fallback ? (fallback.textContent || '') : '';
    }

    function calculateSeoMetrics() {
        const title = (document.getElementById('postTitle')?.value || '').trim();
        const slug = (document.getElementById('postSlug')?.value || '').trim();
        const metaTitle = (document.querySelector('input[name="meta_title"]')?.value || '').trim();
        const metaDesc = (document.querySelector('textarea[name="meta_description"]')?.value || '').trim();
        const focus = (document.querySelector('input[name="focus_keyword"]')?.value || '').trim().toLowerCase();
        const imageAlt = (document.querySelector('input[name="image_alt_text"]')?.value || '').trim();

        const html = getEditorHtml();
        const text = getEditorText().trim();
        const words = text ? text.split(/\s+/).filter(Boolean).length : 0;
        const readMinutes = Math.max(1, Math.ceil(words / 220));
        const h2Count = (html.match(/<h2[\s>]/gi) || []).length;
        const links = html.match(/<a[^>]*href=["']([^"']+)["'][^>]*>/gi) || [];
        let internalLinks = 0;
        let externalLinks = 0;
        links.forEach(linkHtml => {
            const m = linkHtml.match(/href=["']([^"']+)["']/i);
            const href = m ? m[1] : '';
            if (!href) return;
            if (href.startsWith('http') && !href.includes(window.location.hostname)) externalLinks++;
            else internalLinks++;
        });

        let score = 0;
        if (title.length >= 40 && title.length <= 65) score += 15;
        if (metaTitle.length >= 50 && metaTitle.length <= 60) score += 20;
        if (metaDesc.length >= 130 && metaDesc.length <= 160) score += 15;
        if (words >= 300) score += 15;
        if (h2Count >= 2) score += 10;
        if (internalLinks >= 1) score += 10;
        if (externalLinks >= 1) score += 5;
        if (imageAlt.length >= 5) score += 5;
        if (slug.length >= 3) score += 5;
        if (focus && text.toLowerCase().includes(focus)) score += 10;
        if (score > 100) score = 100;

        return { title, slug, metaTitle, metaDesc, focus, words, readMinutes, h2Count, internalLinks, externalLinks, score, text, html, imageAlt };
    }

    function updateSnippetPreview() {
        const m = calculateSeoMetrics();
        const t = document.getElementById('snippetTitle');
        const u = document.getElementById('snippetUrl');
        const d = document.getElementById('snippetDesc');
        if (t) t.textContent = m.metaTitle || m.title || 'Your Meta Title';
        if (u) u.textContent = `https://www.lvprenewables.ie/${m.slug || 'your-slug'}`;
        if (d) d.textContent = m.metaDesc || 'Your meta description will appear here.';
    }

    function updateInsightsPanel() {
        const m = calculateSeoMetrics();
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('metricWords', m.words);
        set('metricReadTime', `${m.readMinutes} min`);
        set('metricInternalLinks', m.internalLinks);
        set('metricExternalLinks', m.externalLinks);
        set('metricH2', m.h2Count);
        set('editorStats', `${m.words} words • ${m.readMinutes} min read`);
        set('seoScoreBadge', `${m.score}/100`);

        const alerts = [];
        if (!m.title) alerts.push('Missing title.');
        if (m.words < 300) alerts.push('Content is short (<300 words).');
        if (m.h2Count < 2) alerts.push('Add at least 2 H2 headings.');
        if (m.internalLinks < 1) alerts.push('Add internal link(s).');
        if (!m.imageAlt) alerts.push('Image alt text missing.');
        if (m.focus && !m.text.toLowerCase().includes(m.focus)) alerts.push('Focus keyword not found in content.');
        if (!m.metaDesc) alerts.push('Meta description missing.');
        const h3Count = (m.html.match(/<h3[\s>]/gi) || []).length;
        if (h3Count > 0 && m.h2Count === 0) alerts.push('Heading order issue: H3 found without H2.');
        const genericAnchor = (m.html.match(/>(click here|read more|here)<\/a>/gi) || []).length;
        if (genericAnchor > 0) alerts.push('Accessibility: replace generic anchor text (click here/read more).');
        if (!document.querySelector('input[name="author"]')?.value?.trim()) alerts.push('Schema helper: author is required.');
        if (!document.querySelector('input[name="published_at"]')?.value?.trim()) alerts.push('Schema helper: publish date is recommended.');
        if (!document.querySelector('input[name="existing_image"]')?.value && !(document.querySelector('input[name="featured_image"]')?.files?.length > 0)) {
            alerts.push('Schema helper: article image is missing.');
        }
        const healthEl = document.getElementById('contentHealthAlerts');
        if (healthEl) healthEl.innerHTML = alerts.length ? alerts.map(a => `<div class="mb-1">- ${escapeHtml(a)}</div>`).join('') : '<span class="text-success">Looks healthy.</span>';

        const checklistItems = [
            { ok: m.title.length >= 40 && m.title.length <= 65, label: 'Title length optimized' },
            { ok: m.metaTitle.length >= 50 && m.metaTitle.length <= 60, label: 'Meta title optimized' },
            { ok: m.metaDesc.length >= 130 && m.metaDesc.length <= 160, label: 'Meta description optimized' },
            { ok: m.words >= 300, label: 'Minimum content depth (300+ words)' },
            { ok: m.h2Count >= 2, label: 'Heading structure (H2 sections)' },
            { ok: m.internalLinks >= 1, label: 'At least one internal link' },
            { ok: !!document.querySelector('input[name="author"]')?.value?.trim(), label: 'Author present (schema)' },
            { ok: !!document.querySelector('input[name="published_at"]')?.value?.trim(), label: 'Publish date present (schema)' }
        ];
        const checklist = document.getElementById('publishChecklist');
        if (checklist) {
            checklist.innerHTML = checklistItems.map(item => `<div class="${item.ok ? 'text-success' : 'text-muted'}">${item.ok ? '✓' : '•'} ${escapeHtml(item.label)}</div>`).join('');
        }
        updateSnippetPreview();
    }

    async function autosaveDraft() {
        if (autosaveInFlight || !isDirty) return;
        autosaveInFlight = true;
        syncTimezoneFields();
        updateAutosaveStatus('Autosave: saving...');

        const fd = new FormData();
        fd.append('id', document.getElementById('postIdField')?.value || '');
        fd.append('title', document.getElementById('postTitle')?.value || '');
        fd.append('slug', document.getElementById('postSlug')?.value || '');
        fd.append('excerpt', document.querySelector('textarea[name="excerpt"]')?.value || '');
        fd.append('content', getEditorHtml());
        fd.append('meta_title', document.querySelector('input[name="meta_title"]')?.value || '');
        fd.append('meta_description', document.querySelector('textarea[name="meta_description"]')?.value || '');
        fd.append('focus_keyword', document.querySelector('input[name="focus_keyword"]')?.value || '');
        fd.append('robots_index', document.getElementById('robotsIndexToggle')?.checked ? '1' : '0');
        fd.append('category_id', document.querySelector('select[name="category_id"]')?.value || '');
        fd.append('tags', document.querySelector('input[name="tags"]')?.value || '');
        fd.append('author', document.querySelector('input[name="author"]')?.value || '');
        fd.append('published_at', document.querySelector('input[name="published_at"]')?.value || '');
        fd.append('published_tz_offset', document.getElementById('publishedTzOffsetField')?.value || String(new Date().getTimezoneOffset()));
        fd.append('published_tz_name', document.getElementById('publishedTzNameField')?.value || '');
        fd.append('existing_image', document.querySelector('input[name="existing_image"]')?.value || '');
        fd.append('image_alt_text', document.querySelector('input[name="image_alt_text"]')?.value || '');
        fd.append('existing_created_at', document.querySelector('input[name="existing_created_at"]')?.value || '');
        fd.append('csrf_token', getCsrfToken());

        try {
            const resp = await fetch('api/blog-autosave.php', { method: 'POST', body: fd });
            const data = await resp.json();
            if (data && data.success) {
                if (data.id && document.getElementById('postIdField')) {
                    const idField = document.getElementById('postIdField');
                    if (!idField.value) {
                        idField.value = data.id;
                        const url = new URL(window.location.href);
                        url.searchParams.set('page', 'blog-edit');
                        url.searchParams.set('id', data.id);
                        window.history.replaceState({}, '', url.toString());
                    }
                }
                lastSavedAt = new Date();
                isDirty = false;
                updateStatusChip(data.status || 'Draft');
                updateAutosaveStatus(`Autosave: saved at ${lastSavedAt.toLocaleTimeString()}`);
                showAutosaveToast(`Draft saved at ${lastSavedAt.toLocaleTimeString()}`, 'success');
            } else {
                updateAutosaveStatus('Autosave: failed');
                showAutosaveToast('Autosave failed. Please save manually.', 'error');
            }
        } catch (e) {
            updateAutosaveStatus('Autosave: failed');
            showAutosaveToast('Autosave failed. Please check connection.', 'error');
        } finally {
            autosaveInFlight = false;
        }
    }

    function attachDirtyListeners() {
        document.querySelectorAll('input, textarea, select').forEach(el => {
            el.addEventListener('input', () => {
                setDirty(true);
                updateInsightsPanel();
            });
            el.addEventListener('change', () => {
                setDirty(true);
                updateInsightsPanel();
            });
        });
        if (window.quill) {
            window.quill.on('text-change', () => {
                setDirty(true);
                updateInsightsPanel();
            });
        } else {
            const fallback = document.getElementById('contentFallbackEditor');
            if (fallback) {
                fallback.addEventListener('input', () => {
                    setDirty(true);
                    updateInsightsPanel();
                });
            }
        }
    }

    async function searchInternalLinks() {
        const q = (document.getElementById('linkSuggestQuery')?.value || '').trim();
        const holder = document.getElementById('internalLinkResults');
        if (!holder) return;
        if (!q) {
            holder.textContent = 'Enter a keyword first.';
            return;
        }
        const postId = document.getElementById('postIdField')?.value || '';
        holder.textContent = 'Searching...';
        try {
            const r = await fetch(`api/internal-link-suggestions.php?q=${encodeURIComponent(q)}&post_id=${encodeURIComponent(postId)}&limit=8`);
            const data = await r.json();
            if (!data || !data.success || !Array.isArray(data.items) || !data.items.length) {
                holder.textContent = 'No related links found.';
                return;
            }
            holder.innerHTML = data.items.map(item => `
                <div class="link-suggestion-item">
                    <div class="fw-semibold small">${escapeHtml(item.title || '')}</div>
                    <div class="text-muted small mb-1">/${escapeHtml(item.slug || '')}</div>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="insertInternalLink('${escapeHtml(item.slug || '')}', '${escapeHtml(item.title || 'Read more')}')">Insert Link</button>
                </div>
            `).join('');
        } catch (e) {
            holder.textContent = 'Unable to fetch suggestions.';
        }
    }

    function insertInternalLink(slug, title) {
        if (!window.quill) return;
        const range = window.quill.getSelection(true);
        const text = title || slug;
        const url = '/' + (slug || '').replace(/^\/+/, '');
        window.quill.insertText(range.index, text, 'link', url);
        window.quill.setSelection(range.index + text.length);
        setDirty(true);
        updateInsightsPanel();
    }

    function insertQuickBlock(type) {
        if (!window.quill) return;
        let block = '';
        if (type === 'cta') {
            block = '<h2>Ready to Get Started?</h2><p>Contact our team today for a free consultation and tailored quote.</p><p><a href="/contact">Book Your Free Consultation</a></p>';
        } else if (type === 'faq') {
            block = '<h2>Frequently Asked Questions</h2><h3>How long does installation take?</h3><p>Most projects are completed within a few days depending on complexity.</p><h3>Is grant support available?</h3><p>Yes, eligibility depends on current scheme rules.</p>';
        } else if (type === 'table') {
            block = '<h2>Option Comparison</h2><table border="1" cellpadding="8"><tbody><tr><th>Option</th><th>Best For</th><th>Notes</th></tr><tr><td>Basic</td><td>Small homes</td><td>Lower upfront cost</td></tr><tr><td>Advanced</td><td>High usage homes</td><td>Better long-term savings</td></tr></tbody></table>';
        } else {
            block = '<h2>Pros and Cons</h2><h3>Pros</h3><ul><li>Lower bills</li><li>Greener energy</li></ul><h3>Cons</h3><ul><li>Initial investment</li><li>Site suitability required</li></ul>';
        }
        window.quill.clipboard.dangerouslyPasteHTML(window.quill.getSelection(true).index, block);
        setDirty(true);
        updateInsightsPanel();
    }

    async function loadRevisions() {
        const holder = document.getElementById('revisionList');
        if (!holder) return;
        const postId = document.getElementById('postIdField')?.value || '';
        if (!postId) {
            holder.textContent = 'Save once to start revision tracking.';
            return;
        }
        holder.textContent = 'Loading revisions...';
        try {
            const resp = await fetch(`api/get-revisions.php?post_id=${encodeURIComponent(postId)}`);
            const data = await resp.json();
            if (!data || !data.success || !Array.isArray(data.items) || !data.items.length) {
                holder.textContent = 'No revisions found yet.';
                return;
            }
            holder.innerHTML = data.items.map(item => `
                <div class="d-flex justify-content-between align-items-center border rounded p-2 mb-2 bg-white">
                    <div>
                        <div class="small fw-semibold">${escapeHtml(item.revision_note || 'Saved')}</div>
                        <div class="small text-muted">${escapeHtml(item.created_by || 'Admin')} • ${escapeHtml(item.created_at || '')}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="restoreRevision(${Number(item.id)})">Restore</button>
                </div>
            `).join('');
        } catch (e) {
            holder.textContent = 'Unable to load revisions.';
        }
    }

    async function restoreRevision(revisionId) {
        const postId = document.getElementById('postIdField')?.value || '';
        if (!postId || !revisionId) return;
        if (!confirm('Restore this revision? Current unsaved changes will be lost.')) return;
        const fd = new FormData();
        fd.append('post_id', postId);
        fd.append('revision_id', revisionId);
        fd.append('csrf_token', getCsrfToken());
        try {
            const r = await fetch('api/restore-revision.php', { method: 'POST', body: fd });
            const data = await r.json();
            if (data && data.success) {
                location.reload();
            } else {
                alert((data && data.error) ? data.error : 'Restore failed');
            }
        } catch (e) {
            alert('Restore failed');
        }
    }

    function escapeHtml(value) {
        return (value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getAbsoluteImageUrl(pathValue) {
        if (!pathValue) return '';
        try {
            return new URL(pathValue, window.location.href).href;
        } catch (e) {
            return pathValue;
        }
    }

    function buildPreviewHtml(isFull) {
        const title = document.getElementById('postTitle') ? document.getElementById('postTitle').value : '';
        const authorInput = document.querySelector('input[name="author"]');
        const dateInput = document.querySelector('input[name="published_at"]');
        const excerptInput = document.querySelector('textarea[name="excerpt"]');
        const contentHtml = getEditorHtml();

        const author = authorInput ? authorInput.value : 'Admin';
        const publishDateRaw = dateInput ? dateInput.value : '';
        const publishDate = publishDateRaw ? new Date(publishDateRaw).toLocaleString() : 'Not scheduled';
        const excerpt = excerptInput ? excerptInput.value : '';

        let imageUrl = '';
        const featuredFile = document.querySelector('input[name="featured_image"]');
        if (featuredFile && featuredFile.files && featuredFile.files.length > 0) {
            imageUrl = URL.createObjectURL(featuredFile.files[0]);
        } else {
            const existingInput = document.querySelector('input[name="existing_image"]');
            if (existingInput && existingInput.value) {
                imageUrl = getAbsoluteImageUrl('../' + existingInput.value);
            }
        }

        const containerWidth = isFull ? '980px' : '760px';
        return `<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${escapeHtml(title || 'Untitled Preview')}</title>
    <style>
        body { margin: 0; background: #f8fafc; font-family: Inter, -apple-system, Segoe UI, sans-serif; color: #0f172a; }
        .wrap { max-width: ${containerWidth}; margin: 32px auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08); }
        .hero { padding: 28px 32px 18px; border-bottom: 1px solid #e2e8f0; }
        h1 { margin: 0 0 12px; font-size: 2rem; line-height: 1.25; }
        .meta { color: #475569; font-size: 0.92rem; margin-bottom: 10px; }
        .excerpt { color: #334155; font-size: 1rem; margin: 0; }
        .thumb { width: 100%; height: auto; display: block; border-bottom: 1px solid #e2e8f0; }
        .content { padding: 28px 32px 36px; line-height: 1.75; font-size: 1.05rem; }
        .content h2, .content h3, .content h4 { line-height: 1.35; margin-top: 1.6em; margin-bottom: 0.6em; }
        .badge { display: inline-block; background: #dbeafe; color: #1d4ed8; font-size: 0.78rem; font-weight: 700; padding: 5px 10px; border-radius: 999px; margin-bottom: 10px; }
    </style>
</head>
<body>
    <article class="wrap">
        <div class="hero">
            <span class="badge">${isFull ? 'FULL PREVIEW' : 'PREVIEW'}</span>
            <h1>${escapeHtml(title || 'Untitled Post')}</h1>
            <div class="meta">By ${escapeHtml(author || 'Admin')} · ${escapeHtml(publishDate)}</div>
            ${excerpt ? `<p class="excerpt">${escapeHtml(excerpt)}</p>` : ''}
        </div>
        ${imageUrl ? `<img class="thumb" src="${imageUrl}" alt="Featured image">` : ''}
        <div class="content">${contentHtml || '<p style="color:#64748b;">No content yet.</p>'}</div>
    </article>
</body>
</html>`;
    }

    function openPreviewWindow(isFull) {
        const html = buildPreviewHtml(isFull);
        if (isFull) {
            const fullTab = window.open('', '_blank');
            if (fullTab) {
                fullTab.document.open();
                fullTab.document.write(html);
                fullTab.document.close();
                fullTab.focus();
                return;
            }
            document.open();
            document.write(html);
            document.close();
            return;
        }

        const popupWindow = window.open('', 'blog_preview_popup', 'width=1100,height=800,scrollbars=yes,resizable=yes');
        if (!popupWindow) {
            document.open();
            document.write(html);
            document.close();
            return;
        }
        popupWindow.document.open();
        popupWindow.document.write(html);
        popupWindow.document.close();
        popupWindow.focus();
    }

    document.addEventListener('DOMContentLoaded', function() {
        syncTimezoneFields();
        const slugInput = document.getElementById('postSlug');
        if (slugInput) {
            slugInput.addEventListener('input', function() {
                slugManuallyEdited = true;
                setDirty(true);
                this.value = cleanSlug(this.value);
                clearTimeout(slugCheckTimer);
                slugCheckTimer = setTimeout(checkSlugAvailability, 280);
            });
        }

        // initialize counters
        document.querySelectorAll('input, textarea').forEach(el => {
            if (typeof el.onkeyup === 'function') el.onkeyup();
        });

        const robotsToggle = document.getElementById('robotsIndexToggle');
        const robotsLabel = document.getElementById('robotsLabel');
        if (robotsToggle && robotsLabel) {
            robotsToggle.addEventListener('change', function() {
                robotsLabel.textContent = this.checked ? 'Index — Google will show this page' : 'NoIndex — Google will NOT show this page';
            });
        }

        attachDirtyListeners();
        updateInsightsPanel();
        updateSnippetPreview();
        checkSlugAvailability();
        loadRevisions();
        autosaveTimer = setInterval(autosaveDraft, 45000);

        const form = document.getElementById('blogForm');
        if (form) {
            form.addEventListener('submit', function() {
                syncTimezoneFields();
                if (window.quill) {
                    document.getElementById('hiddenContent').value = getEditorHtml();
                }
                setDirty(false);
                updateAutosaveStatus('Autosave: paused while submitting...');
            });
        }

        window.addEventListener('beforeunload', function(e) {
            if (!isDirty) return;
            e.preventDefault();
            e.returnValue = '';
        });

        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                const draftBtn = document.querySelector('button[name="submit_action"][value="save_draft"]');
                if (draftBtn) draftBtn.click();
            }
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key.toLowerCase() === 'p') {
                e.preventDefault();
                const publishBtn = document.querySelector('button[name="submit_action"][value="publish_now"]');
                if (publishBtn && confirm('Publish this post now?')) publishBtn.click();
            }
        });
    });
</script>

