<?php
require_permission('leads.view');

$leadsCsrf = csrf_token();

// Listing filters + pagination
$allowedStatuses = ['New', 'Contacted', 'In Progress', 'Closed'];
$statusFilter = (string)($_GET['status'] ?? '');
$statusFilter = in_array($statusFilter, $allowedStatuses, true) ? $statusFilter : '';
$searchTerm = trim((string)($_GET['q'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$allowedPerPage = [10, 25, 50];
$perPage = (int)($_GET['per_page'] ?? 10);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 10;
}
$sort = (string)($_GET['sort'] ?? 'newest');
$allowedSorts = ['newest', 'oldest', 'status'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'newest';
}
$currentPage = max(1, (int)($_GET['p'] ?? 1));
$followFilter = (string)($_GET['follow'] ?? '');
$followOverdue = ($followFilter === 'overdue');

$where = [];
$params = [];

if ($followOverdue) {
    $where[] = "follow_up_at IS NOT NULL AND follow_up_at < NOW() AND status <> 'Closed'";
}

if ($statusFilter !== '') {
    $where[] = "status = ?";
    $params[] = $statusFilter;
}
if ($searchTerm !== '') {
    $where[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR phone LIKE ? OR interest LIKE ? OR eircode LIKE ? OR street LIKE ?)";
    $like = '%' . $searchTerm . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($dateFrom !== '') {
    $where[] = "DATE(created_at) >= ?";
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = "DATE(created_at) <= ?";
    $params[] = $dateTo;
}

$whereSql = empty($where) ? '' : (' WHERE ' . implode(' AND ', $where));

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM quote_requests" . $whereSql);
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;
$startRow = $totalRows > 0 ? ($offset + 1) : 0;
$endRow = min($offset + $perPage, $totalRows);

$orderBySql = "created_at DESC";
if ($sort === 'oldest') {
    $orderBySql = "created_at ASC";
} elseif ($sort === 'status') {
    $orderBySql = "FIELD(status, 'New', 'Contacted', 'In Progress', 'Closed'), created_at DESC";
}

$listSql = "SELECT * FROM quote_requests" . $whereSql . " ORDER BY {$orderBySql} LIMIT {$perPage} OFFSET {$offset}";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$leads = $listStmt->fetchAll();

$bulkAdmins = $pdo->query("SELECT id, name FROM admins WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$queryKeep = $_GET;
unset($queryKeep['p'], $queryKeep['export']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_assign_leads'])) {
    require_csrf_token_from_post();
    $ids = array_values(array_filter(array_map('intval', $_POST['lead_ids'] ?? []), function ($v) {
        return $v > 0;
    }));
    $assignId = (int)($_POST['bulk_assigned_to'] ?? 0);
    if ($ids && $assignId > 0) {
        $chk = $pdo->prepare("SELECT id FROM admins WHERE id = ? AND is_active = 1");
        $chk->execute([$assignId]);
        if ($chk->fetch()) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $par = array_merge([$assignId], $ids);
            $pdo->prepare("UPDATE quote_requests SET assigned_admin_id = ? WHERE id IN ({$placeholders})")->execute($par);
            ActivityLogger::log('leads_bulk_assign', 'Leads', 'Bulk assigned ' . count($ids) . ' leads to admin #' . $assignId, 0, '');
        }
    }
    header('Location: index.php?page=leads&' . http_build_query($queryKeep));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_priority_leads'])) {
    require_csrf_token_from_post();
    $ids = array_values(array_filter(array_map('intval', $_POST['lead_ids'] ?? []), function ($v) {
        return $v > 0;
    }));
    $pri = (int)($_POST['bulk_priority_level'] ?? -1);
    if ($ids && $pri >= 0 && $pri <= 3) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $par = array_merge([$pri], $ids);
        $pdo->prepare("UPDATE quote_requests SET priority = ? WHERE id IN ({$placeholders})")->execute($par);
        ActivityLogger::log('leads_bulk_priority', 'Leads', 'Bulk set priority ' . $pri . ' on ' . count($ids) . ' leads', 0, '');
    }
    header('Location: index.php?page=leads&' . http_build_query($queryKeep));
    exit;
}

// Handle Status Update
if (isset($_POST['update_status'])) {
    require_csrf_token_from_post();
    $id     = (int)$_POST['lead_id'];
    $status = $_POST['status'];
    $stmt = $pdo->prepare("UPDATE quote_requests SET status = ?, last_status_at = NOW(),
        last_contacted_at = CASE WHEN ? IN ('Contacted','In Progress','Closed') THEN NOW() ELSE last_contacted_at END
        WHERE id = ?");
    $stmt->execute([$status, $status, $id]);

    // Get lead name for log
    $lead = $pdo->prepare("SELECT first_name, last_name FROM quote_requests WHERE id = ?");
    $lead->execute([$id]);
    $row = $lead->fetch();
    $leadName = $row ? trim($row['first_name'] . ' ' . $row['last_name']) : "Lead #$id";
    ActivityLogger::log('lead_status_changed', 'Leads', "Status changed to '$status' for $leadName", $id, $leadName);

    $returnQs = trim((string)($_POST['return_qs'] ?? ''));
    $redirect = 'index.php?page=leads';
    if ($returnQs !== '') {
        $redirect .= '&' . ltrim($returnQs, '&?');
    }
    header('Location: ' . $redirect);
    exit;
}

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportStmt = $pdo->prepare("SELECT * FROM quote_requests" . $whereSql . " ORDER BY {$orderBySql}");
    $exportStmt->execute($params);
    $leads_all = $exportStmt->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leads_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Date', 'First Name', 'Last Name', 'Email', 'Phone', 'Interest', 'Bill Estimate', 'Property Type', 'Street', 'Eircode', 'Status', 'Note']);
    foreach ($leads_all as $row) {
        fputcsv($out, [
            $row['id'],
            $row['created_at'],
            $row['first_name'],
            $row['last_name'],
            $row['email'],
            $row['phone'],
            $row['interest'],
            $row['bill_estimate'],
            $row['property_type'],
            $row['street'] ?? '',
            $row['eircode'] ?? '',
            $row['status'],
            $row['note'] ?? ''
        ]);
    }
    fclose($out);
    $n = count($leads_all);
    if ($n >= 25) {
        ActivityLogger::log('leads_csv_export', 'Leads', 'CSV export: ' . $n . ' rows', 0, '');
    }
    exit;
}
?>

<style>
    .leads-shell-card {
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        background: var(--bg-card);
        box-shadow: var(--shadow-soft);
        overflow: hidden;
    }
    .leads-header {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .leads-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--text-primary);
        margin: 0;
    }
    .leads-toolbar {
        padding: 0.95rem 1.25rem 0.7rem;
        border-bottom: 1px solid var(--border-color);
        background: #fbfcfd;
    }
    .leads-toolbar .form-control,
    .leads-toolbar .form-select {
        height: 38px;
        font-size: 0.9rem;
    }
    .leads-meta {
        font-size: 0.82rem;
        color: var(--text-secondary);
        margin-top: 8px;
    }
    .leads-table-wrap {
        padding: 0.15rem 0;
        max-height: 68vh;
        overflow: auto;
    }
    .leads-table thead th {
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: var(--text-secondary);
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
        position: sticky;
        top: 0;
        background: #f8fafc;
        z-index: 2;
    }
    .leads-table td {
        vertical-align: middle;
        border-bottom: 1px solid #eef2f7;
    }
    .lead-customer-name {
        font-weight: 700;
        color: var(--text-primary);
    }
    .lead-subtext {
        font-size: 0.82rem;
        color: var(--text-secondary);
        line-height: 1.35;
    }
    .lead-status-select {
        min-width: 120px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid var(--border-color);
        font-size: 0.86rem;
        padding: 0 8px;
        background: #fff;
    }
    .lead-view-btn {
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: var(--primary-color,#ec5e2a);
        color: #fff;
        border: none;
        cursor: pointer;
    }
    .lead-view-btn:hover {
        filter: brightness(0.95);
    }
    @media (max-width: 992px) {
        .leads-toolbar {
            padding: 0.8rem 1rem;
        }
    }
    @media (max-width: 768px) {
        .leads-table thead {
            display: none;
        }
        .leads-table,
        .leads-table tbody,
        .leads-table tr,
        .leads-table td {
            display: block;
            width: 100%;
        }
        .leads-table tr {
            border: 1px solid var(--border-color);
            border-radius: 12px;
            margin: 0 10px 12px;
            padding: 10px 10px 2px;
            background: var(--bg-card);
            box-shadow: var(--shadow-soft);
        }
        .leads-table td {
            border: none;
            padding: 8px 6px;
            border-bottom: 1px dashed #e9edf3;
        }
        .leads-table td:last-child {
            border-bottom: none;
            padding-bottom: 10px;
        }
        .leads-table td::before {
            content: attr(data-label);
            display: block;
            font-size: 0.73rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--text-secondary);
            margin-bottom: 3px;
            font-weight: 700;
        }
        .lead-status-select {
            width: 100%;
            min-width: 0;
        }
    }
</style>

<div class="card">
    <div class="leads-shell-card">
    <div class="leads-header">
        <h3 class="leads-title">All Quote Requests</h3>
        <a href="index.php?page=leads&<?= http_build_query(array_merge($queryKeep, ['export' => 'csv'])) ?>" class="btn-sm btn-primary"
           style="background: #10b981; color:white; border:none; padding: 8px 16px; border-radius:8px; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
            <i class="fa-solid fa-download"></i> Export CSV
        </a>
    </div>

    <div class="leads-toolbar">
        <form method="GET" class="row g-2">
            <input type="hidden" name="page" value="leads">
            <div class="col-md-4">
                <input type="text" name="q" value="<?= htmlspecialchars($searchTerm) ?>" class="form-control" placeholder="Search name, email, phone, interest...">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= htmlspecialchars($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="form-control">
            </div>
            <div class="col-md-2">
                <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="form-control">
            </div>
            <div class="col-md-2" style="display:flex; gap:8px;">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="index.php?page=leads" class="btn btn-light border w-100">Reset</a>
            </div>
            <div class="col-md-2">
                <select name="per_page" class="form-select">
                    <?php foreach ($allowedPerPage as $size): ?>
                        <option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= $size ?> / page</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="sort" class="form-select">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                    <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Sort by Status</option>
                </select>
            </div>
        </form>
        <div class="leads-meta">
            Showing <?= $startRow ?>-<?= $endRow ?> of <?= $totalRows ?> records
            <?php if ($followOverdue): ?>
                <span class="badge text-bg-warning ms-2">Overdue follow-ups</span>
                <a href="index.php?page=leads" class="small ms-1">Clear filter</a>
            <?php endif; ?>
        </div>
        <form method="post" class="leads-bulk-bar border-top pt-2 mt-2 d-flex flex-wrap align-items-end gap-2" id="leads-bulk-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($leadsCsrf) ?>">
            <div>
                <label class="form-label small text-muted mb-0">Bulk assign</label>
                <select name="bulk_assigned_to" class="form-select form-select-sm" style="min-width:160px;">
                    <option value="0">— Admin —</option>
                    <?php foreach ($bulkAdmins as $ba): ?>
                        <option value="<?= (int)$ba['id'] ?>"><?= htmlspecialchars((string)$ba['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" name="bulk_assign_leads" value="1" class="btn btn-sm btn-primary">Assign selected</button>
            <div>
                <label class="form-label small text-muted mb-0">Priority</label>
                <select name="bulk_priority_level" class="form-select form-select-sm" style="width:auto;">
                    <option value="0">Normal</option>
                    <option value="1">Low</option>
                    <option value="2">High</option>
                    <option value="3">Urgent</option>
                </select>
            </div>
            <button type="submit" name="bulk_priority_leads" value="1" class="btn btn-sm btn-outline-secondary">Set priority</button>
        </form>
    </div>
    
    <div class="table-responsive leads-table-wrap">
        <table class="table leads-table">
            <thead>
                <tr>
                    <th style="width:36px;"><input type="checkbox" id="leads-select-all" title="Select all on page"></th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Details</th>
                    <th>Property</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if (count($leads) > 0) {
                    foreach ($leads as $lead) {
                        ?>
                        <tr>
                            <td data-label="Select">
                                <input type="checkbox" form="leads-bulk-form" name="lead_ids[]" value="<?= (int)$lead['id'] ?>" class="lead-row-check">
                            </td>
                            <td data-label="Date"><?= date('d/m/y', strtotime($lead['created_at'])) ?></td>
                            <td data-label="Customer">
                                <div class="lead-customer-name"><?= htmlspecialchars($lead['first_name'] . ' ' . $lead['last_name']) ?></div>
                                <div class="lead-subtext"><?= htmlspecialchars($lead['email']) ?></div>
                                <div class="lead-subtext"><?= htmlspecialchars($lead['phone']) ?></div>
                            </td>
                            <td data-label="Details">
                                <span style="font-weight:500;"><?= htmlspecialchars($lead['interest']) ?></span><br>
                                <span class="lead-subtext">Est. Bill: <?= htmlspecialchars($lead['bill_estimate']) ?></span>
                            </td>
                            <td data-label="Property">
                                <?= htmlspecialchars($lead['property_type']) ?><br>
                                <span class="lead-subtext" style="display:block; margin-top:2px;">Street: <?= htmlspecialchars($lead['street'] ?? 'Not provided') ?></span>
                                <span class="lead-subtext" style="display:block;">Eircode: <?= htmlspecialchars($lead['eircode'] ?? 'Not provided') ?></span>
                            </td>
                            <td data-label="Status">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($leadsCsrf) ?>">
                                    <input type="hidden" name="lead_id" value="<?= $lead['id'] ?>">
                                    <input type="hidden" name="update_status" value="1">
                                    <input type="hidden" name="return_qs" value="<?= htmlspecialchars(http_build_query($queryKeep + ['p' => $currentPage])) ?>">
                                    <select name="status" onchange="this.form.submit()" class="lead-status-select">
                                        <option <?= $lead['status'] == 'New' ? 'selected' : '' ?>>New</option>
                                        <option <?= $lead['status'] == 'Contacted' ? 'selected' : '' ?>>Contacted</option>
                                        <option <?= $lead['status'] == 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                                        <option <?= $lead['status'] == 'Closed' ? 'selected' : '' ?>>Closed</option>
                                    </select>
                                </form>
                            </td>
                            <td data-label="Actions">
                                <!-- View Full Details Button -->
                                <button class="lead-view-btn"
                                    onclick="openLeadModal(<?= htmlspecialchars(json_encode($lead), ENT_QUOTES) ?>)"
                                    title="View Full Details">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                        <?php
                    }
                } else {
                    echo "<tr><td colspan='7' class='text-center'>No requests found.</td></tr>";
                }
                ?>
            </tbody>
        </table>
    </div>

    <div style="padding: 12px 18px 18px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
        <div class="leads-meta" style="margin:0;">
            Page <?= $currentPage ?> of <?= $totalPages ?>
        </div>
        <ul class="pagination mb-0">
            <?php
            $prevPage = max(1, $currentPage - 1);
            $nextPage = min($totalPages, $currentPage + 1);
            $prevUrl = 'index.php?page=leads&' . http_build_query($queryKeep + ['p' => $prevPage]);
            $nextUrl = 'index.php?page=leads&' . http_build_query($queryKeep + ['p' => $nextPage]);
            ?>
            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= $prevUrl ?>">Prev</a>
            </li>

            <?php for ($i = max(1, $currentPage - 2); $i <= min($totalPages, $currentPage + 2); $i++): ?>
                <li class="page-item <?= $i === $currentPage ? 'active' : '' ?>">
                    <a class="page-link" href="index.php?page=leads&<?= http_build_query($queryKeep + ['p' => $i]) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>

            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= $nextUrl ?>">Next</a>
            </li>
        </ul>
    </div>
</div>
</div>

<!-- Lead Detail Modal -->
<div id="leadDetailModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:9999; align-items:center; justify-content:center;">
    <div style="background:#fff; border-radius:16px; padding:0; width:580px; max-width:95vw; max-height:90vh; overflow-y:auto; box-shadow:0 25px 60px rgba(0,0,0,0.25); position:relative;">
        
        <!-- Modal Header -->
        <div style="background:linear-gradient(135deg,#ec5e2a,#d44d1e); padding:20px 24px; border-radius:16px 16px 0 0; display:flex; justify-content:space-between; align-items:center;">
            <div>
                <h4 style="color:white; margin:0; font-size:1.2rem; font-weight:700;">
                    <i class="fa-solid fa-file-invoice" style="margin-right:8px;"></i>Lead Details
                </h4>
                <p style="color:rgba(255,255,255,0.8); margin:4px 0 0; font-size:0.85rem;" id="modal-lead-date"></p>
            </div>
            <button onclick="closeLeadModal()" style="background:rgba(255,255,255,0.2); border:none; color:white; width:36px; height:36px; border-radius:50%; cursor:pointer; font-size:1.1rem; display:flex; align-items:center; justify-content:center;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Modal Body -->
        <div style="padding:24px;">

            <!-- Status Badge -->
            <div style="text-align:right; margin-bottom:16px;">
                <span id="modal-status-badge" style="padding:5px 14px; border-radius:20px; font-size:0.85rem; font-weight:700;"></span>
            </div>

            <!-- Customer Info -->
            <div style="background:#f8f9fa; border-radius:10px; padding:16px; margin-bottom:16px;">
                <h5 style="font-size:0.75rem; text-transform:uppercase; color:#888; letter-spacing:1px; margin-bottom:12px;">Customer Information</h5>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Full Name</div>
                        <div style="font-weight:600;" id="modal-name"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Email</div>
                        <div id="modal-email" style="word-break:break-all;"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Phone</div>
                        <div id="modal-phone" style="font-weight:600;"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Eircode</div>
                        <div id="modal-eircode"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Street</div>
                        <div id="modal-street"></div>
                    </div>
                </div>
            </div>

            <!-- Quote Details -->
            <div style="background:#f8f9fa; border-radius:10px; padding:16px; margin-bottom:16px;">
                <h5 style="font-size:0.75rem; text-transform:uppercase; color:#888; letter-spacing:1px; margin-bottom:12px;">Quote Details</h5>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Interest In</div>
                        <div style="font-weight:600;" id="modal-interest"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Est. Electricity Bill</div>
                        <div id="modal-bill"></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#999;">Property Type</div>
                        <div id="modal-property"></div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <a id="modal-email-link" href="#"
                   style="flex:1; padding:10px; background:#3b82f6; color:white; text-align:center; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.9rem;">
                    <i class="fa-solid fa-envelope" style="margin-right:6px;"></i>Send Email
                </a>
                <a id="modal-phone-link" href="#"
                   style="flex:1; padding:10px; background:#10b981; color:white; text-align:center; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.9rem;">
                    <i class="fa-solid fa-phone" style="margin-right:6px;"></i>Call Now
                </a>
                <a id="modal-wa-link" href="#" target="_blank"
                   style="flex:1; padding:10px; background:#25d366; color:white; text-align:center; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.9rem;">
                    <i class="fa-brands fa-whatsapp" style="margin-right:6px;"></i>WhatsApp
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function openLeadModal(lead) {
    // Populate fields
    document.getElementById('modal-name').textContent        = (lead.first_name || '') + ' ' + (lead.last_name || '');
    document.getElementById('modal-email').textContent       = lead.email || '—';
    document.getElementById('modal-phone').textContent       = lead.phone || '—';
    document.getElementById('modal-eircode').textContent     = lead.eircode || 'Not provided';
    document.getElementById('modal-street').textContent      = lead.street || 'Not provided';
    document.getElementById('modal-interest').textContent    = lead.interest || '—';
    document.getElementById('modal-bill').textContent        = lead.bill_estimate || '—';
    document.getElementById('modal-property').textContent    = lead.property_type || '—';
    document.getElementById('modal-lead-date').textContent   = 'Received: ' + (lead.created_at || '');

    // Status badge
    const badge  = document.getElementById('modal-status-badge');
    const colors = { 'New':'#3b82f6','Contacted':'#f59e0b','In Progress':'#8b5cf6','Closed':'#10b981' };
    badge.textContent        = lead.status || 'New';
    badge.style.background   = (colors[lead.status] || '#6b7280') + '20';
    badge.style.color        = colors[lead.status] || '#6b7280';
    badge.style.border       = '1px solid ' + (colors[lead.status] || '#6b7280') + '40';

    // Quick action links
    document.getElementById('modal-email-link').href  = 'mailto:' + (lead.email || '');
    document.getElementById('modal-phone-link').href  = 'tel:' + (lead.phone || '');
    document.getElementById('modal-wa-link').href     = 'https://wa.me/' + (lead.phone || '').replace(/\D/g,'');

    // Show modal
    const modal = document.getElementById('leadDetailModal');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeLeadModal() {
    document.getElementById('leadDetailModal').style.display = 'none';
    document.body.style.overflow = '';
}

// Close on backdrop click
document.getElementById('leadDetailModal').addEventListener('click', function(e) {
    if (e.target === this) closeLeadModal();
});

(function () {
    const all = document.getElementById('leads-select-all');
    if (!all) return;
    all.addEventListener('change', function () {
        document.querySelectorAll('.lead-row-check').forEach(function (cb) {
            cb.checked = all.checked;
        });
    });
})();
</script>
