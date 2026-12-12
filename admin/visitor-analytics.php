<?php
/**
 * Visitor Analytics Dashboard
 * Modern & Professional UI matching the Admin Panel
 */

define('NO_AUTO_TRACK', true); // Do not track admin visits
require_once 'config.php';
checkLogin(); // 🔒 Security Check
require_permission('visitor_analytics.view');
require_once '../visitor-tracker.php';

$conn = $pdo;
$csrfToken = csrf_token();

// --- Handle Single Block / Unblock Actions ---
if (isset($_POST['action']) && isset($_POST['ip_address']) && verify_csrf_token((string)($_POST['csrf_token'] ?? ''))) {
    $ip = $_POST['ip_address'];
    
    if ($_POST['action'] === 'block') {
        // Block Logic
        try {
            $stmt = $pdo->prepare("INSERT IGNORE INTO blocked_ips (ip_address, reason) VALUES (?, 'Data Spam / Admin Block')");
            $stmt->execute([$ip]);
            $success_msg = "🚫 IP Address " . htmlspecialchars($ip) . " has been BLOCKED.";
        } catch (PDOException $e) { /* Ignore */ }
    } elseif ($_POST['action'] === 'unblock') {
        // Unblock Logic
        try {
            $stmt = $pdo->prepare("DELETE FROM blocked_ips WHERE ip_address = ?");
            $stmt->execute([$ip]);
            $success_msg = "✅ IP Address " . htmlspecialchars($ip) . " has been UNBLOCKED.";
        } catch (PDOException $e) { /* Ignore */ }
    }
}

// --- Handle Bulk Actions (Selected Rows) ---
if (isset($_POST['bulk_action_submit']) && verify_csrf_token((string)($_POST['csrf_token'] ?? ''))) {
    $bulkAction = (string) ($_POST['bulk_action'] ?? '');
    $selectedIpsRaw = (string) ($_POST['selected_ips'] ?? '');
    $selectedIdsRaw = (string) ($_POST['selected_visit_ids'] ?? '');

    $selectedIps = array_values(array_unique(array_filter(array_map('trim', explode(',', $selectedIpsRaw)))));
    $selectedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', preg_replace('/[^0-9,]/', '', $selectedIdsRaw))))));

    if (empty($selectedIps) && empty($selectedIds)) {
        $success_msg = "⚠️ Please select at least one visitor row first.";
    } elseif ($bulkAction === 'block') {
        $count = 0;
        foreach ($selectedIps as $ip) {
            try {
                $stmt = $pdo->prepare("INSERT IGNORE INTO blocked_ips (ip_address, reason) VALUES (?, 'Bulk Admin Block')");
                $stmt->execute([$ip]);
                $count += (int) $stmt->rowCount();
            } catch (Throwable $e) {
                // Continue for remaining IPs
            }
        }
        $success_msg = "🚫 Bulk block completed. {$count} IP(s) newly blocked.";
    } elseif ($bulkAction === 'unblock') {
        $count = 0;
        foreach ($selectedIps as $ip) {
            try {
                $stmt = $pdo->prepare("DELETE FROM blocked_ips WHERE ip_address = ?");
                $stmt->execute([$ip]);
                $count += (int) $stmt->rowCount();
            } catch (Throwable $e) {
                // Continue for remaining IPs
            }
        }
        $success_msg = "✅ Bulk unblock completed. {$count} IP(s) unblocked.";
    } elseif ($bulkAction === 'delete_visits') {
        if (empty($selectedIds)) {
            $success_msg = "⚠️ Selected rows missing visit IDs. Please reload and try again.";
        } else {
            try {
                $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                $stmt = $pdo->prepare("DELETE FROM visitor_tracking WHERE id IN ({$placeholders})");
                $stmt->execute($selectedIds);
                $deleted = (int) $stmt->rowCount();
                $success_msg = "🗑️ Deleted {$deleted} selected visit record(s).";
            } catch (Throwable $e) {
                $success_msg = "⚠️ Unable to delete selected records right now.";
            }
        }
    } else {
        $success_msg = "⚠️ Invalid bulk action selected.";
    }
}

// Pagination
$page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
$perPage = 20; 
$offset = ($page - 1) * $perPage;

