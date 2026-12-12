<?php
require_permission('blog.view');

$canCreateBlog = has_permission('blog.create');
$canEditBlog = has_permission('blog.edit');
$canPublishBlog = has_permission('blog.publish');
$canDeleteBlog = has_permission('blog.delete');

$flashMessage = isset($_SESSION['blog_flash_message']) ? (string)$_SESSION['blog_flash_message'] : '';
$flashType = isset($_SESSION['blog_flash_type']) ? (string)$_SESSION['blog_flash_type'] : 'info';
unset($_SESSION['blog_flash_message'], $_SESSION['blog_flash_type']);

// Calculate Stats
$total_posts = $pdo->query("SELECT COUNT(*) FROM blog_posts")->fetchColumn();
$published_posts = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status='Published'")->fetchColumn();
$draft_posts = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status='Draft'")->fetchColumn();
$total_categories = $pdo->query("SELECT COUNT(*) FROM blog_categories")->fetchColumn();

// Get dates with posts for the calendar highlight
$datesStmt = $pdo->query("SELECT DISTINCT DATE(created_at) as post_date FROM blog_posts");
$postDates = $datesStmt->fetchAll(PDO::FETCH_COLUMN);
$postDatesJson = json_encode($postDates);

// Get categories for dropdown
$categoriesStmt = $pdo->query("SELECT id, name FROM blog_categories ORDER BY name ASC");
$allCategories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);

