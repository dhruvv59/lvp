<?php
/**
 * Scheduled digest (email). Call from cron, e.g. daily:
 * php cron-digest-dashboard.php
 * Or HTTP: cron-digest-dashboard.php?token=YOUR_dashboard_digest_secret
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/classes/EmailSender.php';

$secret = get_site_setting($pdo, 'dashboard_digest_secret', '');
$cliToken = $argv[1] ?? '';
$httpToken = (string)($_GET['token'] ?? '');
$token = PHP_SAPI === 'cli' ? $cliToken : $httpToken;

if ($secret === '' || $token === '' || !hash_equals($secret, $token)) {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

$lines = [];
$lines[] = 'LVP Admin — daily dashboard digest (' . date('Y-m-d H:i') . ' Europe/Dublin)';
try {
    $newToday = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $needAct = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status <> 'Closed' AND (
        DATE(created_at) = CURDATE()
        OR (follow_up_at IS NOT NULL AND DATE(follow_up_at) <= CURDATE())
        OR (callback_at IS NOT NULL AND DATE(callback_at) <= CURDATE())
    )")->fetchColumn();
    $overdue = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE follow_up_at IS NOT NULL AND follow_up_at < NOW() AND status <> 'Closed'")->fetchColumn();
    $atRisk = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status IN ('New','Contacted','In Progress')
        AND (
            (status = 'New' AND TIMESTAMPDIFF(HOUR, created_at, NOW()) >= 48)
            OR (status IN ('Contacted','In Progress') AND TIMESTAMPDIFF(HOUR, COALESCE(last_status_at, created_at), NOW()) >= 48)
        )")->fetchColumn();
    $lines[] = "New quote leads today: {$newToday}";
    $lines[] = "Open leads needing action today (incl. follow-up/callback): {$needAct}";
    $lines[] = "Overdue follow-ups: {$overdue}";
    $lines[] = "Rough SLA-critical-style count (≥48h): {$atRisk}";
} catch (Throwable $e) {
    $lines[] = 'Metrics error: ' . $e->getMessage();
}

$body = implode("\n", $lines);
$sender = new EmailSender();
$sender->sendSystemAlert('Dashboard digest ' . date('Y-m-d'), $body);
echo "OK\n";
