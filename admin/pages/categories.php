<?php
require_permission('categories.view');
$canManageCategories = has_permission('categories.manage');

// Handle Form Submission
$editMode = false;
$catData = [
    'name' => '', 'slug' => '', 'description' => '',
    'meta_title' => '', 'meta_description' => '', 'primary_keyword' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();
    if (!$canManageCategories) {
        require_permission('categories.manage');
    }

    // Delete Action
    if (isset($_POST['delete_id'])) {
        // Clean up posts first
        $clean = $pdo->prepare("UPDATE blog_posts SET category_id = NULL WHERE category_id = ?");
        $clean->execute([$_POST['delete_id']]);
        
        $stmt = $pdo->prepare("DELETE FROM blog_categories WHERE id = ?");
        $stmt->execute([$_POST['delete_id']]);
        $msg = "Category deleted successfully.";
    }
    // Save/Update Action
    else {
        $name = trim($_POST['name']);
        $slug = trim($_POST['slug']) ?: strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
        $desc = $_POST['description'];
        $m_title = $_POST['meta_title'];
        $m_desc = $_POST['meta_description'];
        $keyword = $_POST['primary_keyword'];
        $id = $_POST['id'] ?? null;

        try {
            if ($id) {
                // Update
                $sql = "UPDATE blog_categories SET name=?, slug=?, description=?, meta_title=?, meta_description=?, primary_keyword=? WHERE id=?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$name, $slug, $desc, $m_title, $m_desc, $keyword, $id]);
                $msg = "Category updated successfully.";
            } else {
                // Insert
                $sql = "INSERT INTO blog_categories (name, slug, description, meta_title, meta_description, primary_keyword) VALUES (?, ?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$name, $slug, $desc, $m_title, $m_desc, $keyword]);
                $msg = "Category created successfully.";
            }
        } catch (PDOException $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}

// Fetch All Categories
$categories = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();

// Handle Edit Fetch
if (isset($_GET['edit'])) {
    $editMode = true;
    $stmt = $pdo->prepare("SELECT * FROM blog_categories WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $catData = $stmt->fetch();
}
?>

<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <h2 class="page-title">Category Management</h2>
</div>

<?php if (isset($msg)): ?>
    <div class="alert alert-success"><?= $msg ?></div>
<?php endif; ?>
<?php if (isset($error)): ?>
    <div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="row">
    <!-- Form Section (Left/Top) -->
    <div class="col-lg-4 mb-4">
        <div class="card p-3">
            <h4 class="card-title mb-3"><?= $editMode ? 'Edit Category' : 'Add New Category' ?></h4>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <?php if ($editMode): ?>
                    <input type="hidden" name="id" value="<?= $catData['id'] ?>">
                <?php endif; ?>

                <div class="form-group mb-3">
                    <label class="form-label required">Category Name</label>
                    <input type="text" name="name" id="catName" class="form-control" required value="<?= htmlspecialchars($catData['name']) ?>" onkeyup="generateCatSlug()">
                </div>

                <div class="form-group mb-3">
                    <label class="form-label">slug (url)</label>
                    <input type="text" name="slug" id="catSlug" class="form-control" value="<?= htmlspecialchars($catData['slug']) ?>">
                    <small class="text-muted" style="font-size:0.75rem">Auto-generated, lowercase & hyphens only.</small>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($catData['description']) ?></textarea>
                </div>

                <hr>
                <h6 class="text-muted uppercase" style="font-size:0.75rem; font-weight:700;">SEO Configuration</h6>

                <div class="form-group mb-2">
                    <label class="form-label">Primary Keyword</label>
                    <input type="text" name="primary_keyword" class="form-control" placeholder="Main focus keyword" value="<?= htmlspecialchars($catData['primary_keyword']) ?>">
                </div>

                <div class="form-group mb-2">
                    <label class="form-label">Meta Title</label>
                    <input type="text" name="meta_title" class="form-control" value="<?= htmlspecialchars($catData['meta_title']) ?>">
                </div>

                <div class="form-group mb-3">
                    <label class="form-label">Meta Description</label>
                    <textarea name="meta_description" class="form-control" rows="2"><?= htmlspecialchars($catData['meta_description']) ?></textarea>
                </div>

                <div class="d-grid gap-2">
                    <?php if ($canManageCategories): ?>
                        <button type="submit" class="btn btn-primary"><?= $editMode ? 'Update Category' : 'Create Category' ?></button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary" disabled>Read-only</button>
                    <?php endif; ?>
                    <?php if ($editMode): ?>
                        <a href="index.php?page=categories" class="btn btn-secondary text-center" style="text-decoration:none;">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- List Section (Right/Bottom) -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">All Categories</h3>
            </div>
            <div class="table-responsive">
                <table class="table modern-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>SEO Keyword</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($cat['name']) ?></strong></td>
                            <td><span class="badge badge-default" style="font-weight:normal;"><?= htmlspecialchars($cat['slug']) ?></span></td>
                            <td>
                                <?php if($cat['primary_keyword']): ?>
                                    <span class="badge badge-contacted"><i class="fa-solid fa-tag"></i> <?= htmlspecialchars($cat['primary_keyword']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManageCategories): ?>
                                    <a href="index.php?page=categories&edit=<?= $cat['id'] ?>" class="btn-icon text-primary"><i class="fa-solid fa-pen-to-square"></i></a>
                                    <form method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure? This cannot be undone.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="delete_id" value="<?= $cat['id'] ?>">
                                        <button type="submit" class="btn-icon text-danger" style="border:none; background:none;"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">Read-only</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($categories)): ?>
                            <tr><td colspan="4" class="text-center p-4 text-muted">No categories found. Create one!</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function generateCatSlug() {
    let name = document.getElementById('catName').value;
    let slug = name.toLowerCase().trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    document.getElementById('catSlug').value = slug;
}
</script>

