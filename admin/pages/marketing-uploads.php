<?php
require_permission('marketing.audit.view');
if (!is_super_admin()) {
    require_permission('settings.manage');
}

$fromDate = trim((string)($_GET['from'] ?? ''));
$toDate = trim((string)($_GET['to'] ?? ''));
$actionFilter = trim((string)($_GET['action'] ?? ''));

$where = ["l.module = 'Blog'", "r.role_slug = 'blog_marketing'"];
$params = [];

if ($actionFilter !== '' && in_array($actionFilter, ['blog_created', 'blog_updated', 'blog_deleted'], true)) {
    $where[] = "l.action = ?";
    $params[] = $actionFilter;
}
if ($fromDate !== '') {
    $where[] = "DATE(l.logged_at) >= ?";
    $params[] = $fromDate;
}
if ($toDate !== '') {
    $where[] = "DATE(l.logged_at) <= ?";
    $params[] = $toDate;
}

$whereSql = implode(' AND ', $where);

$summarySql = "SELECT
        SUM(CASE WHEN l.action = 'blog_created' THEN 1 ELSE 0 END) AS created_count,
        SUM(CASE WHEN l.action = 'blog_updated' THEN 1 ELSE 0 END) AS updated_count,
        SUM(CASE WHEN l.action = 'blog_deleted' THEN 1 ELSE 0 END) AS deleted_count,
        COUNT(*) AS total_actions
    FROM admin_activity_log l
    JOIN admins a ON a.id = l.admin_id
    JOIN admin_roles r ON r.id = a.role_id
    WHERE {$whereSql}";
$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$listSql = "SELECT
        l.id, l.logged_at, l.action, l.description, l.item_id, l.item_label,
        a.name AS admin_name, a.email AS admin_email
    FROM admin_activity_log l
    JOIN admins a ON a.id = l.admin_id
    JOIN admin_roles r ON r.id = a.role_id
    WHERE {$whereSql}
    ORDER BY l.logged_at DESC
    LIMIT 300";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">Marketing Blog Upload Activity</h3>
    </div>
    <div class="card-body" style="padding:16px;">
        <form method="GET" class="row g-2 align-items-end" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:12px;">
            <input type="hidden" name="page" value="marketing-uploads">
            <div class="col-md-3">
                <label class="form-label">From</label>
                <input type="date" class="form-control" name="from" value="<?= htmlspecialchars($fromDate) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">To</label>
                <input type="date" class="form-control" name="to" value="<?= htmlspecialchars($toDate) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Action</label>
                <select class="form-select" name="action">
                    <option value="">All</option>
                    <option value="blog_created" <?= $actionFilter === 'blog_created' ? 'selected' : '' ?>>Created</option>
                    <option value="blog_updated" <?= $actionFilter === 'blog_updated' ? 'selected' : '' ?>>Updated</option>
                    <option value="blog_deleted" <?= $actionFilter === 'blog_deleted' ? 'selected' : '' ?>>Deleted</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Apply</button>
                <a href="index.php?page=marketing-uploads" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card"><div class="card-body"><div class="text-muted small">Total Actions</div><div class="h4 mb-0"><?= (int)($summary['total_actions'] ?? 0) ?></div></div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body"><div class="text-muted small">Created</div><div class="h4 mb-0 text-success"><?= (int)($summary['created_count'] ?? 0) ?></div></div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body"><div class="text-muted small">Updated</div><div class="h4 mb-0 text-primary"><?= (int)($summary['updated_count'] ?? 0) ?></div></div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body"><div class="text-muted small">Deleted</div><div class="h4 mb-0 text-danger"><?= (int)($summary['deleted_count'] ?? 0) ?></div></div></div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Detailed Activity</h3>
        <span class="small text-muted">Showing latest <?= (int)count($rows) ?> records</span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Blog/Post</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) === 0): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No marketing blog activity found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $action = (string)$row['action'];
                        $badgeClass = 'bg-secondary-subtle text-secondary';
                        if ($action === 'blog_created') $badgeClass = 'bg-success-subtle text-success';
                        if ($action === 'blog_updated') $badgeClass = 'bg-primary-subtle text-primary';
                        if ($action === 'blog_deleted') $badgeClass = 'bg-danger-subtle text-danger';
                        ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d M Y, g:i A', strtotime((string)$row['logged_at']))) ?></td>
                            <td>
                                <strong><?= htmlspecialchars((string)$row['admin_name']) ?></strong><br>
                                <span class="small text-muted"><?= htmlspecialchars((string)$row['admin_email']) ?></span>
                            </td>
                            <td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($action) ?></span></td>
                            <td>
                                <?= htmlspecialchars((string)($row['item_label'] ?: 'N/A')) ?>
                                <?php if (!empty($row['item_id'])): ?>
                                    <span class="small text-muted">(#<?= (int)$row['item_id'] ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= htmlspecialchars((string)$row['description']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
