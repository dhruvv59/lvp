<?php
require_once __DIR__ . '/config.php';
checkLogin();
require_permission('leads_delivery.view');

$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterFormType = trim((string) ($_GET['form_type'] ?? ''));
$filterEventType = trim((string) ($_GET['event_type'] ?? 'attempt'));
$filterDateFrom = trim((string) ($_GET['date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['date_to'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));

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

$sql = "SELECT l.created_at, l.event_type, l.name, l.email, l.phone, l.form_type, l.db_status, l.email_status, l.api_status,
        l.overall_status, l.error_message, l.retry_count, l.is_resolved, l.notes, a.name AS assigned_admin_name
    FROM lead_delivery_logs
    LEFT JOIN admins a ON a.id = l.assigned_admin_id
    {$whereSql}
    ORDER BY l.created_at DESC
    LIMIT 3000";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filename = 'lead-delivery-dashboard-' . date('Ymd-His') . '.csv';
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
