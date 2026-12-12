<?php
require_once __DIR__ . '/../classes/EmailSender.php';
require_once __DIR__ . '/../classes/EnterpryzeService.php';

function ensureLeadDeliveryLogsTableAdmin(PDO $pdo): void {
    $sql = "CREATE TABLE IF NOT EXISTS lead_delivery_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        event_type VARCHAR(40) NOT NULL DEFAULT 'attempt',
        form_type VARCHAR(50) NOT NULL DEFAULT '',
        name VARCHAR(255) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        phone VARCHAR(100) NOT NULL DEFAULT '',
        db_status VARCHAR(20) NOT NULL DEFAULT 'not_applicable',
        email_status VARCHAR(20) NOT NULL DEFAULT 'skipped',
        api_status VARCHAR(20) NOT NULL DEFAULT 'skipped',
        overall_status VARCHAR(20) NOT NULL DEFAULT 'yellow',
        source_table VARCHAR(64) DEFAULT NULL,
        source_id BIGINT DEFAULT NULL,
        dedupe_key CHAR(64) DEFAULT NULL,
        error_message TEXT DEFAULT NULL,
        error_json LONGTEXT DEFAULT NULL,
        payload_json LONGTEXT DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        is_resolved TINYINT(1) NOT NULL DEFAULT 0,
        resolved_at DATETIME DEFAULT NULL,
        assigned_admin_id INT DEFAULT NULL,
        retry_count INT NOT NULL DEFAULT 0,
        last_retry_at DATETIME DEFAULT NULL,
        last_alert_at DATETIME DEFAULT NULL,
        ip_address VARCHAR(64) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_overall_status (overall_status),
        INDEX idx_form_type (form_type),
        INDEX idx_event_type (event_type),
        INDEX idx_dedupe_key (dedupe_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec($sql);

    $columnMigrations = [
        'notes' => "ALTER TABLE lead_delivery_logs ADD COLUMN notes TEXT DEFAULT NULL",
        'is_resolved' => "ALTER TABLE lead_delivery_logs ADD COLUMN is_resolved TINYINT(1) NOT NULL DEFAULT 0",
        'resolved_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN resolved_at DATETIME DEFAULT NULL",
        'assigned_admin_id' => "ALTER TABLE lead_delivery_logs ADD COLUMN assigned_admin_id INT DEFAULT NULL",
        'retry_count' => "ALTER TABLE lead_delivery_logs ADD COLUMN retry_count INT NOT NULL DEFAULT 0",
        'last_retry_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN last_retry_at DATETIME DEFAULT NULL",
        'last_alert_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN last_alert_at DATETIME DEFAULT NULL"
    ];
    foreach ($columnMigrations as $column => $alterSql) {
        $checkStmt = $pdo->query("SHOW COLUMNS FROM lead_delivery_logs LIKE " . $pdo->quote($column));
        if (!$checkStmt || !$checkStmt->fetch()) {
            $pdo->exec($alterSql);
        }
    }
}

function mapOverallStatus(string $dbStatus, string $emailStatus, string $apiStatus): string {
    if ($dbStatus === 'success' && $emailStatus === 'success' && $apiStatus === 'success') {
        return 'green';
    }
    if ($dbStatus === 'failed' && $emailStatus === 'failed' && in_array($apiStatus, ['failed', 'skipped'], true)) {
        return 'red';
    }
    return 'yellow';
}

function buildEmailData(string $formType, array $payload): array {
    if ($formType === 'quote_request') {
        $addr = buildApiData('quote_request', $payload);
        return [
            'name' => trim((string) (($payload['first_name'] ?? '') . ' ' . ($payload['last_name'] ?? ''))),
            'email' => (string) ($payload['email'] ?? ''),
            'phone' => (string) ($payload['phone'] ?? ''),
            'address' => (string) ($addr['street'] ?? ''),
            'eircode' => (string) ($addr['eircode'] ?? ''),
            'property_type' => (string) ($payload['property_type'] ?? ''),
            'interest' => (string) ($payload['interest'] ?? ''),
            'bills' => (string) ($payload['bill_amount'] ?? ''),
            'message' => (string) ($payload['message'] ?? '')
        ];
    }
    if ($formType === 'contact_inquiry') {
        return [
            'name' => (string) ($payload['name'] ?? ''),
            'email' => (string) ($payload['email'] ?? ''),
            'phone' => (string) ($payload['phone'] ?? ''),
            'subject' => (string) ($payload['subject'] ?? ''),
            'message' => (string) ($payload['message'] ?? '')
        ];
    }
    return [
        'name' => (string) ($payload['name'] ?? ''),
        'email' => (string) ($payload['email'] ?? ''),
        'phone' => (string) ($payload['phone'] ?? ''),
        'address' => (string) ($payload['address'] ?? ''),
        'referral' => isset($payload['referral']) ? 'Yes' : 'No'
    ];
}

function buildApiData(string $formType, array $payload): array {
    $street = trim((string) ($payload['street'] ?? $payload['address'] ?? ''));
    $eircode = trim((string) ($payload['eircode'] ?? $payload['zip_code'] ?? $payload['zip'] ?? ''));
    $eircodePattern = '/\b([A-Za-z]\d{2}\s?[A-Za-z0-9]{4})\b/u';
    if ($eircode !== '' && preg_match($eircodePattern, $eircode, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
    } else {
        $eircode = '';
    }
    if ($eircode === '' && $street !== '' && preg_match($eircodePattern, $street, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
        $street = trim((string) preg_replace($eircodePattern, '', $street, 1));
        $street = trim($street, " ,.-\t\n\r\0\x0B");
    }

    if ($formType === 'quote_request') {
        return [
            'first_name' => trim((string) ($payload['first_name'] ?? '')),
            'last_name' => trim((string) ($payload['last_name'] ?? '')),
            'email' => (string) ($payload['email'] ?? ''),
            'phone' => (string) ($payload['phone'] ?? ''),
            'street' => $street,
            'eircode' => $eircode,
            'property_type' => (string) ($payload['property_type'] ?? ''),
            'interest' => (string) ($payload['interest'] ?? ''),
            'bill_estimate' => (string) ($payload['bill_amount'] ?? ''),
            'message' => (string) ($payload['message'] ?? '')
        ];
    }

    if ($formType === 'contact_inquiry') {
        $nameParts = preg_split('/\s+/', trim((string) ($payload['name'] ?? '')), 2);
        $subject = (string) ($payload['subject'] ?? 'Contact Enquiry');
        return [
            'first_name' => $nameParts[0] ?? '',
            'last_name' => $nameParts[1] ?? '',
            'email' => (string) ($payload['email'] ?? ''),
            'phone' => (string) ($payload['phone'] ?? ''),
            'eircode' => '',
            'property_type' => 'Contact Form',
            'interest' => 'Contact Form - ' . $subject,
            'bill_estimate' => '50-100',
            'message' => "Subject: {$subject}\n\n" . ((string) ($payload['message'] ?? ''))
        ];
    }

    $nameParts = preg_split('/\s+/', trim((string) ($payload['name'] ?? '')), 2);
    return [
        'first_name' => $nameParts[0] ?? '',
        'last_name' => $nameParts[1] ?? '',
        'email' => (string) ($payload['email'] ?? ''),
        'phone' => (string) ($payload['phone'] ?? ''),
        'street' => $street,
        'eircode' => $eircode,
        'property_type' => 'Product Form',
        'interest' => 'Product Enquiry',
        'bill_estimate' => '50-100',
        'message' => 'From product/popup form'
    ];
}

function buildLeadFiltersFromInput(array $source): array {
    return [
        'event_type' => trim((string) ($source['event_type'] ?? 'attempt')),
        'status' => trim((string) ($source['status'] ?? '')),
        'form_type' => trim((string) ($source['form_type'] ?? '')),
        'date_from' => trim((string) ($source['date_from'] ?? '')),
        'date_to' => trim((string) ($source['date_to'] ?? '')),
        'search' => trim((string) ($source['search'] ?? '')),
    ];
}

function buildLeadWhereFromFilters(array $filters, array &$paramsOut): string {
    $where = [];
    $paramsOut = [];

    if ($filters['event_type'] !== '') {
        $where[] = "event_type = ?";
        $paramsOut[] = $filters['event_type'];
    }
    if ($filters['status'] !== '') {
        $where[] = "overall_status = ?";
        $paramsOut[] = $filters['status'];
    }
    if ($filters['form_type'] !== '') {
        $where[] = "form_type = ?";
        $paramsOut[] = $filters['form_type'];
    }
    if ($filters['date_from'] !== '') {
        $where[] = "DATE(created_at) >= ?";
        $paramsOut[] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $where[] = "DATE(created_at) <= ?";
        $paramsOut[] = $filters['date_to'];
    }
    if ($filters['search'] !== '') {
        $where[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ?)";
        $like = '%' . $filters['search'] . '%';
        $paramsOut[] = $like;
        $paramsOut[] = $like;
        $paramsOut[] = $like;
    }

    if (empty($where)) {
        return '';
    }
    return 'WHERE ' . implode(' AND ', $where);
}

ensureLeadDeliveryLogsTableAdmin($pdo);

$flash = '';
$flashType = 'success';
$csrfToken = csrf_token();
$retryCooldownSeconds = 30;

$admins = [];
try {
    $adminStmt = $pdo->query("SELECT id, name FROM admins ORDER BY name ASC");
    $admins = $adminStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $admins = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($postedToken)) {
        $flash = 'Security token invalid. Please refresh and try again.';
        $flashType = 'danger';
    } elseif (isset($_POST['save_lead_meta'])) {
        $logId = (int) ($_POST['log_id'] ?? 0);
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $assignedAdminId = (int) ($_POST['assigned_admin_id'] ?? 0);
        $isResolved = isset($_POST['is_resolved']) ? 1 : 0;

        if ($logId > 0) {
            $updateMeta = $pdo->prepare("UPDATE lead_delivery_logs
                SET notes = ?, assigned_admin_id = ?, is_resolved = ?, resolved_at = CASE WHEN ? = 1 THEN IFNULL(resolved_at, NOW()) ELSE NULL END
                WHERE id = ?");
            $updateMeta->execute([
                $notes !== '' ? $notes : null,
                $assignedAdminId > 0 ? $assignedAdminId : null,
                $isResolved,
                $isResolved,
                $logId
            ]);
            $flash = 'Lead notes/assignment updated.';
        }
    } elseif (isset($_POST['bulk_action_submit'])) {
        $bulkAction = (string) ($_POST['bulk_action'] ?? '');
        $selectAllFiltered = isset($_POST['select_all_filtered']) && $_POST['select_all_filtered'] === '1';
        $bulkFilters = buildLeadFiltersFromInput($_POST);
        $selectedIdsRaw = (string) ($_POST['selected_ids'] ?? '');
        $selectedIdsClean = preg_replace('/[^0-9,]/', '', $selectedIdsRaw);
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $selectedIdsClean)))));

        if (!$selectAllFiltered && empty($selectedIds)) {
            $flash = 'Please select at least one lead first.';
            $flashType = 'warning';
        } elseif ($bulkAction === 'delete') {
            if ($selectAllFiltered) {
                $deleteParams = [];
                $deleteWhere = buildLeadWhereFromFilters($bulkFilters, $deleteParams);
                if ($deleteWhere === '') {
                    $flash = 'To delete all filtered records, apply at least one filter for safety.';
                    $flashType = 'warning';
                } else {
                    $deleteStmt = $pdo->prepare("DELETE FROM lead_delivery_logs {$deleteWhere}");
                    $deleteStmt->execute($deleteParams);
                    $flash = 'Deleted ' . (int) $deleteStmt->rowCount() . ' filtered lead record(s).';
                    $flashType = 'success';
                }
            } else {
                $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                $deleteStmt = $pdo->prepare("DELETE FROM lead_delivery_logs WHERE id IN ({$placeholders})");
                $deleteStmt->execute($selectedIds);
                $flash = 'Deleted ' . (int) $deleteStmt->rowCount() . ' selected lead record(s).';
                $flashType = 'success';
            }
        } else {
            $flash = 'Invalid bulk action selected.';
            $flashType = 'warning';
        }
    } elseif (isset($_POST['retry_delivery'])) {
        $logId = (int) ($_POST['log_id'] ?? 0);
        $retryType = (string) ($_POST['retry_type'] ?? '');

        if ($logId > 0 && in_array($retryType, ['email', 'api'], true)) {
            $stmt = $pdo->prepare("SELECT * FROM lead_delivery_logs WHERE id = ?");
            $stmt->execute([$logId]);
            $log = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($log && ($log['event_type'] ?? '') === 'attempt') {
                $payload = json_decode((string) ($log['payload_json'] ?? ''), true);
                if (!is_array($payload)) {
                    $payload = [];
                }

                $lastRetryTs = isset($log['last_retry_at']) && $log['last_retry_at']
                    ? strtotime((string) $log['last_retry_at'])
                    : 0;
                if ($lastRetryTs > 0 && (time() - $lastRetryTs) < $retryCooldownSeconds) {
                    $remaining = $retryCooldownSeconds - (time() - $lastRetryTs);
                    $flash = 'Retry cooldown active. Please wait ' . max(1, (int) $remaining) . ' seconds.';
                    $flashType = 'warning';
                } else {
                    $dbStatus = (string) ($log['db_status'] ?? 'failed');
                    $emailStatus = (string) ($log['email_status'] ?? 'skipped');
                    $apiStatus = (string) ($log['api_status'] ?? 'skipped');
                    $errorMessage = (string) ($log['error_message'] ?? '');

                    if ($retryType === 'email') {
                        $emailSender = new EmailSender();
                        $formType = (string) ($log['form_type'] ?? '');
                        $emailData = buildEmailData($formType, $payload);
                        if ($formType === 'quote_request') {
                            $ok = $emailSender->sendQuoteNotification($emailData);
                        } elseif ($formType === 'contact_inquiry') {
                            $ok = $emailSender->sendContactNotification($emailData);
                        } else {
                            $ok = $emailSender->sendProductQueryNotification($emailData);
                        }
                        $emailStatus = $ok ? 'success' : 'failed';
                        $errorMessage = trim($errorMessage . ' | Email retry: ' . ($ok ? 'success' : 'failed'), ' |');
                    }

                    if ($retryType === 'api') {
                        $svc = new EnterpryzeService();
                        if ($svc->isConfigured()) {
                            $apiData = buildApiData((string) ($log['form_type'] ?? ''), $payload);
                            $ok = $svc->createLead($apiData);
                            $apiStatus = $ok ? 'success' : 'failed';
                            $errorMessage = trim($errorMessage . ' | API retry: ' . ($ok ? 'success' : 'failed'), ' |');
                        } else {
                            $apiStatus = 'skipped';
                            $errorMessage = trim($errorMessage . ' | API retry: skipped (not configured)', ' |');
                        }
                    }

                    $overall = mapOverallStatus($dbStatus, $emailStatus, $apiStatus);
                    $update = $pdo->prepare("UPDATE lead_delivery_logs
                        SET email_status = ?, api_status = ?, overall_status = ?, error_message = ?,
                            retry_count = retry_count + 1, last_retry_at = NOW(), updated_at = NOW()
                        WHERE id = ?");
                    $update->execute([$emailStatus, $apiStatus, $overall, $errorMessage, $logId]);

                    $flash = 'Retry completed for log #' . $logId . '.';
                    $flashType = 'success';
                }
            }
        }
    }
}