// Filters & Sorting parameters
$search = $_GET['search'] ?? '';
$date_filter = $_GET['date_filter'] ?? '';
$category_filter = $_GET['category_filter'] ?? '';
$status_filter = $_GET['status_filter'] ?? '';
$sort = $_GET['sort'] ?? 'p.created_at';
$order = $_GET['order'] ?? 'desc';
$page = max(1, (int)($_GET['p'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Allowed sorting columns to prevent SQL injection
$allowed_sorts = ['p.title', 'p.created_at', 'view_count'];
if (!in_array($sort, $allowed_sorts)) {
    $sort = 'p.created_at';
}
$order = (strtolower($order) === 'asc') ? 'asc' : 'desc';
$next_order = $order === 'asc' ? 'desc' : 'asc';

// Build Query
$where_clauses = [];
$params = [];

if ($search) {
    $where_clauses[] = "(p.title LIKE :search OR p.slug LIKE :search)";
    $params[':search'] = "%$search%";
}

if ($date_filter) {
    $where_clauses[] = "DATE(p.created_at) = :date_filter";
    $params[':date_filter'] = $date_filter;
}

if ($category_filter) {
    $where_clauses[] = "p.category_id = :category_filter";
    $params[':category_filter'] = $category_filter;
}

if ($status_filter) {
    $where_clauses[] = "p.status = :status_filter";
    $params[':status_filter'] = $status_filter;
}

$where_sql = '';
if (!empty($where_clauses)) {
    $where_sql = " WHERE " . implode(" AND ", $where_clauses);
}

// Get Total Count for Pagination
$countSql = "SELECT COUNT(*) FROM blog_posts p $where_sql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total_filtered_posts = $countStmt->fetchColumn();
$total_pages = ceil($total_filtered_posts / $limit);

// Complex Query with pagination and sorting
$sql = "SELECT p.*, c.name as category_name, 
        (SELECT COUNT(*) FROM blog_views v WHERE v.post_id = p.id) as view_count 
        FROM blog_posts p 
        LEFT JOIN blog_categories c ON p.category_id = c.id 
        $where_sql
        ORDER BY $sort $order
        LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

// Construct base URL for sorting links
$baseUrlParams = $_GET;
unset($baseUrlParams['p']); // Reset page when sorting changes
?>

<!-- Flatpickr for Calendar UI -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<style>
    .flatpickr-day.has-post { font-weight: 700; color: #111827; }
    .flatpickr-day.has-post::after { content: ''; position: absolute; bottom: 5px; left: 50%; transform: translateX(-50%); width: 6px; height: 6px; background-color: #3b82f6; border-radius: 50%; }
    .flatpickr-day.has-post.selected { background-color: #3b82f6; color: white; border-color: #3b82f6; }
    .flatpickr-day.has-post.selected::after { background-color: white; }
    .sort-icon { font-size: 0.75rem; margin-left: 4px; color: #a1a1aa; }
    .sort-active { color: #2563eb; }
    
    /* DASHBOARD STATS */
    .stat-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 24px; height: 100%; display: flex; align-items: center; transition: transform 0.2s, box-shadow 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05); }
    .stat-icon { width: 56px; height: 56px; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 16px; font-size: 1.5rem; }
    .stat-value { font-size: 1.75rem; font-weight: 700; color: #111827; line-height: 1; margin-bottom: 4px; }
    .stat-label { font-size: 0.875rem; color: #6b7280; font-weight: 500; }
</style>

<div class="row g-4 mb-5">
    <!-- Total Posts -->
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #eef2ff; color: #4f46e5;"><i class="fa-solid fa-file-lines"></i></div>
            <div><div class="stat-value"><?= $total_posts ?></div><div class="stat-label">Total Posts</div></div>
        </div>
    </div>
    <!-- Published -->
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #f0fdf4; color: #16a34a;"><i class="fa-solid fa-circle-check"></i></div>
            <div><div class="stat-value"><?= $published_posts ?></div><div class="stat-label">Published</div></div>
        </div>
    </div>
    <!-- Drafts -->
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #fff7ed; color: #ea580c;"><i class="fa-solid fa-pen-to-square"></i></div>
            <div><div class="stat-value"><?= $draft_posts ?></div><div class="stat-label">Drafts</div></div>
        </div>
    </div>
    <!-- Categories -->
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #eff6ff; color: #2563eb;"><i class="fa-solid fa-tags"></i></div>
            <div><div class="stat-value"><?= $total_categories ?></div><div class="stat-label">Categories</div></div>
        </div>
    </div>
</div>

<?php if ($flashMessage !== ''): ?>
    <div class="alert alert-<?= htmlspecialchars($flashType) ?>"><?= htmlspecialchars($flashMessage) ?></div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold m-0 text-dark">Recent Posts</h4>
    <?php if ($canCreateBlog): ?>
        <a href="index.php?page=blog-edit" class="btn btn-primary fw-bold px-4" style="background-color: #2563eb; border-color: #2563eb;">
            <i class="fa-solid fa-plus me-2"></i> Add New
        </a>
    <?php endif; ?>
</div>

<!-- Filters -->
<form method="GET" action="index.php" class="mb-4">
    <input type="hidden" name="page" value="blog">
    <div class="bg-white p-3 border shadow-sm rounded-4">
        <div class="row g-3 align-items-center">
            <div class="col-md-3">
                <div class="position-relative">
                    <i class="fa-solid fa-magnifying-glass position-absolute text-muted" style="left: 15px; top: 12px; pointer-events: none;"></i>
                    <input type="text" name="search" class="form-control px-4 py-2 bg-light border-0 w-100" style="padding-left: 40px !important; border-radius: 8px;" placeholder="Search name/URL..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                </div>
            </div>
            <div class="col-md-2">
                <select name="category_filter" class="form-select py-2 bg-light border-0" style="border-radius: 8px;">
                    <option value="">All Categories</option>
                    <?php foreach ($allCategories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $category_filter == $cat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status_filter" class="form-select py-2 bg-light border-0" style="border-radius: 8px;">
                    <option value="">All Statuses</option>
                    <option value="Published" <?= $status_filter === 'Published' ? 'selected' : '' ?>>Published</option>
                    <option value="Draft" <?= $status_filter === 'Draft' ? 'selected' : '' ?>>Draft</option>
                </select>
            </div>
            <div class="col-md-3">
                <div class="position-relative">
                    <input type="text" name="date_filter" id="dateFilterPicker" class="form-control px-3 py-2 bg-light border-0 w-100" style="border-radius: 8px;" placeholder="Select date..." value="<?= htmlspecialchars($_GET['date_filter'] ?? '') ?>" readonly>
                    <i class="fa-regular fa-calendar position-absolute text-muted" style="right: 15px; top: 12px; pointer-events: none;"></i>
                </div>
            </div>
            <div class="col-md-2">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1 py-2 fw-semibold" style="background-color: #2563eb; border-color: #2563eb; border-radius: 8px;">Filter</button>
                    <a href="index.php?page=blog" class="btn btn-light border py-2 fw-semibold text-dark" style="border-radius: 8px;"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </div>
        </div>
    </div>
</form>

<form method="POST" action="api/bulk-action-posts.php" id="bulkActionForm">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
    
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex gap-2 align-items-center">
            <select name="action" id="bulkActionSelect" class="form-select form-select-sm" style="width: auto; height: 36px;">
                <option value="">Bulk Actions</option>
                <?php if ($canPublishBlog): ?>
                    <option value="publish">Publish Selected</option>
                    <option value="draft">Draft Selected</option>
                <?php endif; ?>
                <?php if ($canDeleteBlog): ?>
                    <option value="delete">Delete Selected</option>
                <?php endif; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-outline-secondary" style="height: 36px;" id="applyBulkBtn" disabled>Apply</button>
        </div>
        <div class="small text-muted">Showing <?= count($posts) ?> of <?= $total_filtered_posts ?> posts</div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0" style="table-layout: fixed; width: 100%; word-wrap: break-word;">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-4 text-center" style="width: 5%;">
                            <input class="form-check-input" type="checkbox" id="selectAll">
                        </th>
                        
                        <?php 
                        // Function to generate sorting links
                        function sortLink($column, $label, $currentSort, $currentOrder, $baseUrlParams) {
                            $isCurrent = $currentSort === $column;
                            $icon = 'fa-sort';
                            if ($isCurrent) {
                                $icon = $currentOrder === 'asc' ? 'fa-sort-up sort-active' : 'fa-sort-down sort-active';
                            }
                            $nextOrder = ($isCurrent && $currentOrder === 'asc') ? 'desc' : 'asc';
                            $params = array_merge($baseUrlParams, ['sort' => $column, 'order' => $nextOrder]);
                            $url = 'index.php?' . http_build_query($params);
                            echo '<a href="'.$url.'" class="text-secondary text-decoration-none small text-uppercase fw-bold d-flex align-items-center">'.$label.' <i class="fa-solid '.$icon.' sort-icon"></i></a>';
                        }
                        ?>

                        <th class="py-3 px-4" style="width: 35%;">
                            <?php sortLink('p.title', 'Title', $sort, $order, $baseUrlParams); ?>
                        </th>
                        <th class="py-3 px-4" style="width: 15%;">
                            <?php sortLink('p.created_at', 'Date', $sort, $order, $baseUrlParams); ?>
                        </th>
                        <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 15%;">Category</th>
                        <th class="py-3 px-4" style="width: 10%;">
                            <?php sortLink('view_count', 'Views', $sort, $order, $baseUrlParams); ?>
                        </th>
                        <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 10%;">Status</th>
                        <th class="py-3 px-4 text-secondary small text-uppercase fw-bold text-end" style="width: 10%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($posts) > 0): ?>
                        <?php foreach ($posts as $post): ?>
                            <?php 
                            $statusBadge = $post['status'] == 'Published' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary';
                            $views = number_format($post['view_count'] ?? 0);
                            $previewUrl = "../blog/" . htmlspecialchars($post['slug']);
                            ?>
                            <tr>
                                <td class="px-4 py-3 text-center">
                                    <input class="form-check-input row-checkbox" type="checkbox" name="post_ids[]" value="<?= $post['id'] ?>">
                                </td>
                                <td class="px-4 py-3">
                                    <div class="d-flex align-items-center">
                                        <?php if($post['featured_image']): ?>
                                            <img src="../<?= htmlspecialchars($post['featured_image']) ?>" class="rounded-3 object-fit-cover me-3" width="48" height="48" alt="Img">
                                        <?php else: ?>
                                            <div class="rounded-3 bg-light me-3 d-flex align-items-center justify-content-center text-secondary" style="width:48px; height:48px;">
                                                <i class="fa-regular fa-image"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="overflow-hidden">
                                            <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($post['title']) ?></div>
                                            <div class="small text-muted text-truncate" style="max-width: 250px;">/<?= htmlspecialchars($post['slug']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-secondary">
                                    <?= date('M d, Y', strtotime($post['created_at'])) ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="badge bg-light text-dark border border-light-subtle rounded-pill px-3 fw-normal">
                                        <?= htmlspecialchars($post['category_name'] ?: 'Uncategorized') ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-secondary fw-semibold">
                                    <?= $views ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="badge rounded-pill fw-bold <?= $statusBadge ?> px-3">
                                        <?= $post['status'] ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="d-flex justify-content-end align-items-center gap-2 flex-nowrap">
                                        <?php if ($canEditBlog): ?>
                                            <a href="index.php?page=blog-edit&id=<?= $post['id'] ?>" class="btn btn-sm btn-light border text-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if ($canDeleteBlog): ?>
                                            <button type="submit" formaction="api/delete-post.php" name="id" value="<?= $post['id'] ?>" class="btn btn-sm btn-light border text-danger" title="Delete Post" onclick="return confirm('Delete this post?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan='7' class='text-center py-5 text-muted'>No posts found. Create your first one!</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<nav aria-label="Page navigation" class="mb-5">
    <ul class="pagination justify-content-center">
        <?php 
        $baseUrlParams['p'] = max(1, $page - 1);
        $prevUrl = 'index.php?' . http_build_query($baseUrlParams);
        $baseUrlParams['p'] = min($total_pages, $page + 1);
        $nextUrl = 'index.php?' . http_build_query($baseUrlParams);
        ?>
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $prevUrl ?>">Previous</a>
        </li>
        
        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
            <?php 
            $baseUrlParams['p'] = $i;
            $url = 'index.php?' . http_build_query($baseUrlParams);
            ?>
            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                <a class="page-link" href="<?= $url ?>"><?= $i ?></a>
            </li>
        <?php endfor; ?>
        
        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $nextUrl ?>">Next</a>
        </li>
    </ul>
</nav>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const postDates = <?= $postDatesJson ?>;
    
    // Flatpickr setup
    flatpickr("#dateFilterPicker", {
        dateFormat: "Y-m-d",
        altInput: true,
        altFormat: "F j, Y",
        allowInput: true,
        onDayCreate: function(dObj, dStr, fp, dayElem) {
            const _date = dayElem.dateObj;
            if(!_date) return;
            const year = _date.getFullYear();
            const month = String(_date.getMonth() + 1).padStart(2, '0');
            const day = String(_date.getDate()).padStart(2, '0');
            const dateStr = `${year}-${month}-${day}`;
            if(postDates.includes(dateStr)) {
                dayElem.classList.add("has-post");
            }
        }
    });

    // Check All Checkbox Logic
    const selectAllCheckbox = document.getElementById('selectAll');
    const rowCheckboxes = document.querySelectorAll('.row-checkbox');
    const applyBulkBtn = document.getElementById('applyBulkBtn');
    const bulkActionSelect = document.getElementById('bulkActionSelect');

    function updateApplyBtn() {
        const checkedCount = document.querySelectorAll('.row-checkbox:checked').length;
        const hasAction = bulkActionSelect.value !== '';
        applyBulkBtn.disabled = checkedCount === 0 || !hasAction;
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            rowCheckboxes.forEach(cb => {
                cb.checked = this.checked;
            });
            updateApplyBtn();
        });
    }

    rowCheckboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            const allChecked = document.querySelectorAll('.row-checkbox:checked').length === rowCheckboxes.length;
            selectAllCheckbox.checked = allChecked && rowCheckboxes.length > 0;
            updateApplyBtn();
        });
    });

    bulkActionSelect.addEventListener('change', updateApplyBtn);

    // Form confirmation
    document.getElementById('bulkActionForm').addEventListener('submit', function(e) {
        if(e.submitter && e.submitter.id === 'applyBulkBtn') {
            const action = document.getElementById('bulkActionSelect').options[document.getElementById('bulkActionSelect').selectedIndex].text;
            if (!confirm('Are you sure you want to ' + action + '?')) {
                e.preventDefault();
            }
        }
    });
});
</script>