// Filters
$filterBot = isset($_GET['filter']) && $_GET['filter'] === 'bots' ? 1 : (isset($_GET['filter']) && $_GET['filter'] === 'humans' ? 0 : null);
$filterCountry = isset($_GET['country']) ? $_GET['country'] : null;
$searchIP = isset($_GET['search_ip']) ? trim($_GET['search_ip']) : null;

// Build query
$where = [];
$params = [];

if ($filterBot !== null) {
    $where[] = "is_bot = ?";
    $params[] = $filterBot;
}

if ($filterCountry) {
    $where[] = "country = ?";
    $params[] = $filterCountry;
}

if ($searchIP) {
    $where[] = "ip_address LIKE ?";
    $params[] = "%$searchIP%";
}

$whereClause = count($where) > 0 ? "WHERE " . implode(" AND ", $where) : "";

// Get total count
$countQuery = "SELECT COUNT(*) as total FROM visitor_tracking $whereClause";
$stmt = $pdo->prepare($countQuery);
$stmt->execute($params);
$totalResult = $stmt->fetch(PDO::FETCH_ASSOC);
$totalRecords = $totalResult['total'] ?? 0;
$totalPages = ceil($totalRecords / $perPage);

// Get visitors with Block Status Check
// We use a LEFT JOIN to check if IP is in blocked_ips table
// Need to modify query structure slightly for join but simple subquery or IS NOT NULL check is easier per row if table is small.
// Let's use simple query and check per row in PHP or a subquery. A subquery is cleaner here.
// But wait, user wants to see if blocked. Efficient: LEFT JOIN blocked_ips on IP.

// Construct Query with Block Info
// SELECT vt.*, (bi.ip_address IS NOT NULL) as is_blocked FROM ...
$query = "
    SELECT vt.*, 
           (SELECT COUNT(*) FROM blocked_ips bi WHERE bi.ip_address = vt.ip_address) as is_blocked 
    FROM visitor_tracking vt 
    $whereClause 
    ORDER BY vt.visit_time DESC 
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($query);

