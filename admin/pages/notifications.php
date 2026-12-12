<?php
require_permission('dashboard.view');
$adminId = (int)($_SESSION['admin_id'] ?? 0);
ensureNotificationTables($pdo);
sync_admin_notifications();
$csrfToken = csrf_token();
$refreshSeconds = (int)($_GET['refresh'] ?? 60);
if (!in_array($refreshSeconds, [30, 60], true)) {
    $refreshSeconds = 60;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();
    $action = (string)($_POST['notify_action'] ?? '');
    $notificationId = (int)($_POST['notification_id'] ?? 0);

    if ($notificationId > 0 && in_array($action, ['mark_read', 'mark_unread', 'acknowledge'], true)) {
        if ($action === 'mark_read') {
            $stmt = $pdo->prepare("INSERT INTO admin_notification_reads
                (admin_id, notification_id, is_read, is_acknowledged, read_at, acknowledged_at)
                VALUES (?, ?, 1, 0, NOW(), NULL)
                ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()");
            $stmt->execute([$adminId, $notificationId]);
        } elseif ($action === 'mark_unread') {
            $stmt = $pdo->prepare("INSERT INTO admin_notification_reads
                (admin_id, notification_id, is_read, is_acknowledged, read_at, acknowledged_at)
                VALUES (?, ?, 0, 0, NOW(), NULL)
                ON DUPLICATE KEY UPDATE is_read = 0, is_acknowledged = 0, read_at = NOW(), acknowledged_at = NULL");
            $stmt->execute([$adminId, $notificationId]);
        } elseif ($action === 'acknowledge') {
            $stmt = $pdo->prepare("INSERT INTO admin_notification_reads
                (admin_id, notification_id, is_read, is_acknowledged, read_at, acknowledged_at)
                VALUES (?, ?, 1, 1, NOW(), NOW())
                ON DUPLICATE KEY UPDATE is_read = 1, is_acknowledged = 1, read_at = NOW(), acknowledged_at = NOW()");
            $stmt->execute([$adminId, $notificationId]);
        }
    }

    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare("INSERT INTO admin_notification_reads (admin_id, notification_id, is_read, is_acknowledged, read_at)
            SELECT ?, n.id, 1, 0, NOW()
            FROM admin_notifications n
            WHERE n.is_active = 1
            ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()");
        $stmt->execute([$adminId]);
    }

    header('Location: index.php?page=notifications');
    exit;
}

$stats = [
    'new_leads' => 0,
    'unread_inquiries' => 0,
    'security_events_24h' => 0,
];
$statsStmt = $pdo->query("SELECT notification_key, source_value FROM admin_notifications");
foreach ($statsStmt->fetchAll() as $row) {
    $k = (string)$row['notification_key'];
    $v = (int)($row['source_value'] ?? 0);
    if ($k === 'new_leads') $stats['new_leads'] = $v;
    if ($k === 'unread_inquiries') $stats['unread_inquiries'] = $v;
    if ($k === 'security_events_24h') $stats['security_events_24h'] = $v;
}

$notifStmt = $pdo->prepare("SELECT n.id, n.category, n.severity, n.title, n.message, n.target_url, n.updated_at,
        COALESCE(r.is_read, 0) AS is_read, COALESCE(r.is_acknowledged, 0) AS is_acknowledged,
        r.read_at, r.acknowledged_at
    FROM admin_notifications n
    LEFT JOIN admin_notification_reads r
      ON r.notification_id = n.id AND r.admin_id = ?
    WHERE n.is_active = 1
    ORDER BY n.sort_weight ASC, n.updated_at DESC");
$notifStmt->execute([$adminId]);
$notifications = $notifStmt->fetchAll();

$unreadCount = 0;
foreach ($notifications as $n) {
    if ((int)$n['is_read'] === 0) {
        $unreadCount++;
    }
}

$logStmt = $pdo->prepare("SELECT n.title, n.category, r.is_read, r.is_acknowledged, r.read_at, r.acknowledged_at
    FROM admin_notification_reads r
    INNER JOIN admin_notifications n ON n.id = r.notification_id
    WHERE r.admin_id = ?
    ORDER BY COALESCE(r.acknowledged_at, r.read_at) DESC
    LIMIT 30");
$logStmt->execute([$adminId]);
$readLogs = $logStmt->fetchAll();
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Unified Notifications</h3>
        <div class="d-flex gap-2">
            <form method="get" class="d-flex gap-2">
                <input type="hidden" name="page" value="notifications">
                <select name="refresh" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="30" <?= $refreshSeconds === 30 ? 'selected' : '' ?>>Auto-refresh 30s</option>
                    <option value="60" <?= $refreshSeconds === 60 ? 'selected' : '' ?>>Auto-refresh 60s</option>
                </select>
            </form>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="notify_action" value="mark_all_read">
                <button type="submit" class="btn btn-outline-secondary btn-sm">Mark all read</button>
            </form>
            <span class="badge bg-danger-subtle text-danger-emphasis border">Unread: <?= $unreadCount ?></span>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-container">
            <div class="modern-card bg-light-blue"><div class="stat-text"><h2><?= $stats['new_leads'] ?></h2><p>New Leads</p></div></div>
            <div class="modern-card bg-light-orange"><div class="stat-text"><h2><?= $stats['unread_inquiries'] ?></h2><p>Unread Inquiries</p></div></div>
            <div class="modern-card bg-light-purple"><div class="stat-text"><h2><?= $stats['security_events_24h'] ?></h2><p>Security Events (24h)</p></div></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Live Queue</h3></div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
            <tr>
                <th>Type</th>
                <th>Severity</th>
                <th>Message</th>
                <th>Updated</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$notifications): ?>
                <tr><td colspan="6" class="text-center">No active notifications.</td></tr>
            <?php else: foreach ($notifications as $n): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$n['title']) ?></td>
                    <td><span class="badge <?= $n['severity'] === 'critical' ? 'text-bg-danger' : ($n['severity'] === 'warning' ? 'text-bg-warning' : 'text-bg-info') ?>"><?= htmlspecialchars((string)$n['severity']) ?></span></td>
                    <td><?= htmlspecialchars((string)$n['message']) ?></td>
                    <td><?= htmlspecialchars((string)$n['updated_at']) ?></td>
                    <td>
                        <?php if ((int)$n['is_acknowledged'] === 1): ?>
                            <span class="badge text-bg-success">Acknowledged</span>
                        <?php elseif ((int)$n['is_read'] === 1): ?>
                            <span class="badge text-bg-secondary">Read</span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">Unread</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex gap-2 flex-wrap">
                            <?php if (!empty($n['target_url'])): ?>
                                <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars((string)$n['target_url']) ?>">Open</a>
                            <?php endif; ?>
                            <?php if ((int)$n['is_read'] === 0): ?>
                                <form method="post" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="notify_action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Mark Read</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="notify_action" value="mark_unread">
                                    <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Mark Unread</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" class="m-0">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="notify_action" value="acknowledge">
                                <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                <button type="submit" class="btn btn-outline-success btn-sm">Acknowledge</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">My Notification Log</h3></div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead><tr><th>Notification</th><th>Category</th><th>Read</th><th>Acknowledged</th></tr></thead>
            <tbody>
            <?php if (!$readLogs): ?>
                <tr><td colspan="4" class="text-center">No read/ack activity yet.</td></tr>
            <?php else: foreach ($readLogs as $log): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$log['title']) ?></td>
                    <td><?= htmlspecialchars((string)$log['category']) ?></td>
                    <td><?= htmlspecialchars((string)($log['read_at'] ?? '-')) ?></td>
                    <td><?= htmlspecialchars((string)($log['acknowledged_at'] ?? '-')) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
setTimeout(function () {
    window.location.reload();
}, <?= (int)$refreshSeconds * 1000 ?>);
</script>
