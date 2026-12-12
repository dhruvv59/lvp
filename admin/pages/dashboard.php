<?php
require_permission('dashboard.view');

$dashboardCsrf = csrf_token();
$showLeads = has_permission('leads.view');
$showInquiries = has_permission('inquiries.view');
$showContent = has_permission('blog.view');
$showSecurity = has_permission('system.logs.view');
$roleSlug = get_admin_role_slug();
$isMarketingPreset = ($roleSlug === 'blog_marketing');
$dashLayout = $isMarketingPreset ? 'marketing' : (is_super_admin() ? 'executive' : 'sales');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['dashboard_action'] ?? '') === 'add_lead_note') {
    require_csrf_token_from_post();
    if ($showLeads) {
        $qid = (int)($_POST['quote_request_id'] ?? 0);
        $note = trim((string)($_POST['lead_note'] ?? ''));
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        if ($qid > 0 && $note !== '' && $adminId > 0) {
            try {
                $pdo->prepare("INSERT INTO lead_notes (quote_request_id, admin_id, note) VALUES (?, ?, ?)")
                    ->execute([$qid, $adminId, $note]);
                ActivityLogger::log('lead_note_added', 'Dashboard', "Note added to lead #$qid", $qid, '');
            } catch (Throwable $e) {
                error_log('dashboard lead note: ' . $e->getMessage());
            }
        }
    }
    header('Location: index.php?page=dashboard');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['dashboard_action'] ?? '') === 'lead_quick_update') {
    require_csrf_token_from_post();
    if ($showLeads) {
        $qid = (int)($_POST['quote_request_id'] ?? 0);
        if ($qid > 0) {
            $assign = (int)($_POST['assigned_admin_id'] ?? 0);
            $st = (string)($_POST['quick_status'] ?? '');
            $cb = trim((string)($_POST['callback_at'] ?? ''));
            $fu = trim((string)($_POST['follow_up_at'] ?? ''));
            $allowedSt = ['New', 'Contacted', 'In Progress', 'Closed'];
            $parts = [];
            $par = [];
            if ($assign > 0) {
                $chk = $pdo->prepare("SELECT id FROM admins WHERE id = ? AND is_active = 1");
                $chk->execute([$assign]);
                if ($chk->fetch()) {
                    $parts[] = 'assigned_admin_id = ?';
                    $par[] = $assign;
                }
            }
            if ($st !== '' && in_array($st, $allowedSt, true)) {
                $parts[] = 'status = ?';
                $par[] = $st;
                $parts[] = 'last_status_at = NOW()';
                if (in_array($st, ['Contacted', 'In Progress', 'Closed'], true)) {
                    $parts[] = 'last_contacted_at = NOW()';
                }
            }
            if ($cb !== '') {
                $ts = strtotime($cb);
                if ($ts !== false) {
                    $parts[] = 'callback_at = ?';
                    $par[] = date('Y-m-d H:i:s', $ts);
                }
            }
            if ($fu !== '') {
                $ts2 = strtotime($fu);
                if ($ts2 !== false) {
                    $parts[] = 'follow_up_at = ?';
                    $par[] = date('Y-m-d H:i:s', $ts2);
                }
            }
            $pri = (int)($_POST['quick_priority'] ?? -999);
            if ($pri >= 0 && $pri <= 3) {
                $parts[] = 'priority = ?';
                $par[] = $pri;
            }
            if ($parts) {
                $par[] = $qid;
                $sql = 'UPDATE quote_requests SET ' . implode(', ', $parts) . ' WHERE id = ?';
                try {
                    $pdo->prepare($sql)->execute($par);
                    ActivityLogger::log('dashboard_lead_quick_update', 'Dashboard', "Quick update lead #$qid", $qid, '');
                } catch (Throwable $e) {
                    error_log('dashboard quick update: ' . $e->getMessage());
                }
            }
        }
    }
    header('Location: index.php?page=dashboard');
    exit;
}

$published_blogs = $draft_blogs = $total_views = $views_today = 0;
try {
    $published_blogs = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published'")->fetchColumn();
    $draft_blogs = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Draft'")->fetchColumn();
    $total_views = (int)$pdo->query("SELECT COUNT(*) FROM blog_views")->fetchColumn();
    $views_today = (int)$pdo->query("SELECT COUNT(*) FROM blog_views WHERE DATE(viewed_at) = CURDATE()")->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard blog stats: ' . $e->getMessage());
}