// Bind params
$bindIndex = 1;
foreach ($params as $val) {
    $stmt->bindValue($bindIndex++, $val);
}
$stmt->bindValue($bindIndex++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($bindIndex++, $offset, PDO::PARAM_INT);

$stmt->execute();
$visitors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats = VisitorTracker::getStats();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visitor Analytics - LVP Admin</title>
    
    <!-- Bootstrap CSS (local fallback-free load) -->
    <link href="css/bootstrap.min.css?v=<?= urlencode((string)@filemtime(__DIR__ . '/css/bootstrap.min.css')) ?>" rel="stylesheet">
    
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom Admin Style (Matching index.php) -->
    <link rel="stylesheet" href="css/admin-style.css">

    <style>
        /* Extra styles for analytics specifically */
        .stat-card-custom {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: transform 0.2s;
            height: 100%;
            background: #fff;
            padding: 20px;
            display: flex;
            align-items: center;
        }
        .stat-card-custom:hover {
            transform: translateY(-5px);
        }
        .stat-icon-wrapper {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }
        .stat-icon-blue { background: rgba(13, 110, 253, 0.1); color: #0d6efd; }
        .stat-icon-green { background: rgba(25, 135, 84, 0.1); color: #198754; }
        .stat-icon-red { background: rgba(220, 53, 69, 0.1); color: #dc3545; }
        .stat-icon-purple { background: rgba(111, 66, 193, 0.1); color: #6f42c1; }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .filter-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border: 1px solid #eee;
        }

        .table-custom-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border: 1px solid #eee;
            overflow: hidden;
        }

        .table thead th {
            background: #f8f9fa;
            border-bottom: 2px solid #eef2f6;
            color: #555;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.8rem;
            padding: 15px;
        }

        .table tbody td {
            vertical-align: middle;
            padding: 12px 15px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 0.9rem;
            color: #333;
        }

        .badge-soft {
            padding: 5px 10px;
            border-radius: 50px;
            font-weight: 500;
            font-size: 0.75rem;
        }
        .badge-soft-success { background: rgba(25, 135, 84, 0.1); color: #198754; }
        .badge-soft-danger { background: rgba(220, 53, 69, 0.1); color: #dc3545; }
        .badge-soft-primary { background: rgba(13, 110, 253, 0.1); color: #0d6efd; }
        .badge-soft-info { background: rgba(13, 202, 240, 0.1); color: #0dcaf0; }
        .badge-soft-dark { background: rgba(33, 37, 41, 0.1); color: #212529; }

        .pagination .page-link {
            border: none;
            color: #555;
            margin: 0 2px;
            border-radius: 5px;
        }
        .pagination .page-item.active .page-link {
            background-color: #0d6efd;
            color: white;
            box-shadow: 0 2px 5px rgba(13, 110, 253, 0.3);
        }

        /* Fix layout */
        .app-container {
            display: flex;
            min-height: 100vh;
        }
        .main-content {
            flex: 1;
            background: #f8f9fa;
            padding: 20px;
            overflow-x: hidden;
        }
        .sidebar {
            min-height: 100vh;
        }
        
        .action-btn {
            padding: 5px 10px;
            font-size: 0.8rem;
            border-radius: 5px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-outline-danger:hover {
            color: white !important;
        }
        .bulk-actions-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            border-bottom: 1px solid #eef2f6;
            background: #fbfbfd;
        }
        .bulk-actions-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>

<div class="app-container">
    <!-- Sidebar -->
    <?php include 'includes/sidebar.php'; ?>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Reuse existing header if possible, or simple header -->
        <header class="d-flex justify-content-between align-items-center mb-4 bg-white p-3 rounded shadow-sm">
             <div class="d-flex align-items-center">
                 <h4 class="mb-0 text-dark"><i class="fa-solid fa-chart-line text-primary me-2"></i> Visitor Analytics</h4>
             </div>
             <div>
                <a href="index.php?page=leads-dashboard" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-circle-nodes me-1"></i> Open Leads Delivery
                </a>
             </div>
        </header>

        <?php if (isset($success_msg)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $success_msg; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card-custom">
                    <div class="stat-icon-wrapper stat-icon-blue">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-1">Total Visitors</h6>
                        <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_visitors']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card-custom">
                    <div class="stat-icon-wrapper stat-icon-green">
                        <i class="fa-solid fa-user-check"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-1">Humans</h6>
                        <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_humans']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card-custom">
                    <div class="stat-icon-wrapper stat-icon-red">
                        <i class="fa-solid fa-robot"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-1">Bots</h6>
                        <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_bots']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card-custom">
                    <div class="stat-icon-wrapper stat-icon-purple">
                        <i class="fa-solid fa-fingerprint"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-1">Unique IPs</h6>
                        <h3 class="mb-0 fw-bold"><?php echo number_format($stats['unique_ips']); ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-card">
            <form method="GET" class="row g-3 align-items-center">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="fa-solid fa-search text-muted"></i></span>
                        <input type="text" class="form-control border-start-0" name="search_ip" placeholder="Search by IP Address..." value="<?php echo htmlspecialchars($searchIP ?? ''); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="filter" class="form-select">
                        <option value="">All Traffic Types</option>
                        <option value="humans" <?php echo ($filterBot === 0) ? 'selected' : ''; ?>>👤 Humans Only</option>
                        <option value="bots" <?php echo ($filterBot === 1) ? 'selected' : ''; ?>>🤖 Bots Only</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="country" class="form-select">
                        <option value="">All Countries</option>
                        <?php foreach ($stats['countries'] as $country): ?>
                            <option value="<?php echo htmlspecialchars($country['country']); ?>" 
                                    <?php echo ($filterCountry === $country['country']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($country['country']); ?> (<?php echo $country['count']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">Apply</button>
                    <!-- <?php if ($searchIP || $filterBot !== null || $filterCountry): ?>
                        <div class="text-center mt-2">
                             <a href="visitor-analytics.php" class="text-decoration-none small text-danger">Clear Filters</a>
                        </div>
                    <?php endif; ?> -->
                </div>
            </form>
        </div>

        <!-- Data Table -->
        <div class="table-custom-card">
            <div class="bulk-actions-bar">
                <div class="small text-muted">Selected rows: <strong id="visitorSelectedCount">0</strong></div>
                <div class="bulk-actions-controls">
                    <form id="bulkActionForm" method="POST" class="d-flex align-items-center gap-2 mb-0" onsubmit="return confirm('Are you sure you want to apply this bulk action?');">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="selected_ips" id="bulkSelectedIps">
                        <input type="hidden" name="selected_visit_ids" id="bulkSelectedVisitIds">
                        <select name="bulk_action" class="form-select form-select-sm" style="min-width: 180px;">
                            <option value="block">Block selected IPs</option>
                            <option value="unblock">Unblock selected IPs</option>
                            <option value="delete_visits">Delete selected visits</option>
                        </select>
                        <button type="submit" name="bulk_action_submit" value="1" class="btn btn-sm btn-dark">Apply</button>
                    </form>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width: 40px;">
                                <input type="checkbox" id="selectAllVisitors">
                            </th>
                            <th>IP Address</th>
                            <th>Location</th>
                            <th>Type</th>
                            <th>Browser / OS</th>
                            <th>Device</th>
                            <th>Page Visited</th>
                            <th>Time</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($visitors)): ?>
                            <tr><td colspan="9" class="text-center py-5 text-muted">No records found matching your criteria.</td></tr>
                        <?php else: ?>
                            <?php foreach ($visitors as $row): ?>
                            <tr class="<?php echo $row['is_blocked'] ? 'table-danger' : ''; ?>">
                                <td>
                                    <input type="checkbox"
                                           class="js-visitor-select"
                                           data-ip="<?php echo htmlspecialchars((string)($row['ip_address'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                           data-id="<?php echo (int)($row['id'] ?? 0); ?>">
                                </td>
                                <td>
                                    <span class="fw-bold text-dark"><?php echo htmlspecialchars($row['ip_address']); ?></span>
                                    <?php if ($row['is_blocked']): ?>
                                        <span class="badge bg-danger ms-1">BLOCKED</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['country_code']): ?>
                                        <img src="https://flagcdn.com/16x12/<?php echo strtolower($row['country_code']); ?>.png" 
                                             class="me-1 border" alt="<?php echo $row['country']; ?>">
                                    <?php endif; ?>
                                    <span class="text-nowrap"><?php echo htmlspecialchars($row['city'] . ', ' . $row['country']); ?></span>
                                </td>
                                <td>
                                    <?php if ($row['is_bot']): ?>
                                        <span class="badge badge-soft badge-soft-dark">
                                            <i class="fa-solid fa-robot me-1"></i> <?php echo htmlspecialchars($row['bot_name'] ?? 'Bot'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-soft badge-soft-success">
                                            <i class="fa-solid fa-user me-1"></i> Human
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="small">
                                        <i class="fa-brands fa-chrome text-muted me-1"></i> <?php echo htmlspecialchars($row['browser']); ?>
                                    </div>
                                    <div class="small text-muted">
                                        <i class="fa-solid fa-desktop text-muted me-1"></i> <?php echo htmlspecialchars($row['os']); ?>
                                    </div>
                                </td>
                                <td>
                                    <?php 
                                    $deviceIcon = 'fa-desktop';
                                    $deviceBadge = 'badge-soft-primary';
                                    if ($row['device_type'] === 'Mobile') { $deviceIcon = 'fa-mobile-screen'; $deviceBadge = 'badge-soft-info'; }
                                    if ($row['device_type'] === 'Tablet') { $deviceIcon = 'fa-tablet-screen-button'; $deviceBadge = 'badge-soft-warning'; }
                                    ?>
                                    <span class="badge badge-soft <?php echo $deviceBadge; ?>">
                                        <i class="fa-solid <?php echo $deviceIcon; ?>"></i> <?php echo $row['device_type']; ?>
                                    </span>
                                </td>
                                <td class="text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($row['page_visited']); ?>">
                                    <a href="<?php echo htmlspecialchars($row['page_visited']); ?>" target="_blank" class="text-decoration-none">
                                        <?php echo htmlspecialchars($row['page_visited']); ?>
                                        <i class="fa-solid fa-external-link-alt small ms-1 text-muted"></i>
                                    </a>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo date('h:i A', strtotime($row['visit_time'])); ?></div>
                                    <div class="small text-muted"><?php echo date('d M Y', strtotime($row['visit_time'])); ?></div>
                                </td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Are you sure you want to <?php echo $row['is_blocked'] ? 'unblock' : 'block'; ?> this IP?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                        <input type="hidden" name="ip_address" value="<?php echo htmlspecialchars($row['ip_address']); ?>">
                                        <input type="hidden" name="action" value="<?php echo $row['is_blocked'] ? 'unblock' : 'block'; ?>">
                                        
                                        <?php if ($row['is_blocked']): ?>
                                            <button type="submit" class="btn btn-success btn-sm w-100">
                                                <i class="fa-solid fa-unlock"></i> Unblock
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                                                <i class="fa-solid fa-ban"></i> Block
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="d-flex justify-content-center py-3 bg-white border-top">
                <nav>
                    <ul class="pagination mb-0">
                        <?php 
                        $range = 2;
                        $start = max(1, $page - $range);
                        $end = min($totalPages, $page + $range);
                        
                        if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?p=<?php echo $page-1; ?><?php echo $filterBot !== null ? '&filter=' . ($filterBot ? 'bots' : 'humans') : ''; ?><?php echo $filterCountry ? '&country=' . urlencode($filterCountry) : ''; ?><?php echo $searchIP ? '&search_ip=' . urlencode($searchIP) : ''; ?>">
                                    <i class="fa-solid fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>

                        <?php for ($i = $start; $i <= $end; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?p=<?php echo $i; ?><?php echo $filterBot !== null ? '&filter=' . ($filterBot ? 'bots' : 'humans') : ''; ?><?php echo $filterCountry ? '&country=' . urlencode($filterCountry) : ''; ?><?php echo $searchIP ? '&search_ip=' . urlencode($searchIP) : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?p=<?php echo $page+1; ?><?php echo $filterBot !== null ? '&filter=' . ($filterBot ? 'bots' : 'humans') : ''; ?><?php echo $filterCountry ? '&country=' . urlencode($filterCountry) : ''; ?><?php echo $searchIP ? '&search_ip=' . urlencode($searchIP) : ''; ?>">
                                    <i class="fa-solid fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Bootstrap Bundle JS -->
<script src="js/bootstrap.bundle.min.js?v=<?= urlencode((string)@filemtime(__DIR__ . '/js/bootstrap.bundle.min.js')) ?>"></script>
<script>
(function () {
    const selectAll = document.getElementById('selectAllVisitors');
    const checkboxes = Array.from(document.querySelectorAll('.js-visitor-select'));
    const selectedCountEl = document.getElementById('visitorSelectedCount');
    const selectedIpsInput = document.getElementById('bulkSelectedIps');
    const selectedVisitIdsInput = document.getElementById('bulkSelectedVisitIds');
    const bulkForm = document.getElementById('bulkActionForm');

    const updateSelection = () => {
        const selected = checkboxes.filter(cb => cb.checked);
        const selectedIps = selected.map(cb => cb.getAttribute('data-ip') || '').filter(Boolean);
        const selectedIds = selected.map(cb => cb.getAttribute('data-id') || '0').filter(v => v !== '0');

        if (selectedCountEl) selectedCountEl.textContent = String(selected.length);
        if (selectedIpsInput) selectedIpsInput.value = selectedIps.join(',');
        if (selectedVisitIdsInput) selectedVisitIdsInput.value = selectedIds.join(',');

        if (selectAll) {
            const allChecked = checkboxes.length > 0 && selected.length === checkboxes.length;
            selectAll.checked = allChecked;
            selectAll.indeterminate = selected.length > 0 && !allChecked;
        }
    };

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            checkboxes.forEach(cb => { cb.checked = selectAll.checked; });
            updateSelection();
        });
    }

    checkboxes.forEach(cb => cb.addEventListener('change', updateSelection));
    updateSelection();

    if (bulkForm) {
        bulkForm.addEventListener('submit', (e) => {
            updateSelection();
            const selectedCount = parseInt((selectedCountEl && selectedCountEl.textContent) || '0', 10);
            if (selectedCount <= 0) {
                e.preventDefault();
                alert('Please select at least one visitor row first.');
            }
        });
    }
})();
</script>

</body>
</html>