$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterFormType = trim((string) ($_GET['form_type'] ?? ''));
$filterEventType = trim((string) ($_GET['event_type'] ?? 'attempt'));
$filterDateFrom = trim((string) ($_GET['date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['date_to'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));
$leadPage = max(1, (int) ($_GET['lead_page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 50);
if (!in_array($perPage, [25, 50, 100, 200], true)) {
    $perPage = 50;
}
$autoRefresh = isset($_GET['auto_refresh']) && $_GET['auto_refresh'] === '1';
$refreshSeconds = (int) ($_GET['refresh_sec'] ?? 30);
if (!in_array($refreshSeconds, [15, 30, 60], true)) {
    $refreshSeconds = 30;
}

$where = [];
$params = [];

if ($filterEventType !== '') {
    $where[] = "l.event_type = ?";
    $params[] = $filterEventType;
}
if ($filterStatus !== '') {
    $where[] = "l.overall_status = ?";
    $params[] = $filterStatus;
}
if ($filterFormType !== '') {
    $where[] = "l.form_type = ?";
    $params[] = $filterFormType;
}
if ($filterDateFrom !== '') {
    $where[] = "DATE(l.created_at) >= ?";
    $params[] = $filterDateFrom;
}
if ($filterDateTo !== '') {
    $where[] = "DATE(l.created_at) <= ?";
    $params[] = $filterDateTo;
}
if ($search !== '') {
    $where[] = "(l.name LIKE ? OR l.email LIKE ? OR l.phone LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = '';
if (!empty($where)) {
    $whereSql = 'WHERE ' . implode(' AND ', $where);
}

$countSql = "SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN overall_status = 'green' THEN 1 ELSE 0 END) AS green_count,
    SUM(CASE WHEN overall_status = 'yellow' THEN 1 ELSE 0 END) AS yellow_count,
    SUM(CASE WHEN overall_status = 'red' THEN 1 ELSE 0 END) AS red_count
    FROM lead_delivery_logs
    WHERE DATE(created_at) = CURDATE()";
$summary = $pdo->query($countSql)->fetch(PDO::FETCH_ASSOC);

$dedupeTodayStmt = $pdo->query("SELECT COUNT(*) FROM lead_delivery_logs WHERE event_type = 'dedupe_blocked' AND DATE(created_at) = CURDATE()");
$dedupeToday = (int) $dedupeTodayStmt->fetchColumn();
$unresolvedRedStmt = $pdo->query("SELECT COUNT(*) FROM lead_delivery_logs WHERE overall_status = 'red' AND IFNULL(is_resolved,0) = 0");
$unresolvedRedCount = (int) $unresolvedRedStmt->fetchColumn();
$latestLogIdStmt = $pdo->query("SELECT IFNULL(MAX(id),0) FROM lead_delivery_logs");
$latestLogId = (int) $latestLogIdStmt->fetchColumn();

$countFilteredSql = "SELECT COUNT(*) FROM lead_delivery_logs l {$whereSql}";
$countFilteredStmt = $pdo->prepare($countFilteredSql);
$countFilteredStmt->execute($params);
$totalFiltered = (int) $countFilteredStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
if ($leadPage > $totalPages) {
    $leadPage = $totalPages;
}
$offset = ($leadPage - 1) * $perPage;
$pageStart = $totalFiltered > 0 ? $offset + 1 : 0;
$pageEnd = min($offset + $perPage, $totalFiltered);

$logsSql = "SELECT l.*, a.name AS assigned_admin_name
    FROM lead_delivery_logs l
    LEFT JOIN admins a ON a.id = l.assigned_admin_id
    {$whereSql}
    ORDER BY l.created_at DESC
    LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($logsSql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$exportUrl = 'export-leads-dashboard.php?' . http_build_query([
    'event_type' => $filterEventType,
    'status' => $filterStatus,
    'form_type' => $filterFormType,
    'date_from' => $filterDateFrom,
    'date_to' => $filterDateTo,
    'search' => $search
]);

$paginationBaseParams = [
    'page' => 'leads-dashboard',
    'event_type' => $filterEventType,
    'status' => $filterStatus,
    'form_type' => $filterFormType,
    'date_from' => $filterDateFrom,
    'date_to' => $filterDateTo,
    'search' => $search,
    'auto_refresh' => $autoRefresh ? '1' : '',
    'refresh_sec' => $refreshSeconds,
    'per_page' => $perPage
];

function statusDotClass(string $status): string {
    if ($status === 'green') return 'dot-green';
    if ($status === 'red') return 'dot-red';
    return 'dot-yellow';
}
?>

<style>
.lead-summary-grid{display:grid;grid-template-columns:repeat(6,minmax(140px,1fr));gap:12px;margin-bottom:16px}
.lead-summary-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:14px}
.lead-summary-card .label{font-size:12px;color:#6b7280}
.lead-summary-card .value{font-size:24px;font-weight:700;color:#111827}
.lead-filter-row{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.lead-filter-row input,.lead-filter-row select{padding:8px 10px;border:1px solid #d1d5db;border-radius:8px}
.lead-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:8px;vertical-align:middle}
.dot-green{background:#16a34a}
.dot-yellow{background:#eab308}
.dot-red{background:#dc2626}
.status-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;margin-right:4px;background:#f3f4f6;color:#374151}
.status-badge.success{background:#dcfce7;color:#166534}
.status-badge.failed{background:#fee2e2;color:#991b1b}
.status-badge.skipped,.status-badge.not_applicable{background:#fef3c7;color:#92400e}
.event-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;background:#e5e7eb;color:#374151}
.red-alert-box{border:1px solid #fecaca;background:#fef2f2;color:#7f1d1d;padding:10px 12px;border-radius:10px;margin-bottom:12px}
.details-row{display:none;background:#fafafa}
.details-content{padding:14px}
.details-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.details-box{border:1px solid #e5e7eb;background:#fff;padding:10px;border-radius:8px;max-height:220px;overflow:auto}
.details-box pre{margin:0;font-size:12px;white-space:pre-wrap;word-break:break-word}
.new-row-highlight{animation:leadFlash 2.2s ease}
.resolved-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;background:#dcfce7;color:#166534}
.unresolved-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;background:#fee2e2;color:#991b1b}
.pagination-wrap{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border-top:1px solid #e5e7eb;background:#fff}
.pagination-links{display:flex;gap:6px;flex-wrap:wrap}
.pagination-links a,.pagination-links span{padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:12px;text-decoration:none;color:#111827;background:#fff}
.pagination-links .active{background:#111827;color:#fff;border-color:#111827}
.pagination-links .disabled{opacity:.5;pointer-events:none}
.bulk-actions-bar{display:flex;align-items:center;gap:10px;justify-content:space-between;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin-bottom:10px}
.bulk-actions-left{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
@keyframes leadFlash {
  0% { background:#fffbeb; }
  100% { background:transparent; }
}
</style>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Lead Delivery Dashboard</h3>
        <a class="btn-sm btn-primary" href="<?= htmlspecialchars($exportUrl) ?>" style="border:1px solid #ddd; background:#fff; color:#333; text-decoration:none;">
            <i class="fa-solid fa-download"></i> Export CSV
        </a>
    </div>
    <div style="padding:14px;">
        <?php if ($flash !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flashType) ?>" role="alert" style="margin-bottom:12px;"><?= htmlspecialchars($flash) ?></div>
        <?php endif; ?>

        <?php if ($unresolvedRedCount > 0): ?>
            <div class="red-alert-box">
                <strong>Alert:</strong> <?= $unresolvedRedCount ?> red lead(s) unresolved. Please review and resolve quickly.
            </div>
        <?php endif; ?>

        <div class="lead-summary-grid">
            <div class="lead-summary-card"><div class="label">Today Total</div><div class="value"><?= (int) ($summary['total'] ?? 0) ?></div></div>
            <div class="lead-summary-card"><div class="label">Green</div><div class="value"><?= (int) ($summary['green_count'] ?? 0) ?></div></div>
            <div class="lead-summary-card"><div class="label">Yellow</div><div class="value"><?= (int) ($summary['yellow_count'] ?? 0) ?></div></div>
            <div class="lead-summary-card"><div class="label">Red</div><div class="value"><?= (int) ($summary['red_count'] ?? 0) ?></div></div>
            <div class="lead-summary-card"><div class="label">Dedupe Blocked Today</div><div class="value"><?= $dedupeToday ?></div></div>
            <div class="lead-summary-card"><div class="label">Unresolved Red</div><div class="value"><?= $unresolvedRedCount ?></div></div>
        </div>

        <form method="GET" class="lead-filter-row">
            <input type="hidden" name="page" value="leads-dashboard">
            <input type="hidden" name="lead_page" value="1">
            <select name="event_type">
                <option value="">All events</option>
                <option value="attempt" <?= $filterEventType === 'attempt' ? 'selected' : '' ?>>Attempts</option>
                <option value="dedupe_blocked" <?= $filterEventType === 'dedupe_blocked' ? 'selected' : '' ?>>Dedupe blocked</option>
            </select>
            <select name="status">
                <option value="">All status</option>
                <option value="green" <?= $filterStatus === 'green' ? 'selected' : '' ?>>Green</option>
                <option value="yellow" <?= $filterStatus === 'yellow' ? 'selected' : '' ?>>Yellow</option>
                <option value="red" <?= $filterStatus === 'red' ? 'selected' : '' ?>>Red</option>
            </select>
            <select name="form_type">
                <option value="">All forms</option>
                <option value="quote_request" <?= $filterFormType === 'quote_request' ? 'selected' : '' ?>>Quote</option>
                <option value="contact_inquiry" <?= $filterFormType === 'contact_inquiry' ? 'selected' : '' ?>>Contact</option>
                <option value="product_query" <?= $filterFormType === 'product_query' ? 'selected' : '' ?>>Product</option>
            </select>
            <input type="date" name="date_from" value="<?= htmlspecialchars($filterDateFrom) ?>">
            <input type="date" name="date_to" value="<?= htmlspecialchars($filterDateTo) ?>">
            <input type="text" name="search" placeholder="Search name/email/phone" value="<?= htmlspecialchars($search) ?>">
            <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                <input type="checkbox" name="auto_refresh" value="1" <?= $autoRefresh ? 'checked' : '' ?>>
                Auto refresh
            </label>
            <select name="refresh_sec">
                <option value="15" <?= $refreshSeconds === 15 ? 'selected' : '' ?>>15 sec</option>
                <option value="30" <?= $refreshSeconds === 30 ? 'selected' : '' ?>>30 sec</option>
                <option value="60" <?= $refreshSeconds === 60 ? 'selected' : '' ?>>60 sec</option>
            </select>
            <select name="per_page">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25 / page</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50 / page</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100 / page</option>
                <option value="200" <?= $perPage === 200 ? 'selected' : '' ?>>200 / page</option>
            </select>
            <button type="submit" class="btn btn-sm btn-dark">Filter</button>
            <a href="index.php?page=leads-dashboard" class="btn btn-sm btn-outline-secondary">Reset</a>
        </form>
    </div>

    <div style="padding:0 14px 10px;">
        <div class="bulk-actions-bar">
            <div class="bulk-actions-left">
                <div style="font-size:13px;color:#374151;">
                    Selected: <strong id="selectedLeadCount">0</strong>
                </div>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;color:#374151;">
                    <input type="checkbox" id="selectAllFilteredLeads">
                    Select all filtered (all pages)
                </label>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
                <form id="bulkDeleteForm" method="POST" style="display:flex;gap:8px;align-items:center;margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="selected_ids" id="bulkDeleteSelectedIds">
                    <input type="hidden" name="select_all_filtered" id="bulkDeleteSelectAllFiltered" value="0">
                    <input type="hidden" name="event_type" value="<?= htmlspecialchars($filterEventType) ?>">
                    <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
                    <input type="hidden" name="form_type" value="<?= htmlspecialchars($filterFormType) ?>">
                    <input type="hidden" name="date_from" value="<?= htmlspecialchars($filterDateFrom) ?>">
                    <input type="hidden" name="date_to" value="<?= htmlspecialchars($filterDateTo) ?>">
                    <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                    <input type="hidden" name="bulk_action" value="delete">
                    <button type="submit" name="bulk_action_submit" value="1" class="btn btn-sm btn-outline-danger js-bulk-submit" data-form="bulkDeleteForm" data-confirm="Delete selected leads?">Delete Selected</button>
                </form>
                <form id="bulkExportForm" method="POST" action="export-selected-leads-dashboard.php" style="display:flex;gap:8px;align-items:center;margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="selected_ids" id="bulkExportSelectedIds">
                    <input type="hidden" name="select_all_filtered" id="bulkExportSelectAllFiltered" value="0">
                    <input type="hidden" name="event_type" value="<?= htmlspecialchars($filterEventType) ?>">
                    <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
                    <input type="hidden" name="form_type" value="<?= htmlspecialchars($filterFormType) ?>">
                    <input type="hidden" name="date_from" value="<?= htmlspecialchars($filterDateFrom) ?>">
                    <input type="hidden" name="date_to" value="<?= htmlspecialchars($filterDateTo) ?>">
                    <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-primary js-bulk-submit" data-form="bulkExportForm">Export Selected CSV</button>
                </form>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:36px;">
                        <input type="checkbox" id="selectAllLeads">
                    </th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Form</th>
                    <th>Event</th>
                    <th>Delivery Steps</th>
                    <th>Overall</th>
                    <th>Reason</th>
                    <th>Owner</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($logs) === 0): ?>
                    <tr><td colspan="10" class="text-center">No lead delivery records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $row): ?>
                        <?php
                            $rowId = (int) ($row['id'] ?? 0);
                            $payloadPretty = json_encode(json_decode((string) ($row['payload_json'] ?? ''), true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                            if ($payloadPretty === false || $payloadPretty === 'null') {
                                $payloadPretty = (string) ($row['payload_json'] ?? '-');
                            }
                            $errorPretty = json_encode(json_decode((string) ($row['error_json'] ?? ''), true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                            if ($errorPretty === false || $errorPretty === 'null') {
                                $errorPretty = (string) ($row['error_json'] ?? '-');
                            }
                        ?>
                        <tr class="lead-row" data-log-id="<?= $rowId ?>">
                            <td>
                                <input type="checkbox" class="js-lead-select" value="<?= $rowId ?>">
                            </td>
                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) ($row['created_at'] ?? 'now')))) ?></td>
                            <td>
                                <strong><?= htmlspecialchars((string) ($row['name'] ?? '-')) ?></strong><br>
                                <span style="font-size:12px;color:#6b7280;"><?= htmlspecialchars((string) ($row['email'] ?? '-')) ?></span><br>
                                <span style="font-size:12px;color:#6b7280;">
                                    <span class="lead-dot <?= statusDotClass((string) ($row['overall_status'] ?? 'yellow')) ?>"></span>
                                    <?= htmlspecialchars((string) ($row['phone'] ?? '-')) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars((string) ($row['form_type'] ?? '-')) ?></td>
                            <td><span class="event-pill"><?= htmlspecialchars((string) ($row['event_type'] ?? '-')) ?></span></td>
                            <td>
                                <span class="status-badge <?= htmlspecialchars((string) ($row['db_status'] ?? 'not_applicable')) ?>">DB: <?= htmlspecialchars((string) ($row['db_status'] ?? 'not_applicable')) ?></span>
                                <span class="status-badge <?= htmlspecialchars((string) ($row['email_status'] ?? 'skipped')) ?>">Email: <?= htmlspecialchars((string) ($row['email_status'] ?? 'skipped')) ?></span>
                                <span class="status-badge <?= htmlspecialchars((string) ($row['api_status'] ?? 'skipped')) ?>">API: <?= htmlspecialchars((string) ($row['api_status'] ?? 'skipped')) ?></span>
                            </td>
                            <td>
                                <span class="lead-dot <?= statusDotClass((string) ($row['overall_status'] ?? 'yellow')) ?>"></span>
                                <?= htmlspecialchars((string) ($row['overall_status'] ?? 'yellow')) ?>
                            </td>
                            <td title="<?= htmlspecialchars((string) ($row['error_message'] ?? '')) ?>">
                                <?= htmlspecialchars((string) ($row['error_message'] ?? '-')) ?>
                            </td>
                            <td>
                                <?php if (!empty($row['assigned_admin_name'])): ?>
                                    <?= htmlspecialchars((string) $row['assigned_admin_name']) ?><br>
                                <?php endif; ?>
                                <?php if ((int) ($row['is_resolved'] ?? 0) === 1): ?>
                                    <span class="resolved-pill">Resolved</span>
                                <?php else: ?>
                                    <span class="unresolved-pill">Open</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-toggle-details" data-target="details-<?= $rowId ?>">Details</button>
                                <?php if (($row['event_type'] ?? '') === 'attempt'): ?>
                                    <?php if (($row['email_status'] ?? '') !== 'success'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="log_id" value="<?= (int) ($row['id'] ?? 0) ?>">
                                            <input type="hidden" name="retry_type" value="email">
                                            <button type="submit" name="retry_delivery" value="1" class="btn btn-sm btn-outline-primary">Retry Email</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (($row['api_status'] ?? '') !== 'success' && ($row['db_status'] ?? '') === 'success'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="log_id" value="<?= (int) ($row['id'] ?? 0) ?>">
                                            <input type="hidden" name="retry_type" value="api">
                                            <button type="submit" name="retry_delivery" value="1" class="btn btn-sm btn-outline-warning">Retry API</button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="font-size:12px;color:#6b7280;">No retry</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr id="details-<?= $rowId ?>" class="details-row">
                            <td colspan="10" class="details-content">
                                <div class="details-grid">
                                    <div class="details-box">
                                        <strong>Payload JSON</strong>
                                        <pre><?= htmlspecialchars((string) $payloadPretty) ?></pre>
                                    </div>
                                    <div class="details-box">
                                        <strong>Error JSON</strong>
                                        <pre><?= htmlspecialchars((string) $errorPretty) ?></pre>
                                    </div>
                                </div>
                                <form method="POST" style="margin-top:12px;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="log_id" value="<?= $rowId ?>">
                                    <div class="lead-filter-row" style="margin-bottom:8px;">
                                        <select name="assigned_admin_id">
                                            <option value="">Assign owner</option>
                                            <?php foreach ($admins as $admin): ?>
                                                <option value="<?= (int) ($admin['id'] ?? 0) ?>" <?= ((int) ($row['assigned_admin_id'] ?? 0) === (int) ($admin['id'] ?? 0)) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars((string) ($admin['name'] ?? 'Admin')) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <label style="display:flex;align-items:center;gap:6px;">
                                            <input type="checkbox" name="is_resolved" value="1" <?= ((int) ($row['is_resolved'] ?? 0) === 1) ? 'checked' : '' ?>>
                                            Mark resolved
                                        </label>
                                        <button type="submit" name="save_lead_meta" value="1" class="btn btn-sm btn-dark">Save</button>
                                    </div>
                                    <textarea name="notes" rows="3" style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px;" placeholder="Add follow-up note..."><?= htmlspecialchars((string) ($row['notes'] ?? '')) ?></textarea>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">
        <div style="font-size:12px;color:#4b5563;">
            Showing <?= (int) $pageStart ?> - <?= (int) $pageEnd ?> of <?= (int) $totalFiltered ?> records
        </div>
        <div class="pagination-links">
            <?php
                $prevParams = $paginationBaseParams;
                $prevParams['lead_page'] = max(1, $leadPage - 1);
                $nextParams = $paginationBaseParams;
                $nextParams['lead_page'] = min($totalPages, $leadPage + 1);
            ?>
            <a class="<?= $leadPage <= 1 ? 'disabled' : '' ?>" href="index.php?<?= htmlspecialchars(http_build_query($prevParams)) ?>">Prev</a>
            <?php
                $window = 2;
                $startPage = max(1, $leadPage - $window);
                $endPage = min($totalPages, $leadPage + $window);
                for ($p = $startPage; $p <= $endPage; $p++):
                    $pParams = $paginationBaseParams;
                    $pParams['lead_page'] = $p;
            ?>
                <?php if ($p === $leadPage): ?>
                    <span class="active"><?= $p ?></span>
                <?php else: ?>
                    <a href="index.php?<?= htmlspecialchars(http_build_query($pParams)) ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <a class="<?= $leadPage >= $totalPages ? 'disabled' : '' ?>" href="index.php?<?= htmlspecialchars(http_build_query($nextParams)) ?>">Next</a>
        </div>
    </div>
</div>

<script>
(function () {
    const toggleButtons = document.querySelectorAll('.js-toggle-details');
    toggleButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-target');
            const row = targetId ? document.getElementById(targetId) : null;
            if (!row) return;
            row.style.display = row.style.display === 'table-row' ? 'none' : 'table-row';
        });
    });

    const latestLogId = <?= (int) $latestLogId ?>;
    const unresolvedRedCount = <?= (int) $unresolvedRedCount ?>;
    const savedLatest = parseInt(localStorage.getItem('leadDashboardLastSeenId') || '0', 10);
    if (savedLatest > 0) {
        document.querySelectorAll('.lead-row').forEach((row) => {
            const id = parseInt(row.getAttribute('data-log-id') || '0', 10);
            if (id > savedLatest) {
                row.classList.add('new-row-highlight');
            }
        });
    }
    if (latestLogId > 0) {
        localStorage.setItem('leadDashboardLastSeenId', String(latestLogId));
    }

    const prevRed = parseInt(localStorage.getItem('leadDashboardPrevRedCount') || '0', 10);
    if (unresolvedRedCount > prevRed && unresolvedRedCount > 0 && 'Notification' in window) {
        if (Notification.permission === 'granted') {
            new Notification('Lead Alert', { body: unresolvedRedCount + ' unresolved red lead(s) need attention.' });
        } else if (Notification.permission !== 'denied') {
            Notification.requestPermission();
        }
    }
    localStorage.setItem('leadDashboardPrevRedCount', String(unresolvedRedCount));

    const autoRefreshEnabled = <?= $autoRefresh ? 'true' : 'false' ?>;
    const refreshSeconds = <?= (int) $refreshSeconds ?>;
    if (autoRefreshEnabled) {
        setTimeout(() => window.location.reload(), refreshSeconds * 1000);
    }

    const selectAll = document.getElementById('selectAllLeads');
    const selectAllFiltered = document.getElementById('selectAllFilteredLeads');
    const checkboxes = Array.from(document.querySelectorAll('.js-lead-select'));
    const selectedCountEl = document.getElementById('selectedLeadCount');
    const bulkDeleteInput = document.getElementById('bulkDeleteSelectedIds');
    const bulkExportInput = document.getElementById('bulkExportSelectedIds');
    const bulkDeleteAllFilteredInput = document.getElementById('bulkDeleteSelectAllFiltered');
    const bulkExportAllFilteredInput = document.getElementById('bulkExportSelectAllFiltered');
    const totalFilteredCount = <?= (int) $totalFiltered ?>;

    const updateSelectedState = () => {
        const allFilteredMode = !!(selectAllFiltered && selectAllFiltered.checked);
        if (bulkDeleteAllFilteredInput) bulkDeleteAllFilteredInput.value = allFilteredMode ? '1' : '0';
        if (bulkExportAllFilteredInput) bulkExportAllFilteredInput.value = allFilteredMode ? '1' : '0';

        if (allFilteredMode) {
            checkboxes.forEach((cb) => { cb.checked = false; cb.disabled = true; });
            if (selectAll) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
                selectAll.disabled = true;
            }
            if (bulkDeleteInput) bulkDeleteInput.value = '';
            if (bulkExportInput) bulkExportInput.value = '';
            if (selectedCountEl) selectedCountEl.textContent = String(totalFilteredCount) + ' (all filtered)';
            return;
        }

        checkboxes.forEach((cb) => { cb.disabled = false; });
        if (selectAll) selectAll.disabled = false;

        const selected = checkboxes.filter((cb) => cb.checked).map((cb) => cb.value);
        if (selectedCountEl) selectedCountEl.textContent = String(selected.length);
        if (bulkDeleteInput) bulkDeleteInput.value = selected.join(',');
        if (bulkExportInput) bulkExportInput.value = selected.join(',');
        if (selectAll) {
            const allChecked = checkboxes.length > 0 && selected.length === checkboxes.length;
            selectAll.checked = allChecked;
            selectAll.indeterminate = selected.length > 0 && !allChecked;
        }
    };

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            checkboxes.forEach((cb) => {
                cb.checked = selectAll.checked;
            });
            updateSelectedState();
        });
    }
    if (selectAllFiltered) {
        selectAllFiltered.addEventListener('change', updateSelectedState);
    }
    checkboxes.forEach((cb) => cb.addEventListener('change', updateSelectedState));
    updateSelectedState();

    const bulkButtons = document.querySelectorAll('.js-bulk-submit');
    bulkButtons.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            updateSelectedState();
            const allFilteredMode = !!(selectAllFiltered && selectAllFiltered.checked);
            const selectedCount = parseInt((selectedCountEl && selectedCountEl.textContent) || '0', 10);
            if (!allFilteredMode && selectedCount <= 0) {
                e.preventDefault();
                alert('Please select at least one lead first.');
                return;
            }
            const confirmMsg = btn.getAttribute('data-confirm');
            let finalConfirm = confirmMsg;
            if (allFilteredMode && confirmMsg) {
                finalConfirm = 'Delete ALL filtered records across all pages?';
            }
            if (finalConfirm && !window.confirm(finalConfirm)) {
                e.preventDefault();
            }
        });
    });
})();
</script>
