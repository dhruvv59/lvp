<?php
require_once __DIR__ . '/config.php';
checkLogin();
require_permission('leads_delivery.view');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?page=leads-dashboard');
    exit;
}

$postedToken = (string) ($_POST['csrf_token'] ?? '');
if (!verify_csrf_token($postedToken)) {
    http_response_code(403);
    echo 'Invalid CSRF token.';
    exit;
}

$selectedIdsRaw = (string) ($_POST['selected_ids'] ?? '');
$selectedIdsClean = preg_replace('/[^0-9,]/', '', $selectedIdsRaw);
$selectedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $selectedIdsClean)))));
$selectAllFiltered = isset($_POST['select_all_filtered']) && $_POST['select_all_filtered'] === '1';

if (!$selectAllFiltered && empty($selectedIds)) {
    header('Location: index.php?page=leads-dashboard');
    exit;
}

if ($selectAllFiltered) {
    $filters = [
        'event_type' => trim((string) ($_POST['event_type'] ?? 'attempt')),
        'status' => trim((string) ($_POST['status'] ?? '')),
        'form_type' => trim((string) ($_POST['form_type'] ?? '')),
        'date_from' => trim((string) ($_POST['date_from'] ?? '')),
        'date_to' => trim((string) ($_POST['date_to'] ?? '')),
        'search' => trim((string) ($_POST['search'] ?? '')),
    ];
    $where = [];
    $params = [];
    if ($filters['event_type'] !== '') {
        $where[] = "l.event_type = ?";
        $params[] = $filters['event_type'];
    }
    if ($filters['status'] !== '') {
        $where[] = "l.overall_status = ?";
        $params[] = $filters['status'];
    }
    if ($filters['form_type'] !== '') {
        $where[] = "l.form_type = ?";
        $params[] = $filters['form_type'];
    }
    if ($filters['date_from'] !== '') {
        $where[] = "DATE(l.created_at) >= ?";
        $params[] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $where[] = "DATE(l.created_at) <= ?";
        $params[] = $filters['date_to'];
    }
    if ($filters['search'] !== '') {
        $where[] = "(l.name LIKE ? OR l.email LIKE ? OR l.phone LIKE ?)";
        $like = '%' . $filters['search'] . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $whereSql = '';
    if (!empty($where)) {
        $whereSql = 'WHERE ' . implode(' AND ', $where);
    }
    $sql = "SELECT l.created_at, l.event_type, l.name, l.email, l.phone, l.form_type, l.db_status, l.email_status, l.api_status,
            l.overall_status, l.error_message, l.retry_count, l.is_resolved, l.notes, a.name AS assigned_admin_name
        FROM lead_delivery_logs l
        LEFT JOIN admins a ON a.id = l.assigned_admin_id
        {$whereSql}
        ORDER BY l.created_at DESC
        LIMIT 10000";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
} else {
    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
    $sql = "SELECT l.created_at, l.event_type, l.name, l.email, l.phone, l.form_type, l.db_status, l.email_status, l.api_status,
            l.overall_status, l.error_message, l.retry_count, l.is_resolved, l.notes, a.name AS assigned_admin_name
        FROM lead_delivery_logs l
        LEFT JOIN admins a ON a.id = l.assigned_admin_id
        WHERE l.id IN ({$placeholders})
        ORDER BY l.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($selectedIds);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filename = $selectAllFiltered
    ? 'filtered-leads-' . date('Ymd-His') . '.csv'
    : 'selected-leads-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
fputcsv($out, ['Date', 'Event', 'Name', 'Email', 'Phone', 'Form', 'DB', 'Email', 'API', 'Overall', 'Reason', 'RetryCount', 'Resolved', 'AssignedTo', 'Notes']);
foreach ($rows as $row) {
    fputcsv($out, [
        $row['created_at'] ?? '',
        $row['event_type'] ?? '',
        $row['name'] ?? '',
        $row['email'] ?? '',
        $row['phone'] ?? '',
        $row['form_type'] ?? '',
        $row['db_status'] ?? '',
        $row['email_status'] ?? '',
        $row['api_status'] ?? '',
        $row['overall_status'] ?? '',
        $row['error_message'] ?? '',
        $row['retry_count'] ?? 0,
        ((int) ($row['is_resolved'] ?? 0) === 1) ? 'Yes' : 'No',
        $row['assigned_admin_name'] ?? '',
        $row['notes'] ?? ''
    ]);
}
fclose($out);
exit;
