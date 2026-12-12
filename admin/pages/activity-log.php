<?php
// Pagination
$pg    = max(1, (int)($_GET['p'] ?? 1));
$limit = 25;
$offset = ($pg - 1) * $limit;

// Filters
$filterModule = $_GET['module'] ?? '';
$filterAction = $_GET['action'] ?? '';

$where  = '1=1';
$params = [];
if ($filterModule !== '') {
    $where .= ' AND module = ?';
    $params[] = $filterModule;
}
if ($filterAction !== '') {
    $where .= ' AND action LIKE ?';
    $params[] = '%' . $filterAction . '%';
}

try {
    $totalRows  = $pdo->prepare("SELECT COUNT(*) FROM admin_activity_log WHERE $where");
    $totalRows->execute($params);
    $total      = (int)$totalRows->fetchColumn();
    $totalPages = (int)ceil($total / $limit);

    $stmt = $pdo->prepare("SELECT * FROM admin_activity_log WHERE $where ORDER BY logged_at DESC LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get distinct modules for filter
    $modules = $pdo->query("SELECT DISTINCT module FROM admin_activity_log ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $logs = [];
    $totalPages = 0;
    $modules = [];
    $total = 0;
}

// Action icons map
$actionIcons = [
    'login'                 => ['icon' => 'fa-right-to-bracket',         'color' => '#10b981'],
    'logout'                => ['icon' => 'fa-arrow-right-from-bracket', 'color' => '#f59e0b'],
    'lead_status_changed'   => ['icon' => 'fa-arrows-rotate',            'color' => '#3b82f6'],
    'admin_added'           => ['icon' => 'fa-user-plus',                'color' => '#10b981'],
    'admin_removed'         => ['icon' => 'fa-user-minus',               'color' => '#ef4444'],
    'blog_created'          => ['icon' => 'fa-file-circle-plus',         'color' => '#10b981'],
    'blog_updated'          => ['icon' => 'fa-file-pen',                 'color' => '#3b82f6'],
    'blog_deleted'          => ['icon' => 'fa-trash',                    'color' => '#ef4444'],
    'bulk_blog_deleted'     => ['icon' => 'fa-trash-can',                'color' => '#ef4444'],
    'bulk_blog_published'   => ['icon' => 'fa-globe',                    'color' => '#10b981'],
    'bulk_blog_drafted'     => ['icon' => 'fa-file-pen',                 'color' => '#6b7280'],
];
?>

<div style="margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h3 style="font-size: 1.4rem; font-weight: 700; margin: 0;">Activity Log</h3>
        <p style="color: var(--text-secondary); margin: 4px 0 0; font-size: 0.9rem;">
            Complete record of all admin actions — <?= number_format($total) ?> events logged
        </p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <form method="GET" action="index.php" style="display: flex; gap: 8px; align-items: center;">
            <input type="hidden" name="page" value="activity-log">
            <select name="module" onchange="this.form.submit()" style="padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 0.85rem; background: var(--bg-card); color: var(--text-main);">
                <option value="">All Modules</option>
                <?php foreach ($modules as $mod): ?>
                    <option value="<?= htmlspecialchars($mod) ?>" <?= $filterModule === $mod ? 'selected' : '' ?>>
                        <?= htmlspecialchars($mod) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($filterModule): ?>
                <a href="index.php?page=activity-log" style="font-size: 0.85rem; color: var(--text-secondary);">
                    <i class="fa-solid fa-xmark"></i> Clear
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card" style="overflow: hidden;">
    <?php if (count($logs) > 0): ?>
    <div style="overflow-x: auto;">
        <table class="table" style="table-layout: fixed; width: 100%; word-break: break-word;">
            <thead>
                <tr>
                    <th style="width: 5%;">#</th>
                    <th style="width: 22%;">Admin</th>
                    <th style="width: 18%;">Action</th>
                    <th style="width: 12%;">Module</th>
                    <th style="width: 28%;">Description</th>
                    <th style="width: 15%;">Time</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $i => $log):
                    $meta   = $actionIcons[$log['action']] ?? ['icon' => 'fa-circle-dot', 'color' => '#6b7280'];
                    $rowNum = $offset + $i + 1;
                ?>
                <tr>
                    <td style="color: var(--text-secondary); font-size: 0.8rem;"><?= $rowNum ?></td>
                    <td>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <div style="width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), #d44d1e); display: flex; align-items: center; justify-content: center; color: white; font-size: 0.8rem; font-weight: 700; flex-shrink: 0;">
                                <?= strtoupper(substr($log['admin_name'], 0, 1)) ?>
                            </div>
                            <div>
                                <div style="font-weight: 600; font-size: 0.9rem;"><?= htmlspecialchars($log['admin_name']) ?></div>
                                <div style="font-size: 0.75rem; color: var(--text-secondary);"><?= htmlspecialchars($log['ip_address'] ?? '') ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 20px; background: <?= $meta['color'] ?>18; color: <?= $meta['color'] ?>; font-size: 0.8rem; font-weight: 600;">
                            <i class="fa-solid <?= $meta['icon'] ?>"></i>
                            <?= htmlspecialchars(str_replace('_', ' ', $log['action'])) ?>
                        </span>
                    </td>
                    <td>
                        <span style="font-size: 0.8rem; background: #f1f5f9; padding: 3px 8px; border-radius: 6px; color: #475569;">
                            <?= htmlspecialchars($log['module']) ?>
                        </span>
                    </td>
                    <td style="font-size: 0.85rem; color: var(--text-secondary);">
                        <?php if ($log['item_label']): ?>
                            <strong style="color: var(--text-main);"><?= htmlspecialchars($log['item_label']) ?></strong><br>
                        <?php endif; ?>
                        <?= htmlspecialchars($log['description'] ?? '') ?>
                    </td>
                    <td style="font-size: 0.82rem; color: var(--text-secondary);">
                        <i class="fa-regular fa-clock" style="margin-right: 4px;"></i>
                        <?= date('d M Y', strtotime($log['logged_at'])) ?><br>
                        <span style="font-size: 0.75rem;"><?= date('g:i A', strtotime($log['logged_at'])) ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div style="text-align: center; padding: 60px 20px;">
        <i class="fa-solid fa-clipboard-list" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 15px; display: block;"></i>
        <h4 style="color: var(--text-secondary);">No activity logged yet</h4>
        <p style="color: var(--text-secondary); font-size: 0.9rem;">Admin actions will appear here as you use the panel.</p>
    </div>
    <?php endif; ?>
</div>

<?php if ($totalPages > 1): ?>
<div style="display: flex; justify-content: center; gap: 8px; margin-top: 1.5rem;">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="index.php?page=activity-log&p=<?= $i ?><?= $filterModule ? '&module='.urlencode($filterModule) : '' ?>"
           style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.85rem; font-weight: 600; text-decoration: none;
                  <?= $i === $pg ? 'background: var(--primary-color); color: white; border-color: var(--primary-color);' : 'background: var(--bg-card); color: var(--text-main);' ?>">
            <?= $i ?>
        </a>
    <?php endfor; ?>
</div>
<?php endif; ?>