$failedLogins24h = 0;
$securityEvents24h = 0;
$suspiciousActivity24h = 0;
$blockedIpCount24h = 0;
$bulkOps24h = 0;
$exportCount24h = 0;
$bulkDeleteCount24h = 0;
$anomalyExportBurst = false;
$anomalyBulkDeleteBurst = false;
$lockoutIps = [];
if ($showSecurity) {
    try {
        $failedLogins24h = (int)$pdo->query("SELECT COUNT(*) FROM admin_login_history WHERE login_time >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND status <> 'Success'")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $pdo->query("SELECT 1 FROM auth_security_events LIMIT 1");
        $securityEvents24h = (int)$pdo->query("SELECT COUNT(*) FROM auth_security_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $suspiciousActivity24h = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action IN ('permission_denied','csrf_failed')")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $blockedIpCount24h = (int)$pdo->query("SELECT COUNT(*) FROM blocked_ips WHERE blocked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $bulkOps24h = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            AND (action LIKE 'bulk_%' OR action IN ('leads_bulk_assign','leads_bulk_priority','leads_csv_export','lead_merge'))")->fetchColumn();
        $exportCount24h = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action = 'leads_csv_export'")->fetchColumn();
        $bulkDeleteCount24h = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action IN ('bulk_blog_deleted','blog_post_deleted','blog_deleted')")->fetchColumn();
    } catch (Throwable $e) {
    }
    $anomalyExportBurst = $exportCount24h >= 5;
    $anomalyBulkDeleteBurst = $bulkDeleteCount24h >= 8;
    try {
        $pdo->query("SELECT 1 FROM auth_login_attempts LIMIT 1");
        $lockoutIps = $pdo->query("SELECT ip_address, COUNT(*) AS c FROM auth_login_attempts WHERE is_success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) GROUP BY ip_address HAVING c >= 10 ORDER BY c DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $lockoutIps = [];
    }
}

$authHealth = 'low';
if ($failedLogins24h >= 10 || $securityEvents24h >= 15) {
    $authHealth = 'high';
} elseif ($failedLogins24h >= 3 || $securityEvents24h >= 5 || $suspiciousActivity24h >= 5 || $bulkOps24h >= 10 || $anomalyExportBurst || $anomalyBulkDeleteBurst) {
    $authHealth = 'medium';
}

$roleLabel = $roleSlug === 'super_admin' ? 'Super Admin' : ($roleSlug === 'blog_marketing' ? 'Marketing' : 'Team');
?>

<div class="dashboard-preset-wrap dashboard-preset-<?= htmlspecialchars($dashLayout) ?>">

<?php if ($showSecurity): ?>
<div class="alert alert-light border mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <strong>Security strip (24h)</strong>
        <span class="text-muted ms-2">Failed logins: <?= (int)$failedLogins24h ?></span>
        <span class="text-muted ms-2">Auth events: <?= (int)$securityEvents24h ?></span>
        <span class="text-muted ms-2">Suspicious actions: <?= (int)$suspiciousActivity24h ?></span>
        <span class="text-muted ms-2">IPs blocked: <?= (int)$blockedIpCount24h ?></span>
        <span class="text-muted ms-2">Bulk / export ops: <?= (int)$bulkOps24h ?></span>
        <span class="text-muted ms-2">CSV exports: <?= (int)$exportCount24h ?></span>
        <?php if ($anomalyExportBurst): ?>
            <span class="badge text-bg-danger ms-1">Export burst (≥5)</span>
        <?php endif; ?>
        <?php if ($anomalyBulkDeleteBurst): ?>
            <span class="badge text-bg-warning ms-1">Bulk delete spike</span>
        <?php endif; ?>
        <?php if ($lockoutIps): ?>
            <span class="badge text-bg-secondary ms-1" title="IPs with ≥10 failed auth attempts">Lockout IPs: <?= count($lockoutIps) ?></span>
        <?php endif; ?>
    </div>
    <div>
        <span class="badge <?= $authHealth === 'high' ? 'text-bg-danger' : ($authHealth === 'medium' ? 'text-bg-warning' : 'text-bg-success') ?>">Risk: <?= htmlspecialchars($authHealth) ?></span>
        <a href="index.php?page=auth-security" class="btn btn-sm btn-outline-secondary ms-2">Auth Security</a>
        <a href="index.php?page=visitor-analytics" class="btn btn-sm btn-outline-secondary ms-1">Block IPs</a>
    </div>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div id="dash-anomaly-badges">
        <span class="badge bg-light text-secondary border">Role: <?= htmlspecialchars($roleLabel) ?></span>
        <span id="dash-badge-visit" class="badge text-bg-warning ms-1 d-none"></span>
        <span id="dash-badge-lead" class="badge text-bg-info ms-1 d-none"></span>
    </div>
    <div class="text-muted small" id="dash-forecast-note"></div>
</div>

<div class="card border-secondary mb-4 shadow-sm" id="dashboard-team-guide">
    <div class="card-header bg-light py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <i class="fa-solid fa-book-open text-secondary me-2" aria-hidden="true"></i>
            <strong>How this dashboard works</strong>
            <span class="text-muted small ms-1">— what updates automatically, what you do here</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#dashboardHelpPanel" aria-expanded="false" aria-controls="dashboardHelpPanel">
            Show / hide guide
        </button>
    </div>
    <div class="collapse" id="dashboardHelpPanel">
        <div class="card-body small text-body-secondary">
            <p class="mb-3"><strong>Legend:</strong> <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> = numbers refresh from the database (no button). <span class="badge bg-primary-subtle text-primary-emphasis border">You</span> = you change data via forms / Leads page. CRM blocks below may load a second after the page opens (lazy load + short cache).</p>
            <div class="row g-3">
                <div class="col-lg-6">
                    <h6 class="text-dark fw-semibold mb-2">Security strip (24h)</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Failed logins / Auth events / Suspicious actions</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> from login and activity tables. High counts → check <a href="index.php?page=auth-security">Auth Security</a>.</li>
                        <li><strong>IPs blocked</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> count of blocks recorded today (visitor blocking flow).</li>
                        <li><strong>Bulk / export / CSV exports</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> from admin activity log. Badges warn on unusual bursts (e.g. many exports).</li>
                        <li><strong>Risk</strong> — simple rule-based label (low / medium / high), not a full SIEM.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Role &amp; badges</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Role</strong> — your permission preset (what widgets you’re allowed to see).</li>
                        <li><strong>Visit / lead anomaly badges</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> when traffic or lead volume is far above normal vs site settings.</li>
                        <li><strong>Forecast note</strong> — short text from the same metrics API (trend hint).</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Quick stats line</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>7-day avg new leads/day</strong> (next to Role badges) — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> short text from the metrics API.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">CRM cards (second row)</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>New leads today</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> count of <code>quote_requests</code> created today; includes a test form link when zero.</li>
                        <li><strong>Needs action today</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> open leads with callback or follow-up date ≤ today.</li>
                        <li><strong>Overdue follow-ups</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> follow-up datetime in the past and not closed.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Lead funnel &amp; source performance</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Funnel</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> status breakdown on <code>quote_requests</code>.</li>
                        <li><strong>Source performance</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> counts by lead source and related inquiry tables (website vs contact vs product forms).</li>
                    </ul>
                </div>
                <div class="col-lg-6">
                    <h6 class="text-dark fw-semibold mb-2">Stage aging</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Stage aging</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> how long leads sit in each status; shows oldest examples. Use to see stuck pipeline.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Data hygiene</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>At-risk / duplicates / completeness / disposable / weak phone</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> quality signals from lead data rules. <span class="badge bg-primary-subtle text-primary-emphasis border">You</span> merge or clean leads where prompted.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Quick note &amp; Lead quick actions</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Quick note</strong> — <span class="badge bg-primary-subtle text-primary-emphasis border">You</span> add internal notes to a selected lead (saved to <code>lead_notes</code>).</li>
                        <li><strong>Assign, status, priority, callback, follow-up</strong> — <span class="badge bg-primary-subtle text-primary-emphasis border">You</span> update the lead row; saves to DB and can touch SLA timers.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Playbook</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Playbook</strong> — static checklist text (best practice reminders), not wired to automation.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Weekly cohort</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Cohort table</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> quotes created per calendar week vs how many reached <em>Closed</em> that week.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Lead arrivals heatmap</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Heatmap</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> when new leads arrived (day of week × hour) over the last 30 days. Helps schedule staff coverage.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Traffic &amp; Leads chart + Recent activity</h6>
                    <ul class="mb-3 ps-3">
                        <li><strong>Chart</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> visitor tracking vs new leads over time (loaded with the metrics API).</li>
                        <li><strong>Recent activity</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> mixed feed (quotes, contacts, blog actions) from the activity logger.</li>
                    </ul>
                    <h6 class="text-dark fw-semibold mb-2">Top pages (30d)</h6>
                    <ul class="mb-0 ps-3">
                        <li><strong>Top pages</strong> — <span class="badge bg-success-subtle text-success-emphasis border">Auto</span> most-hit paths from visitor tracking. Use for content/marketing focus.</li>
                        <li><strong>Content metrics</strong> (if visible) — blog publish counts and view counters from blog tables.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($showContent && !$showLeads): ?>
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="alert alert-info mb-0">Content-focused dashboard — CRM widgets load for permitted roles.</div>
    </div>
</div>
<?php endif; ?>

<?php if ($showLeads): ?>
<div id="dash-lazy-crm" class="mb-2">
    <div class="dash-skeleton-block dash-skeleton-pulse rounded-4 border-0 shadow-sm mb-3">
        <div class="p-5 text-center text-muted">Loading CRM widgets…</div>
    </div>
</div>
<?php endif; ?>

<div id="dash-lazy-traffic" class="mb-2">
    <div class="dash-skeleton-block dash-skeleton-pulse rounded-4 border mb-3">
        <div class="p-5 text-center text-muted">Loading traffic &amp; activity…</div>
    </div>
</div>

<div id="dash-lazy-top-pages" class="mb-2"></div>

<?php if ($showContent): ?>
<h4 class="fw-bold mt-4 mb-3">Content metrics</h4>
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="stat-card modern-card bg-white h-100">
            <div class="stat-text">
                <h2 id="stat-published-blogs"><?= number_format($published_blogs) ?></h2>
                <p>Published posts</p>
            </div>
            <div class="stat-icon-circled blue"><i class="fa-solid fa-newspaper"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card modern-card bg-white h-100">
            <div class="stat-text">
                <h2 id="stat-total-views"><?= number_format($total_views) ?></h2>
                <p>Total views</p>
            </div>
            <div class="stat-icon-circled purple"><i class="fa-solid fa-eye"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card modern-card bg-white h-100">
            <div class="stat-text">
                <h2 id="stat-views-today"><?= number_format($views_today) ?></h2>
                <p>Views today</p>
            </div>
            <div class="stat-icon-circled orange"><i class="fa-solid fa-calendar-day"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card modern-card bg-white h-100">
            <div class="stat-text">
                <h2>SEO</h2>
                <p><a href="index.php?page=seo-audit" class="text-primary text-decoration-none fw-bold">Run SEO audit <i class="fa-solid fa-arrow-right ms-1"></i></a></p>
            </div>
            <div class="stat-icon-circled text-success"><i class="fa-solid fa-magnifying-glass-chart"></i></div>
        </div>
    </div>
</div>
<?php endif; ?>

</div><!-- .dashboard-preset-wrap -->

<?php
$lvpAdminScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$lvpDashMetricsUrl = rtrim(dirname($lvpAdminScript), '/') . '/api/dashboard-metrics.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.__lvpCharts = window.__lvpCharts || { overview: null, cohort: null };
    var LVP_DASH_METRICS_URL = <?= json_encode($lvpDashMetricsUrl) ?>;

    function lvpShowDashboardLoadError(message) {
        var html = '<div class="alert alert-warning border mb-0"><strong>Dashboard data did not load.</strong> ' +
            (message || 'Open DevTools → Network, open <code>dashboard-metrics.php</code>, and check the response (404, 500, or PHP warning before JSON).') +
            '</div>';
        var crm = document.getElementById('dash-lazy-crm');
        var tr = document.getElementById('dash-lazy-traffic');
        if (crm && crm.querySelector('.dash-skeleton-block')) {
            crm.innerHTML = html;
        }
        if (tr && tr.querySelector('.dash-skeleton-block')) {
            tr.innerHTML = html;
        }
    }

    function destroyChart(ch) {
        if (ch && typeof ch.destroy === 'function') {
            try { ch.destroy(); } catch (e) {}
        }
    }

    function applyAnomaliesAndForecast(data) {
        const fn = document.getElementById('dash-forecast-note');
        if (fn && data.forecastNote) fn.textContent = data.forecastNote;
        const bv = document.getElementById('dash-badge-visit');
        const bl = document.getElementById('dash-badge-lead');
        if (bv) {
            if (data.visitAnomaly && data.visitAnomaly.active) {
                bv.textContent = data.visitAnomaly.message;
                bv.classList.remove('d-none');
            } else { bv.classList.add('d-none'); }
        }
        if (bl) {
            if (data.leadAnomaly && data.leadAnomaly.active) {
                bl.textContent = data.leadAnomaly.message;
                bl.classList.remove('d-none');
            } else { bl.classList.add('d-none'); }
        }
    }

    function initOverviewChart(chart) {
        const chartCanvas = document.getElementById('overviewChart');
        if (!chartCanvas || typeof Chart === 'undefined' || !chart) return;
        destroyChart(window.__lvpCharts.overview);
        const ctx = chartCanvas.getContext('2d');
        const isDark = document.body.classList.contains('dark-mode');
        const textColor = isDark ? '#94a3b8' : '#64748b';
        const gridColor = isDark ? '#334155' : '#e2e8f0';
        window.__lvpCharts.overview = new Chart(ctx, {
            type: 'line',
            data: {
                labels: chart.labels,
                datasets: [
                    {
                        label: 'Website visitors',
                        data: chart.visitsExtended,
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.08)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0,
                        yAxisID: 'y',
                        spanGaps: false
                    },
                    {
                        label: 'New leads',
                        data: chart.leadsExtended,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.08)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0,
                        yAxisID: 'y1',
                        spanGaps: false
                    },
                    {
                        label: 'Lead forecast (7d avg)',
                        data: chart.forecastOnly,
                        borderColor: '#059669',
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        borderDash: [6, 4],
                        fill: false,
                        tension: 0.35,
                        pointRadius: 0,
                        yAxisID: 'y1',
                        spanGaps: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top', labels: { color: textColor, usePointStyle: true, boxWidth: 8 } },
                    tooltip: { mode: 'index', intersect: false }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: textColor, maxTicksLimit: 10 } },
                    y: {
                        type: 'linear', position: 'left',
                        title: { display: true, text: 'Visitors', color: textColor },
                        grid: { color: gridColor },
                        ticks: { color: textColor, precision: 0 }
                    },
                    y1: {
                        type: 'linear', position: 'right',
                        title: { display: true, text: 'Leads', color: textColor },
                        grid: { drawOnChartArea: false },
                        ticks: { color: textColor, precision: 0 }
                    }
                },
                interaction: { mode: 'nearest', axis: 'x', intersect: false }
            }
        });
    }

    function initCohortChart(cohort) {
        const cohortCanvas = document.getElementById('cohortChart');
        if (!cohortCanvas || typeof Chart === 'undefined' || !cohort || !cohort.labels || !cohort.labels.length) return;
        destroyChart(window.__lvpCharts.cohort);
        const cctx = cohortCanvas.getContext('2d');
        const isDarkC = document.body.classList.contains('dark-mode');
        const textC = isDarkC ? '#94a3b8' : '#64748b';
        window.__lvpCharts.cohort = new Chart(cctx, {
            type: 'bar',
            data: {
                labels: cohort.labels,
                datasets: [
                    { label: 'New quotes', data: cohort.quotes, backgroundColor: 'rgba(59, 130, 246, 0.55)', borderRadius: 4 },
                    { label: 'Closed (same week)', data: cohort.closed, backgroundColor: 'rgba(16, 185, 129, 0.55)', borderRadius: 4 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: textC, boxWidth: 10 } } },
                scales: {
                    x: { ticks: { color: textC, maxRotation: 45, minRotation: 0 } },
                    y: { beginAtZero: true, ticks: { color: textC, precision: 0 } }
                }
            }
        });
    }

    fetch(LVP_DASH_METRICS_URL, {
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
        .then(function (r) {
            return r.text().then(function (text) {
                var data = null;
                try {
                    data = text ? JSON.parse(text) : null;
                } catch (e) {
                    console.error('dashboard-metrics: response is not JSON', r.status, text.substring(0, 400));
                    return { success: false, _badJson: true, _httpStatus: r.status };
                }
                if (!r.ok) {
                    return data && typeof data === 'object' ? data : { success: false, error: 'HTTP ' + r.status };
                }
                return data;
            });
        })
        .then(function (data) {
            if (!data) {
                lvpShowDashboardLoadError('Empty response from server.');
                return;
            }
            if (data._badJson) {
                lvpShowDashboardLoadError('Server returned HTML or invalid JSON (often a PHP error or wrong URL). Status: ' + (data._httpStatus || '?'));
                return;
            }
            if (data.error === 'auth_required' || data.error === 'session_timeout') {
                window.location.href = 'login.php' + (data.error === 'session_timeout' ? '?timeout=1' : '');
                return;
            }
            if (!data.success) {
                lvpShowDashboardLoadError(data.error ? String(data.error) : 'API reported failure.');
                return;
            }
            try {
                applyAnomaliesAndForecast(data);
                if (data.blogStats) {
                    const u = function (id, v) {
                        const el = document.getElementById(id);
                        if (el) el.textContent = String(v);
                    };
                    u('stat-published-blogs', data.blogStats.published_blogs);
                    u('stat-total-views', data.blogStats.total_views);
                    u('stat-views-today', data.blogStats.views_today);
                }
                const fr = data.fragments || {};
                const crmMount = document.getElementById('dash-lazy-crm');
                if (crmMount && <?= $showLeads ? 'true' : 'false' ?>) {
                    crmMount.innerHTML = [
                        fr.kpi2, fr.funnel_source, fr.sla, fr.stage_hygiene, fr.playbook, fr.cohort, fr.heatmap
                    ].join('');
                }
                const trafficMount = document.getElementById('dash-lazy-traffic');
                if (trafficMount && fr.traffic_shell) {
                    trafficMount.innerHTML = fr.traffic_shell;
                    const actEl = document.getElementById('recent-activity-body');
                    if (actEl && fr.activity) actEl.innerHTML = fr.activity;
                }
                const topMount = document.getElementById('dash-lazy-top-pages');
                if (topMount && fr.top_pages) topMount.innerHTML = fr.top_pages;

                initOverviewChart(data.chart);
                initCohortChart(data.cohort);
            } catch (e) {
                console.error('dashboard render', e);
                lvpShowDashboardLoadError('JavaScript error while rendering: ' + (e && e.message ? e.message : String(e)));
            }
        })
        .catch(function (err) {
            console.error('dashboard-metrics fetch', err);
            lvpShowDashboardLoadError('Network error — request did not complete.');
        });

    const recentActivityBodyEl = function () { return document.getElementById('recent-activity-body'); };

    setInterval(fetchRealTimeData, 10000);

    function fetchRealTimeData() {
        fetch('api/heartbeat.php', { method: 'GET', credentials: 'same-origin' })
            .then((response) => response.ok ? response.json() : null)
            .then((data) => {
                if (!data) return;
                if (data.logged_in === false) {
                    window.location.href = 'login.php';
                    return;
                }
                if (data.stats) {
                    const u = function (id, v) {
                        const el = document.getElementById(id);
                        if (el) el.textContent = String(v ?? '');
                    };
                    u('stat-published-blogs', data.stats.published_blogs);
                    u('stat-total-views', data.stats.total_views);
                    u('stat-views-today', data.stats.views_today);
                }
                if (Array.isArray(data.recent_activities)) {
                    const el = recentActivityBodyEl();
                    if (!el) return;
                    if (!data.recent_activities.length) {
                        el.innerHTML = '<p class="text-muted text-center my-4">No recent activity.</p>';
                        return;
                    }
                    const timelineItems = data.recent_activities.map((act) => {
                        const icon = escapeHtml(act.icon || 'fa-clock');
                        const iconColor = escapeHtml(act.icon_color || 'text-secondary');
                        const text = escapeHtml(act.text || 'Activity');
                        const type = escapeHtml(act.type || 'General');
                        const formattedTime = escapeHtml(act.formatted_time || '');
                        return `<div class="mb-4" style="position: relative; z-index: 2;">
                <div class="bg-white rounded-circle border border-2 ${iconColor} d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; position: absolute; left: -1.8rem; top: 0;">
                    <i class="fa-solid ${icon} small"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark" style="font-size: 0.95rem;">${text}</div>
                    <div class="d-flex justify-content-between mt-1">
                        <span class="badge bg-light text-secondary border fw-normal" style="font-size: 0.70rem;">${type}</span>
                        <span class="text-muted" style="font-size: 0.8rem;">${formattedTime}</span>
                    </div>
                </div>
            </div>`;
                    }).join('');
                    el.innerHTML = `<div class="timeline dash-activity-timeline" style="position: relative; padding-left: 1.5rem;">
            <div style="position: absolute; left: 0.5rem; top: 0; bottom: 0; width: 2px; background: #e2e8f0; z-index: 1;"></div>
            ${timelineItems}
        </div>`;
                }
            })
            .catch(() => {});
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
});
</script>
