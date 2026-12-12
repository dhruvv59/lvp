<?php
require_once __DIR__ . '/../config.php';
checkLogin();

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($adminId <= 0) {
    echo json_encode(['ok' => false, 'items' => [], 'unread' => 0]);
    exit;
}

ensureNotificationTables($pdo);
sync_admin_notifications();
maybe_escalate_critical_notifications($pdo, $adminId);

$stmt = $pdo->prepare("SELECT n.id, n.notification_key, n.category, n.severity, n.title, n.message, n.target_url, n.updated_at,
    COALESCE(r.is_read, 0) AS is_read,
    COALESCE(r.is_acknowledged, 0) AS is_acknowledged
    FROM admin_notifications n
    LEFT JOIN admin_notification_reads r ON r.notification_id = n.id AND r.admin_id = ?
    LEFT JOIN admin_notification_snoozes s ON s.notification_id = n.id AND s.admin_id = ? AND s.snooze_until > NOW()
    WHERE n.is_active = 1 AND s.id IS NULL
    ORDER BY n.sort_weight ASC, n.updated_at DESC
    LIMIT 12");
$stmt->execute([$adminId, $adminId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$items = [];
$unread = 0;
foreach ($rows as $row) {
    $isRead = (int)$row['is_read'] === 1;
    if (!$isRead) {
        $unread++;
    }
    $items[] = [
        'id' => (int)$row['id'],
        'key' => (string)$row['notification_key'],
        'severity' => (string)$row['severity'],
        'title' => (string)$row['title'],
        'message' => (string)$row['message'],
        'target_url' => (string)($row['target_url'] ?? ''),
        'is_read' => $isRead,
        'updated_at' => (string)$row['updated_at'],
    ];
}

echo json_encode(['ok' => true, 'items' => $items, 'unread' => $unread, 'csrf' => csrf_token()], JSON_UNESCAPED_UNICODE);
