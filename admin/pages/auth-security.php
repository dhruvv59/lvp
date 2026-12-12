<?php
/**
 * Auth security dashboard: shows rate-limit and brute-force signals.
 */
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_login_attempts (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        email VARCHAR(255) NOT NULL DEFAULT '',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        action_type VARCHAR(40) NOT NULL DEFAULT '',
        is_success TINYINT(1) NOT NULL DEFAULT 0,
        reason VARCHAR(120) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_email_action_created (email, action_type, created_at),
        INDEX idx_ip_action_created (ip_address, action_type, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_security_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        event_type VARCHAR(50) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        details TEXT DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_event_type (event_type),
        INDEX idx_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    echo "<div class='card'><div class='card-body p-4'>Unable to initialize auth security tables.</div></div>";
    return;
}

$windowHours = max(1, min(72, (int)($_GET['hours'] ?? 24)));

$kpiStmt = $pdo->prepare("SELECT
    COUNT(*) AS total_attempts,
    SUM(CASE WHEN is_success = 1 THEN 1 ELSE 0 END) AS success_attempts,
    SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) AS failed_attempts,
    COUNT(DISTINCT ip_address) AS unique_ips,
    COUNT(DISTINCT CASE WHEN is_success = 0 THEN ip_address END) AS failed_ips
    FROM auth_login_attempts
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)");
$kpiStmt->execute([$windowHours]);
$kpi = $kpiStmt->fetch() ?: [];

$topIpStmt = $pdo->prepare("SELECT ip_address, COUNT(*) AS failed_count
    FROM auth_login_attempts
    WHERE is_success = 0
      AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
    GROUP BY ip_address
    ORDER BY failed_count DESC
    LIMIT 10");
$topIpStmt->execute([$windowHours]);
$topFailedIps = $topIpStmt->fetchAll();

$topEmailStmt = $pdo->prepare("SELECT email, COUNT(*) AS failed_count
    FROM auth_login_attempts
    WHERE is_success = 0
      AND email <> ''
      AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
    GROUP BY email
    ORDER BY failed_count DESC
    LIMIT 10");
$topEmailStmt->execute([$windowHours]);
$topFailedEmails = $topEmailStmt->fetchAll();

$eventsStmt = $pdo->prepare("SELECT created_at, event_type, email, ip_address, details
    FROM auth_security_events
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
    ORDER BY id DESC
    LIMIT 50");
$eventsStmt->execute([$windowHours]);
$events = $eventsStmt->fetchAll();

$lockoutCandidates = [];
try {
    $lc = $pdo->prepare("SELECT ip_address, COUNT(*) AS failed_count
        FROM auth_login_attempts
        WHERE is_success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
        GROUP BY ip_address
        HAVING COUNT(*) >= 15
        ORDER BY failed_count DESC
        LIMIT 20");
    $lc->execute([$windowHours]);
    $lockoutCandidates = $lc->fetchAll();
} catch (Throwable $e) {
    $lockoutCandidates = [];
}
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Auth Security Monitor</h3>
        <form method="get" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="page" value="auth-security">
            <select name="hours" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="6" <?= $windowHours === 6 ? 'selected' : '' ?>>Last 6 hours</option>
                <option value="24" <?= $windowHours === 24 ? 'selected' : '' ?>>Last 24 hours</option>
                <option value="48" <?= $windowHours === 48 ? 'selected' : '' ?>>Last 48 hours</option>
                <option value="72" <?= $windowHours === 72 ? 'selected' : '' ?>>Last 72 hours</option>
            </select>
        </form>
    </div>
    <div class="card-body">
        <div class="grid-container">
            <div class="modern-card bg-light-blue">
                <div class="stat-text">
                    <h2><?= (int)($kpi['total_attempts'] ?? 0) ?></h2>
                    <p>Total auth attempts</p>
                </div>
            </div>
            <div class="modern-card bg-light-mint">
                <div class="stat-text">
                    <h2><?= (int)($kpi['success_attempts'] ?? 0) ?></h2>
                    <p>Successful auth</p>
                </div>
            </div>
            <div class="modern-card bg-light-orange">
                <div class="stat-text">
                    <h2><?= (int)($kpi['failed_attempts'] ?? 0) ?></h2>
                    <p>Failed auth</p>
                </div>
            </div>
            <div class="modern-card bg-light-purple">
                <div class="stat-text">
                    <h2><?= (int)($kpi['failed_ips'] ?? 0) ?></h2>
                    <p>Suspicious IPs</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Top Failed IPs</h3></div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
            <tr><th>IP Address</th><th>Failed Attempts</th></tr>
            </thead>
            <tbody>
            <?php if (!$topFailedIps): ?>
                <tr><td colspan="2" class="text-center">No failed IP activity in this range.</td></tr>
            <?php else: foreach ($topFailedIps as $row): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$row['ip_address']) ?></td>
                    <td><?= (int)$row['failed_count'] ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card border-warning">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h3 class="card-title mb-0">Lockout / IP ban candidates</h3>
        <a href="index.php?page=visitor-analytics" class="btn btn-sm btn-outline-danger">Open visitor analytics (block IP)</a>
    </div>
    <div class="card-body small text-muted mb-0 pb-2">IPs with ≥15 failed auth attempts in the selected window — review before blocking. Blocking is done in Visitor analytics (same <code>blocked_ips</code> table used by the public site).</div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
            <tr><th>IP Address</th><th>Failures</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php if (!$lockoutCandidates): ?>
                <tr><td colspan="3" class="text-center">No high-volume failure IPs in this range.</td></tr>
            <?php else: foreach ($lockoutCandidates as $row): ?>
                <tr>
                    <td><code><?= htmlspecialchars((string)$row['ip_address']) ?></code></td>
                    <td><strong><?= (int)$row['failed_count'] ?></strong></td>
                    <td><a class="btn btn-sm btn-outline-secondary" href="index.php?page=visitor-analytics">Review / block</a></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Top Failed Emails</h3></div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
            <tr><th>Email</th><th>Failed Attempts</th></tr>
            </thead>
            <tbody>
            <?php if (!$topFailedEmails): ?>
                <tr><td colspan="2" class="text-center">No failed email activity in this range.</td></tr>
            <?php else: foreach ($topFailedEmails as $row): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$row['email']) ?></td>
                    <td><?= (int)$row['failed_count'] ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Recent Security Events</h3></div>
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
            <tr>
                <th>Time</th>
                <th>Event</th>
                <th>Email</th>
                <th>IP</th>
                <th>Details</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$events): ?>
                <tr><td colspan="5" class="text-center">No security events in this range.</td></tr>
            <?php else: foreach ($events as $event): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$event['created_at']) ?></td>
                    <td><?= htmlspecialchars((string)$event['event_type']) ?></td>
                    <td><?= htmlspecialchars((string)$event['email']) ?></td>
                    <td><?= htmlspecialchars((string)$event['ip_address']) ?></td>
                    <td><?= htmlspecialchars((string)$event['details']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
