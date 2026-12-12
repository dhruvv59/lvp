<?php
// Pagination variables
$page = max(1, (int)($_GET['p'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// ✅ FIX #3: Whitelist map for column names — prevents SQL injection via ORDER BY
// Raw user input is NEVER placed directly into SQL. Only pre-approved column names are used.
$allowed_sorts_map = [
    'admin_name' => 'admin_name',
    'ip_address'  => 'ip_address',
    'login_time'  => 'login_time',
    'status'      => 'status',
];
$sort_key = $_GET['sort'] ?? 'login_time';
$sort = $allowed_sorts_map[$sort_key] ?? 'login_time'; // safe column name

$order = (strtolower($_GET['order'] ?? 'desc') === 'asc') ? 'ASC' : 'DESC';

try {
    // Get total rows
    $countStmt = $pdo->query("SELECT COUNT(*) FROM admin_login_history");
    $total_logs = (int) $countStmt->fetchColumn();
    $total_pages = (int) ceil($total_logs / $limit);

    // ✅ LIMIT and OFFSET use bindValue — fully parameterized query
    $stmt = $pdo->prepare(
        "SELECT * FROM admin_login_history ORDER BY {$sort} {$order} LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $logs = [];
    $total_pages = 0;
    error_log('login-history.php error: ' . $e->getMessage());
}

// Ensure sorting remembers the current page
$baseUrlParams = $_GET;
unset($baseUrlParams['p']);
?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
    <div class="card-header bg-white border-0 pt-4 pb-3">
        <h4 class="fw-bold m-0"><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i> Security Audit Log</h4>
        <small class="text-muted d-block mt-1">Monitor who logged into the admin panel and when.</small>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0" style="table-layout: fixed; width: 100%; word-wrap: break-word;">
            <thead class="bg-light">
                <tr>
                    <?php 
                    function sortLogLink($column, $label, $currentSort, $currentOrder, $baseUrlParams) {
                        $isCurrent = $currentSort === $column;
                        $icon = 'fa-sort';
                        if ($isCurrent) { $icon = $currentOrder === 'asc' ? 'fa-sort-up sort-active text-primary' : 'fa-sort-down sort-active text-primary'; }
                        $nextOrder = ($isCurrent && $currentOrder === 'asc') ? 'desc' : 'asc';
                        $params = array_merge($baseUrlParams, ['sort' => $column, 'order' => $nextOrder]);
                        $url = 'index.php?' . http_build_query($params);
                        echo '<a href="'.$url.'" class="text-secondary text-decoration-none small text-uppercase fw-bold d-flex align-items-center">'.$label.' <i class="fa-solid '.$icon.' ms-1"></i></a>';
                    }
                    ?>
                    <th class="py-3 px-4" style="width: 20%;"><?php sortLogLink('admin_name', 'Admin Users', $sort, $order, $baseUrlParams); ?></th>
                    <th class="py-3 px-4" style="width: 25%;"><?php sortLogLink('login_time', 'Date & Time', $sort, $order, $baseUrlParams); ?></th>
                    <th class="py-3 px-4" style="width: 15%;"><?php sortLogLink('ip_address', 'IP Address', $sort, $order, $baseUrlParams); ?></th>
                    <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 28%;">Browser/Device</th>
                    <th class="py-3 px-4" style="width: 12%;"><?php sortLogLink('status', 'Status', $sort, $order, $baseUrlParams); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($logs) > 0): ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="px-4 py-3 fw-bold text-dark">
                                <i class="fa-solid fa-user-shield text-muted me-2 small"></i> <?= htmlspecialchars($log['admin_name'] ?? 'Unknown User') ?>
                            </td>
                            <td class="px-4 py-3 text-secondary">
                                <?= date('M d, Y - g:i A', strtotime($log['login_time'])) ?>
                            </td>
                            <td class="px-4 py-3 text-secondary">
                                <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($log['ip_address']) ?></span>
                            </td>
                            <td class="px-4 py-3 text-secondary small text-truncate" style="max-width: 250px;" title="<?= htmlspecialchars($log['user_agent']) ?>">
                                <?= htmlspecialchars(substr($log['user_agent'], 0, 40)) ?><?= strlen($log['user_agent']) > 40 ? '...' : '' ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($log['status'] === 'Success'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><i class="fa-solid fa-check me-1"></i> <?= $log['status'] ?></span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3"><i class="fa-solid fa-xmark me-1"></i> <?= $log['status'] ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan='5' class='text-center py-5 text-muted'>No login history found. Logs start from today.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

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
