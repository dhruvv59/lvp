<?php
require_once __DIR__ . '/../config.php';
checkLogin();

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$csrf = (string)($_POST['csrf_token'] ?? '');
if (!verify_csrf_token($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF']);
    exit;
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$nid = (int)($_POST['notification_id'] ?? 0);

if ($adminId <= 0 || $nid <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid input']);
    exit;
}

ensureNotificationTables($pdo);

if ($action === 'mark_read') {
    $pdo->prepare("INSERT INTO admin_notification_reads (admin_id, notification_id, is_read, is_acknowledged, read_at)
        VALUES (?, ?, 1, 0, NOW())
        ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()")->execute([$adminId, $nid]);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'snooze') {
    $mins = max(15, min(1440, (int)($_POST['minutes'] ?? 60)));
    $until = date('Y-m-d H:i:s', time() + $mins * 60);
    $pdo->prepare("INSERT INTO admin_notification_snoozes (admin_id, notification_id, snooze_until)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE snooze_until = VALUES(snooze_until)")->execute([$adminId, $nid, $until]);
    echo json_encode(['ok' => true, 'snooze_until' => $until]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action']);
