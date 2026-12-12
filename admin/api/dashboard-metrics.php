<?php
declare(strict_types=1);

// Swallow accidental output from includes (warnings, trailing whitespace in legacy files) so the body stays pure JSON.
ob_start();

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/dashboard_data.php';
require_once __DIR__ . '/../includes/dashboard_fragments.php';

checkLogin();
require_permission('dashboard.view', true);

header('Content-Type: application/json; charset=utf-8');

$ttl = 10;
$cacheDir = sys_get_temp_dir();
$permKey = sha1(
    (string)($_SESSION['admin_id'] ?? '0')
    . '|' . (has_permission('leads.view') ? '1' : '0')
    . '|' . (has_permission('inquiries.view') ? '1' : '0')
    . '|' . (has_permission('system.logs.view') ? '1' : '0')
);
$cacheFile = $cacheDir . '/lvp_dash_full_' . $permKey . '.json';

if (is_readable($cacheFile) && (time() - (int)@filemtime($cacheFile)) < $ttl) {
    $cached = file_get_contents($cacheFile);
    if ($cached !== false) {
        ob_end_clean();
        echo $cached;
        exit;
    }
}

$slaCritH = max(25, (int)get_site_setting($pdo, 'dashboard_sla_crit_hours', '48'));
$anomalyPct = max(50, (int)get_site_setting($pdo, 'dashboard_anomaly_visit_pct', '200'));
$anomalyLeadPct = max(50, (int)get_site_setting($pdo, 'dashboard_anomaly_lead_pct', '200'));

$ctx = [
    'showLeads' => has_permission('leads.view'),
    'showInquiries' => has_permission('inquiries.view'),
    'showContent' => has_permission('blog.view'),
    'showSecurity' => has_permission('system.logs.view'),
    'slaCritH' => $slaCritH,
    'anomalyPct' => $anomalyPct,
    'anomalyLeadPct' => $anomalyLeadPct,
];

$roleSlug = get_admin_role_slug();
$dashLayout = ($roleSlug === 'blog_marketing') ? 'marketing' : (is_super_admin() ? 'executive' : 'sales');

try {
    $d = lvp_dashboard_fetch_payload($pdo, $ctx);
    $fragments = lvp_dashboard_fragments_html($d, csrf_token(), $dashLayout);
    $fragments['traffic_shell'] = lvp_dashboard_traffic_shell_fragment($dashLayout);

    $payload = [
        'success' => true,
        'cached' => false,
        'generated_at' => date('c'),
        'dashLayout' => $dashLayout,
        'forecastNote' => $d['forecastNote'],
        'visitAnomaly' => $d['visitAnomaly'],
        'leadAnomaly' => $d['leadAnomaly'],
        'blogStats' => [
            'published_blogs' => $d['published_blogs'],
            'draft_blogs' => $d['draft_blogs'],
            'total_views' => $d['total_views'],
            'views_today' => $d['views_today'],
        ],
        'chart' => [
            'labels' => $d['chartLabels'],
            'visitsExtended' => $d['visitsExtended'],
            'leadsExtended' => $d['leadsExtended'],
            'forecastOnly' => $d['forecastOnly'],
        ],
        'cohort' => [
            'labels' => $d['cohortLabels'],
            'quotes' => $d['cohortQuotes'],
            'closed' => $d['cohortClosed'],
        ],
        'fragments' => $fragments,
        'security' => $d['security'],
    ];

    $jsonFlags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $out = json_encode($payload, $jsonFlags);
    if ($out !== false) {
        @file_put_contents($cacheFile, $out, LOCK_EX);
    }
    ob_end_clean();
    echo $out !== false ? $out : '{"success":false}';
} catch (Throwable $e) {
    ob_end_clean();
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
