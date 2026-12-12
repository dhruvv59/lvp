<?php
/**
 * Leads Report — LVP Admin Panel
 *
 * Shows a senior-level unified leads count report across:
 *   - quote_requests     (Quote / Price form)
 *   - contact_inquiries  (Contact page)
 *   - product_queries    (Product popup)
 *
 * Time buckets: Today · This Week (Mon–Sun) · This Month · Last Month (for % trend)
 * Also shows a 30-day daily bar chart using Chart.js.
 *
 * Permission: leads_delivery.view  (same group as Leads Delivery)
 */

require_permission('leads_delivery.view');

// ─── Helper: safe query wrapper ───────────────────────────────────────────────
function lr_count(PDO $pdo, string $table, string $where, array $params = []): int {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function lr_table_exists(PDO $pdo, string $table): bool {
    try {
        return (bool)$pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// ─── Date Boundaries ─────────────────────────────────────────────────────────
$tz          = new DateTimeZone('Europe/Dublin');
$now         = new DateTime('now', $tz);

// Today
$todayStart  = (clone $now)->setTime(0, 0, 0)->format('Y-m-d H:i:s');
$todayEnd    = (clone $now)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

// This week (Mon → Sun)
$weekDay     = (int)$now->format('N');          // 1=Mon 7=Sun
$weekStart   = (clone $now)->modify('-' . ($weekDay - 1) . ' days')->setTime(0,0,0)->format('Y-m-d H:i:s');
$weekEnd     = (clone $now)->modify('+' . (7 - $weekDay) . ' days')->setTime(23,59,59)->format('Y-m-d H:i:s');

// This month
$monthStart  = (clone $now)->modify('first day of this month')->setTime(0,0,0)->format('Y-m-d H:i:s');
$monthEnd    = (clone $now)->modify('last day of this month')->setTime(23,59,59)->format('Y-m-d H:i:s');

// Last month (for trend comparison)
$lmStart     = (clone $now)->modify('first day of last month')->setTime(0,0,0)->format('Y-m-d H:i:s');
$lmEnd       = (clone $now)->modify('last day of last month')->setTime(23,59,59)->format('Y-m-d H:i:s');

// Last week (Mon → Sun), for trend
$lwStart     = (clone $now)->modify('-' . ($weekDay - 1 + 7) . ' days')->setTime(0,0,0)->format('Y-m-d H:i:s');
$lwEnd       = (clone $now)->modify('-' . ($weekDay) . ' days')->setTime(23,59,59)->format('Y-m-d H:i:s');

// Yesterday (for today trend)
$yesterdayStart = (clone $now)->modify('-1 day')->setTime(0,0,0)->format('Y-m-d H:i:s');
$yesterdayEnd   = (clone $now)->modify('-1 day')->setTime(23,59,59)->format('Y-m-d H:i:s');

// ─── Source Tables Config ─────────────────────────────────────────────────────
$sources = [
    'quote_requests'    => ['label' => 'Quote Requests',    'col' => 'created_at', 'icon' => 'fa-file-invoice',   'color' => 'orange'],
    'contact_inquiries' => ['label' => 'Contact Inquiries', 'col' => 'created_at', 'icon' => 'fa-envelope',       'color' => 'blue'],
    'product_queries'   => ['label' => 'Product Queries',   'col' => 'created_at', 'icon' => 'fa-box-open',       'color' => 'purple'],
];

// ─── Aggregate Counts ─────────────────────────────────────────────────────────
$stats = [];
$totals = ['today' => 0, 'week' => 0, 'month' => 0, 'last_month' => 0, 'last_week' => 0, 'yesterday' => 0];

foreach ($sources as $table => $meta) {
    if (!lr_table_exists($pdo, $table)) {
        $stats[$table] = ['today'=>0,'week'=>0,'month'=>0,'last_month'=>0,'last_week'=>0,'yesterday'=>0];
        continue;
    }
    $col = $meta['col'];
    $row = [
        'today'       => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$todayStart,     $todayEnd]),
        'yesterday'   => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$yesterdayStart, $yesterdayEnd]),
        'week'        => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$weekStart,      $weekEnd]),
        'last_week'   => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$lwStart,        $lwEnd]),
        'month'       => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$monthStart,     $monthEnd]),
        'last_month'  => lr_count($pdo, $table, "{$col} BETWEEN ? AND ?",  [$lmStart,        $lmEnd]),
    ];
    $stats[$table] = $row;
    foreach ($totals as $k => $_) {
        $totals[$k] += $row[$k];
    }
}

// ─── Trend % helper ──────────────────────────────────────────────────────────
function lr_trend(int $current, int $prev): array {
    if ($prev === 0) {
        return ['pct' => $current > 0 ? 100 : 0, 'dir' => $current > 0 ? 'up' : 'neutral'];
    }
    $pct = round((($current - $prev) / $prev) * 100);
    return ['pct' => abs($pct), 'dir' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'neutral')];
}

// ─── 30-day Daily Chart Data ──────────────────────────────────────────────────
// Cache table existence so we don't run SHOW TABLES 90 times inside the loop.
$hasQuoteTable   = lr_table_exists($pdo, 'quote_requests');
$hasContactTable = lr_table_exists($pdo, 'contact_inquiries');
$hasProductTable = lr_table_exists($pdo, 'product_queries');

$chartLabels = [];
$chartDataQuote   = [];
$chartDataContact = [];
$chartDataProduct = [];

for ($i = 29; $i >= 0; $i--) {
    // Clone $now before any mutation so each iteration is independent.
    $dayBase  = (clone $now)->modify("-{$i} days");
    $dayStart = (clone $dayBase)->setTime(0,  0,  0)->format('Y-m-d H:i:s');
    $dayEnd   = (clone $dayBase)->setTime(23, 59, 59)->format('Y-m-d H:i:s');
    $chartLabels[]      = $dayBase->format('d M');
    $chartDataQuote[]   = $hasQuoteTable   ? lr_count($pdo, 'quote_requests',    'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
    $chartDataContact[] = $hasContactTable ? lr_count($pdo, 'contact_inquiries', 'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
    $chartDataProduct[] = $hasProductTable ? lr_count($pdo, 'product_queries',   'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
}

$chartLabelsJson      = json_encode($chartLabels,      JSON_UNESCAPED_UNICODE);
$chartDataQuoteJson   = json_encode($chartDataQuote,   JSON_UNESCAPED_UNICODE);
$chartDataContactJson = json_encode($chartDataContact, JSON_UNESCAPED_UNICODE);
$chartDataProductJson = json_encode($chartDataProduct, JSON_UNESCAPED_UNICODE);

// ─── Trend data for KPI cards ─────────────────────────────────────────────────
$todayTrend  = lr_trend($totals['today'],  $totals['yesterday']);
$weekTrend   = lr_trend($totals['week'],   $totals['last_week']);
$monthTrend  = lr_trend($totals['month'],  $totals['last_month']);

// Current month name & last month name
$thisMonthName = $now->format('F Y');
$lastMonthName = (clone $now)->modify('last month')->format('F Y');
$thisWeekRange = (new DateTime($weekStart, $tz))->format('d M') . ' – ' . (new DateTime($weekEnd, $tz))->format('d M');

// ─── Custom Date Range Lookup ─────────────────────────────────────────────────
$customFrom    = trim((string)($_GET['cf'] ?? ''));
$customTo      = trim((string)($_GET['ct'] ?? ''));
$customSource  = trim((string)($_GET['cs'] ?? 'all'));
$customResults = null;   // null = not submitted yet
$customError   = '';
$customFromLabel = '';
$customToLabel   = '';

// Validate & run only when both dates are supplied
if ($customFrom !== '' && $customTo !== '') {
    // Validate date format YYYY-MM-DD
    $cfObj = DateTime::createFromFormat('Y-m-d', $customFrom, $tz);
    $ctObj = DateTime::createFromFormat('Y-m-d', $customTo,   $tz);

    if (!$cfObj || !$ctObj || $cfObj->format('Y-m-d') !== $customFrom || $ctObj->format('Y-m-d') !== $customTo) {
        $customError = 'Invalid date format. Please use the date pickers.';
    } elseif ($cfObj > $ctObj) {
        $customError = '"From" date cannot be after "To" date.';
    } else {
        $cfStart = (clone $cfObj)->setTime(0,  0,  0)->format('Y-m-d H:i:s');
        $ctEnd   = (clone $ctObj)->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        $customFromLabel = $cfObj->format('d M Y');
        $customToLabel   = $ctObj->format('d M Y');

        // Allowed source keys (whitelist)
        $allowedSources = ['all', 'quote_requests', 'contact_inquiries', 'product_queries'];
        if (!in_array($customSource, $allowedSources, true)) {
            $customSource = 'all';
        }

        $customResults = [];
        $customTotal   = 0;
        foreach ($sources as $tbl => $meta) {
            if ($customSource !== 'all' && $customSource !== $tbl) {
                continue; // skip sources not selected
            }
            $cnt = lr_table_exists($pdo, $tbl)
                ? lr_count($pdo, $tbl, 'created_at BETWEEN ? AND ?', [$cfStart, $ctEnd])
                : 0;
            $customResults[$tbl] = $cnt;
            $customTotal += $cnt;
        }
    }
}

// ─── Day-wise Detailed History Lookup ─────────────────────────────────────────
$isCustomActive = false;
$dayWiseRecords = [];
$dwDays = 10; // default

if ($customFrom !== '' && $customTo !== '' && !empty($cfObj) && !empty($ctObj) && $cfObj <= $ctObj && $customError === '') {
    $diffDays = (int)$cfObj->diff($ctObj)->days + 1;
    $dwDays = min($diffDays, 90); // limit to max 90 days to prevent browser/db lag
    $isCustomActive = true;

    for ($i = 0; $i < $dwDays; $i++) {
        $dayBase  = (clone $ctObj)->modify("-{$i} days");
        if ($dayBase < $cfObj) {
            break;
        }
        $dayStart = (clone $dayBase)->setTime(0,  0,  0)->format('Y-m-d H:i:s');
        $dayEnd   = (clone $dayBase)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

        $quotes   = $hasQuoteTable   ? lr_count($pdo, 'quote_requests',    'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $contacts = $hasContactTable ? lr_count($pdo, 'contact_inquiries', 'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $products = $hasProductTable ? lr_count($pdo, 'product_queries',   'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $total    = $quotes + $contacts + $products;

        $dayWiseRecords[] = [
            'date_display' => $dayBase->format('d M Y'),
            'day_name'     => $dayBase->format('l'),
            'quotes'       => $quotes,
            'contacts'     => $contacts,
            'products'     => $products,
            'total'        => $total
        ];
    }
} else {
    $dwDays = in_array((int)($_GET['dw'] ?? 10), [7, 10, 15, 30]) ? (int)($_GET['dw'] ?? 10) : 10;
    for ($i = 0; $i < $dwDays; $i++) {
        $dayBase  = (clone $now)->modify("-{$i} days");
        $dayStart = (clone $dayBase)->setTime(0,  0,  0)->format('Y-m-d H:i:s');
        $dayEnd   = (clone $dayBase)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

        $quotes   = $hasQuoteTable   ? lr_count($pdo, 'quote_requests',    'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $contacts = $hasContactTable ? lr_count($pdo, 'contact_inquiries', 'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $products = $hasProductTable ? lr_count($pdo, 'product_queries',   'created_at BETWEEN ? AND ?', [$dayStart, $dayEnd]) : 0;
        $total    = $quotes + $contacts + $products;

        $dayWiseRecords[] = [
            'date_display' => $dayBase->format('d M Y'),
            'day_name'     => $dayBase->format('l'),
            'quotes'       => $quotes,
            'contacts'     => $contacts,
            'products'     => $products,
            'total'        => $total
        ];
    }
}
?>

<style>
/* ──── Leads Report Page Styles ───────────────────────────────────────── */
.lr-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
}
.lr-page-title {
    font-size: 1.45rem;
    font-weight: 800;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 0.65rem;
}
.lr-page-title i {
    color: var(--primary-color);
    font-size: 1.3rem;
}
.lr-subtitle {
    font-size: 0.85rem;
    color: var(--text-secondary);
    margin-top: 0.2rem;
}
.lr-badge-live {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #dcfce7;
    color: #15803d;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 999px;
    letter-spacing: 0.03em;
}
.lr-badge-live::before {
    content: '';
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #16a34a;
    animation: lr-pulse 1.6s infinite;
}
@keyframes lr-pulse {
    0%,100% { opacity:1; transform:scale(1); }
    50%      { opacity:.55; transform:scale(1.3); }
}

/* ─── KPI Cards Row ─────────────────────────────────────────────────── */
.lr-kpi-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1.25rem;
    margin-bottom: 2rem;
}
@media (max-width: 900px) { .lr-kpi-row { grid-template-columns: 1fr 1fr; } }
@media (max-width: 560px) { .lr-kpi-row { grid-template-columns: 1fr; } }

.lr-kpi {
    background: var(--bg-card);
    border-radius: 18px;
    padding: 1.6rem 1.75rem;
    border: 1px solid var(--border-color);
    box-shadow: 0 4px 24px rgba(0,0,0,0.04);
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    position: relative;
    overflow: hidden;
    transition: transform 0.2s, box-shadow 0.2s;
}
.lr-kpi:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 36px rgba(0,0,0,0.09);
}
.lr-kpi-accent {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    border-radius: 18px 18px 0 0;
}
.lr-kpi-accent.orange { background: linear-gradient(90deg, #ec5e2a, #f97316); }
.lr-kpi-accent.blue   { background: linear-gradient(90deg, #3b82f6, #60a5fa); }
.lr-kpi-accent.violet { background: linear-gradient(90deg, #8b5cf6, #a78bfa); }

.lr-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.lr-kpi-icon {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
}
.lr-kpi-icon.orange { background: #fff7ed; color: #ea580c; }
.lr-kpi-icon.blue   { background: #eff6ff; color: #2563eb; }
.lr-kpi-icon.violet { background: #f5f3ff; color: #7c3aed; }

.lr-kpi-value {
    font-size: 2.8rem;
    font-weight: 800;
    color: var(--text-primary);
    line-height: 1;
    margin: 0.5rem 0 0.2rem;
}
.lr-kpi-label {
    font-size: 0.82rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-secondary);
}
.lr-kpi-sublabel {
    font-size: 0.8rem;
    color: var(--text-secondary);
}
.lr-kpi-trend {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.8rem;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 999px;
    margin-top: 0.35rem;
    width: fit-content;
}
.lr-kpi-trend.up     { background: #dcfce7; color: #16a34a; }
.lr-kpi-trend.down   { background: #fee2e2; color: #dc2626; }
.lr-kpi-trend.neutral{ background: #f3f4f6; color: #6b7280; }

/* ─── Source Breakdown Table ────────────────────────────────────────── */
.lr-section-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}
.lr-section-title i { color: var(--primary-color); }

.lr-breakdown-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1.25rem;
    margin-bottom: 2rem;
}
@media (max-width: 900px) { .lr-breakdown-grid { grid-template-columns: 1fr; } }

.lr-source-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 1.4rem 1.5rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.03);
}
.lr-source-card-header {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-bottom: 1.1rem;
}
.lr-source-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
}
.lr-source-icon.orange { background: #fff7ed; color: #ea580c; }
.lr-source-icon.blue   { background: #eff6ff; color: #2563eb; }
.lr-source-icon.purple { background: #f5f3ff; color: #7c3aed; }

.lr-source-name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-primary);
}
.lr-source-metrics {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.6rem;
}
.lr-metric-box {
    background: #f8fafc;
    border-radius: 10px;
    padding: 0.75rem 0.6rem;
    text-align: center;
}
body.dark-mode .lr-metric-box { background: rgba(255,255,255,0.04); }
.lr-metric-box .lr-m-value {
    font-size: 1.55rem;
    font-weight: 800;
    color: var(--text-primary);
    line-height: 1;
}
.lr-metric-box .lr-m-label {
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
    color: var(--text-secondary);
    margin-top: 0.25rem;
    letter-spacing: 0.04em;
}

/* ─── Chart Card ────────────────────────────────────────────────────── */
.lr-chart-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 18px;
    padding: 1.75rem;
    box-shadow: 0 4px 24px rgba(0,0,0,0.04);
    margin-bottom: 2rem;
}
.lr-chart-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
    gap: 0.75rem;
}
.lr-chart-legend {
    display: flex;
    gap: 1.25rem;
    flex-wrap: wrap;
}
.lr-legend-dot {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.8rem;
    color: var(--text-secondary);
    font-weight: 600;
}
.lr-legend-dot::before {
    content: '';
    width: 10px;
    height: 10px;
    border-radius: 3px;
    flex-shrink: 0;
}
.lr-legend-dot.orange::before { background: #ec5e2a; }
.lr-legend-dot.blue::before   { background: #3b82f6; }
.lr-legend-dot.purple::before { background: #8b5cf6; }

/* ─── Summary Table ─────────────────────────────────────────────────── */
.lr-summary-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
}
.lr-summary-table th {
    text-align: left;
    padding: 0.75rem 1rem;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary);
    background: #f8fafc;
    border-bottom: 1px solid var(--border-color);
}
body.dark-mode .lr-summary-table th { background: rgba(255,255,255,0.04); }
.lr-summary-table td {
    padding: 0.9rem 1rem;
    border-bottom: 1px solid var(--border-color);
    vertical-align: middle;
    color: var(--text-primary);
}
.lr-summary-table tr:last-child td { border-bottom: none; }
.lr-summary-table tr:hover td { background: rgba(0,0,0,0.015); }
.lr-tbl-num {
    font-weight: 700;
    font-size: 1rem;
    color: var(--text-primary);
}
.lr-tbl-source {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    font-weight: 600;
}
.lr-tbl-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}
.lr-tbl-icon.orange { background: #fff7ed; color: #ea580c; }
.lr-tbl-icon.blue   { background: #eff6ff; color: #2563eb; }
.lr-tbl-icon.purple { background: #f5f3ff; color: #7c3aed; }
.lr-tbl-total td { background: #f8fafc; font-weight: 800; }
body.dark-mode .lr-tbl-total td { background: rgba(255,255,255,0.04); }
/* ─── Custom Date Range Section ────────────────────────────────────── */
.lr-custom-card {
    background: var(--bg-card);
    border: 2px dashed var(--border-color);
    border-radius: 18px;
    padding: 1.75rem;
    margin-bottom: 2rem;
    transition: border-color 0.25s;
}
.lr-custom-card:focus-within {
    border-color: var(--primary-color);
    border-style: solid;
}
.lr-custom-form-row {
    display: flex;
    gap: 0.85rem;
    flex-wrap: wrap;
    align-items: flex-end;
    margin-top: 1.1rem;
}
.lr-custom-form-group {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 150px;
}
.lr-custom-form-group label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary);
}
.lr-custom-form-group input[type="date"],
.lr-custom-form-group select {
    padding: 0.6rem 0.85rem;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    font-family: inherit;
    font-size: 0.9rem;
    color: var(--text-primary);
    background: var(--bg-card);
    transition: border-color 0.2s, box-shadow 0.2s;
    cursor: pointer;
}
.lr-custom-form-group input[type="date"]:focus,
.lr-custom-form-group select:focus {
    outline: none;
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgba(236,94,42,0.12);
}
body.dark-mode .lr-custom-form-group input[type="date"],
body.dark-mode .lr-custom-form-group select {
    background: var(--bg-body);
    color: var(--text-primary);
    border-color: var(--border-color);
}
.lr-custom-btn {
    padding: 0.62rem 1.4rem;
    background: var(--primary-color);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: opacity 0.2s, transform 0.15s;
    text-decoration: none;
}
.lr-custom-btn:hover { opacity: 0.88; transform: translateY(-1px); }
.lr-custom-btn-reset {
    padding: 0.62rem 1.1rem;
    background: transparent;
    color: var(--text-secondary);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: border-color 0.2s, color 0.2s;
}
.lr-custom-btn-reset:hover { border-color: #94a3b8; color: var(--text-primary); }
.lr-custom-result-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 1.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--border-color);
    flex-wrap: wrap;
    gap: 0.75rem;
}
.lr-custom-period-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #fff7ed;
    color: #ea580c;
    font-size: 0.8rem;
    font-weight: 700;
    padding: 5px 14px;
    border-radius: 999px;
    border: 1px solid #fed7aa;
}
body.dark-mode .lr-custom-period-badge {
    background: rgba(236,94,42,0.12);
    border-color: rgba(236,94,42,0.3);
    color: #fb923c;
}
.lr-custom-total-big {
    font-size: 3rem;
    font-weight: 800;
    color: var(--text-primary);
    line-height: 1;
}
.lr-custom-result-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 0.85rem;
    margin-top: 1.25rem;
}
.lr-custom-result-box {
    background: #f8fafc;
    border-radius: 12px;
    padding: 1rem 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
}
body.dark-mode .lr-custom-result-box { background: rgba(255,255,255,0.04); }
.lr-custom-result-box-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}
.lr-custom-result-box-icon.orange { background: #fff7ed; color: #ea580c; }
.lr-custom-result-box-icon.blue   { background: #eff6ff; color: #2563eb; }
.lr-custom-result-box-icon.purple { background: #f5f3ff; color: #7c3aed; }
.lr-crb-val  { font-size: 1.5rem; font-weight: 800; color: var(--text-primary); line-height:1; }
.lr-crb-lbl  { font-size: 0.72rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-secondary); margin-top: 0.15rem; }
.lr-custom-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    padding: 0.75rem 1rem;
    border-radius: 10px;
    font-size: 0.87rem;
    font-weight: 600;
    margin-top: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

/* ─── Day-wise Detailed History Table ────────────────────────── */
.lr-dw-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1.25rem;
}
.lr-dw-btn-group {
    display: inline-flex;
    background: #f1f5f9;
    padding: 3px;
    border-radius: 10px;
    border: 1px solid var(--border-color);
}
body.dark-mode .lr-dw-btn-group {
    background: rgba(255,255,255,0.05);
}
.lr-dw-btn {
    padding: 0.35rem 0.8rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-secondary);
    border-radius: 8px;
    border: none;
    background: transparent;
    text-decoration: none;
    transition: all 0.2s;
    cursor: pointer;
}
.lr-dw-btn:hover {
    color: var(--text-primary);
}
.lr-dw-btn.active {
    background: #fff;
    color: var(--primary-color);
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}
body.dark-mode .lr-dw-btn.active {
    background: var(--bg-card);
    color: var(--primary-color);
}
.lr-dw-active-row {
    background-color: rgba(248, 250, 252, 0.5);
}
body.dark-mode .lr-dw-active-row {
    background-color: rgba(255, 255, 255, 0.015);
}
.lr-dw-active-row:hover td {
    background-color: rgba(241, 245, 249, 0.8) !important;
}
body.dark-mode .lr-dw-active-row:hover td {
    background-color: rgba(255, 255, 255, 0.03) !important;
}
.lr-dw-zero-row {
    opacity: 0.65;
}
.lr-dw-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 24px;
    height: 24px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 700;
}
.lr-dw-badge.orange { background: #fff7ed; color: #ea580c; }
.lr-dw-badge.blue   { background: #eff6ff; color: #2563eb; }
.lr-dw-badge.purple { background: #f5f3ff; color: #7c3aed; }
.lr-dw-badge.gray   { background: #f1f5f9; color: #94a3b8; }
body.dark-mode .lr-dw-badge.orange { background: rgba(234,88,12,0.15); }
body.dark-mode .lr-dw-badge.blue   { background: rgba(37,99,235,0.15); }
body.dark-mode .lr-dw-badge.purple { background: rgba(124,58,237,0.15); }
body.dark-mode .lr-dw-badge.gray   { background: rgba(255,255,255,0.05); }

.lr-dw-total-badge {
    background: #1e293b;
    color: #fff;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 800;
}
body.dark-mode .lr-dw-total-badge {
    background: var(--primary-color);
}

/* Inline Custom Filter Bar */
.lr-dw-filter-bar {
    display: flex;
    gap: 0.85rem;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 0.85rem;
    background: #f8fafc;
    padding: 0.65rem 1.1rem;
    border-radius: 12px;
    border: 1px solid var(--border-color);
}
body.dark-mode .lr-dw-filter-bar {
    background: rgba(255,255,255,0.02);
}
.lr-dw-filter-bar input[type="date"] {
    padding: 0.35rem 0.6rem;
    border-radius: 8px;
    border: 1px solid var(--border-color);
    font-size: 0.8rem;
    font-family: inherit;
    background: var(--bg-card);
    color: var(--text-primary);
    outline: none;
}
body.dark-mode .lr-dw-filter-bar input[type="date"] {
    background: var(--bg-body);
    border-color: var(--border-color);
    color: var(--text-primary);
}
.lr-dw-filter-bar input[type="date"]:focus {
    border-color: var(--primary-color);
}
</style>

<!-- Page Header -->
<div class="lr-page-header">
    <div>
        <div class="lr-page-title">
            <i class="fa-solid fa-chart-column"></i>
            Leads Report
        </div>
        <div class="lr-subtitle">
            Unified lead count across all sources &mdash;
            <strong><?= htmlspecialchars($now->format('l, d F Y, g:i A')) ?></strong>
        </div>
    </div>
    <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
        <span class="lr-badge-live">Live Data</span>
        <a href="index.php?page=leads-report" class="btn btn-sm btn-outline-secondary" title="Refresh">
            <i class="fa-solid fa-rotate-right"></i> Refresh
        </a>
        <a href="index.php?page=leads-dashboard" class="btn btn-sm btn-dark" style="text-decoration:none;">
            <i class="fa-solid fa-circle-nodes"></i> Leads Delivery
        </a>
    </div>
</div>

<!-- ─── KPI Summary Cards ─────────────────────────────────────── -->
<div class="lr-kpi-row">

    <!-- TODAY -->
    <div class="lr-kpi">
        <div class="lr-kpi-accent orange"></div>
        <div class="lr-kpi-top">
            <div class="lr-kpi-icon orange"><i class="fa-solid fa-calendar-day"></i></div>
            <?php $t = $todayTrend; ?>
            <span class="lr-kpi-trend <?= $t['dir'] ?>">
                <i class="fa-solid <?= $t['dir'] === 'up' ? 'fa-arrow-up' : ($t['dir'] === 'down' ? 'fa-arrow-down' : 'fa-minus') ?>"></i>
                <?= $t['pct'] ?>% vs yesterday
            </span>
        </div>
        <div class="lr-kpi-value"><?= number_format($totals['today']) ?></div>
        <div class="lr-kpi-label">Today's Leads</div>
        <div class="lr-kpi-sublabel"><?= htmlspecialchars($now->format('l, d F Y')) ?></div>
    </div>

    <!-- THIS WEEK -->
    <div class="lr-kpi">
        <div class="lr-kpi-accent blue"></div>
        <div class="lr-kpi-top">
            <div class="lr-kpi-icon blue"><i class="fa-solid fa-calendar-week"></i></div>
            <?php $t = $weekTrend; ?>
            <span class="lr-kpi-trend <?= $t['dir'] ?>">
                <i class="fa-solid <?= $t['dir'] === 'up' ? 'fa-arrow-up' : ($t['dir'] === 'down' ? 'fa-arrow-down' : 'fa-minus') ?>"></i>
                <?= $t['pct'] ?>% vs last week
            </span>
        </div>
        <div class="lr-kpi-value"><?= number_format($totals['week']) ?></div>
        <div class="lr-kpi-label">This Week's Leads</div>
        <div class="lr-kpi-sublabel"><?= htmlspecialchars($thisWeekRange) ?></div>
    </div>

    <!-- THIS MONTH -->
    <div class="lr-kpi">
        <div class="lr-kpi-accent violet"></div>
        <div class="lr-kpi-top">
            <div class="lr-kpi-icon violet"><i class="fa-solid fa-calendar-alt"></i></div>
            <?php $t = $monthTrend; ?>
            <span class="lr-kpi-trend <?= $t['dir'] ?>">
                <i class="fa-solid <?= $t['dir'] === 'up' ? 'fa-arrow-up' : ($t['dir'] === 'down' ? 'fa-arrow-down' : 'fa-minus') ?>"></i>
                <?= $t['pct'] ?>% vs <?= htmlspecialchars($lastMonthName) ?>
            </span>
        </div>
        <div class="lr-kpi-value"><?= number_format($totals['month']) ?></div>
        <div class="lr-kpi-label">This Month's Leads</div>
        <div class="lr-kpi-sublabel"><?= htmlspecialchars($thisMonthName) ?></div>
    </div>

</div>

<!-- ─── Source Breakdown Cards ────────────────────────────────── -->
<p class="lr-section-title">
    <i class="fa-solid fa-layer-group"></i>
    Breakdown by Source
</p>
<div class="lr-breakdown-grid">
    <?php foreach ($sources as $table => $meta):
        $row = $stats[$table];
        $col = $meta['color'];
    ?>
    <div class="lr-source-card">
        <div class="lr-source-card-header">
            <div class="lr-source-icon <?= $col ?>">
                <i class="fa-solid <?= $meta['icon'] ?>"></i>
            </div>
            <span class="lr-source-name"><?= htmlspecialchars($meta['label']) ?></span>
        </div>
        <div class="lr-source-metrics">
            <div class="lr-metric-box">
                <div class="lr-m-value"><?= number_format($row['today']) ?></div>
                <div class="lr-m-label">Today</div>
            </div>
            <div class="lr-metric-box">
                <div class="lr-m-value"><?= number_format($row['week']) ?></div>
                <div class="lr-m-label">This Week</div>
            </div>
            <div class="lr-metric-box">
                <div class="lr-m-value"><?= number_format($row['month']) ?></div>
                <div class="lr-m-label">This Month</div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- ─── 30-Day Daily Trend Chart ──────────────────────────────── -->
<div class="lr-chart-card">
    <div class="lr-chart-header">
        <div>
            <p class="lr-section-title" style="margin-bottom:0.2rem;">
                <i class="fa-solid fa-chart-bar"></i> 30-Day Daily Lead Trend
            </p>
            <span style="font-size:0.8rem; color:var(--text-secondary);">
                All sources combined per day for the last 30 days
            </span>
        </div>
        <div class="lr-chart-legend">
            <span class="lr-legend-dot orange">Quote Requests</span>
            <span class="lr-legend-dot blue">Contact Inquiries</span>
            <span class="lr-legend-dot purple">Product Queries</span>
        </div>
    </div>
    <canvas id="lrDailyChart" height="90"></canvas>
</div>

<!-- ─── Full Summary Table ────────────────────────────────────── -->
<div class="lr-chart-card" style="padding:0; overflow:hidden;">
    <div style="padding:1.5rem 1.75rem 0;">
        <p class="lr-section-title" style="margin-bottom:1rem;">
            <i class="fa-solid fa-table-cells-large"></i> Full Summary Table
        </p>
    </div>
    <table class="lr-summary-table">
        <thead>
            <tr>
                <th>Source</th>
                <th style="text-align:right;">Today</th>
                <th style="text-align:right;">Yesterday</th>
                <th style="text-align:right;">This Week</th>
                <th style="text-align:right;">Last Week</th>
                <th style="text-align:right;">This Month</th>
                <th style="text-align:right;">Last Month</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sources as $table => $meta):
                $row = $stats[$table];
                $col = $meta['color'];
            ?>
            <tr>
                <td>
                    <div class="lr-tbl-source">
                        <div class="lr-tbl-icon <?= $col ?>">
                            <i class="fa-solid <?= $meta['icon'] ?>"></i>
                        </div>
                        <?= htmlspecialchars($meta['label']) ?>
                    </div>
                </td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($row['today']) ?></span></td>
                <td style="text-align:right; color:var(--text-secondary);"><?= number_format($row['yesterday']) ?></td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($row['week']) ?></span></td>
                <td style="text-align:right; color:var(--text-secondary);"><?= number_format($row['last_week']) ?></td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($row['month']) ?></span></td>
                <td style="text-align:right; color:var(--text-secondary);"><?= number_format($row['last_month']) ?></td>
            </tr>
            <?php endforeach; ?>
            <!-- TOTALS ROW -->
            <tr class="lr-tbl-total">
                <td>
                    <div class="lr-tbl-source">
                        <div class="lr-tbl-icon orange"><i class="fa-solid fa-sigma"></i></div>
                        <strong>Total (All Sources)</strong>
                    </div>
                </td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($totals['today']) ?></span></td>
                <td style="text-align:right;"><?= number_format($totals['yesterday']) ?></td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($totals['week']) ?></span></td>
                <td style="text-align:right;"><?= number_format($totals['last_week']) ?></td>
                <td style="text-align:right;"><span class="lr-tbl-num"><?= number_format($totals['month']) ?></span></td>
                <td style="text-align:right;"><?= number_format($totals['last_month']) ?></td>
            </tr>
        </tbody>
    </table>
    <div style="padding:0.85rem 1.75rem; font-size:0.78rem; color:var(--text-secondary); border-top:1px solid var(--border-color);">
        <i class="fa-regular fa-clock"></i>
        Generated at <?= htmlspecialchars($now->format('H:i:s T, d F Y')) ?> &mdash;
        Week: Monday to Sunday &mdash;
        Timezone: Europe/Dublin
    </div>
</div>

<!-- ─── Day-wise Detailed History Breakdown ───────────────────── -->
<div class="lr-chart-card" style="padding:0; overflow:hidden;" id="lr-daywise-section">
    <div style="padding:1.5rem 1.75rem 0.75rem;">
        <div class="lr-dw-header">
            <div>
                <p class="lr-section-title" style="margin-bottom:0.2rem;">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    Daily History
                </p>
                <span style="font-size:0.8rem; color:var(--text-secondary);">
                    <?php if ($isCustomActive): ?>
                        Showing custom period from <strong><?= htmlspecialchars($customFromLabel) ?></strong> to <strong><?= htmlspecialchars($customToLabel) ?></strong>
                    <?php else: ?>
                        Lead volume breakdown day-by-day for the selected period
                    <?php endif; ?>
                </span>
            </div>
            <div class="lr-dw-btn-group">
                <a href="index.php?page=leads-report&dw=7#lr-daywise-section" class="lr-dw-btn <?= $dwDays === 7 && !$isCustomActive ? 'active' : '' ?>">7 Days</a>
                <a href="index.php?page=leads-report&dw=10#lr-daywise-section" class="lr-dw-btn <?= $dwDays === 10 && !$isCustomActive ? 'active' : '' ?>">10 Days</a>
                <a href="index.php?page=leads-report&dw=15#lr-daywise-section" class="lr-dw-btn <?= $dwDays === 15 && !$isCustomActive ? 'active' : '' ?>">15 Days</a>
                <a href="index.php?page=leads-report&dw=30#lr-daywise-section" class="lr-dw-btn <?= $dwDays === 30 && !$isCustomActive ? 'active' : '' ?>">30 Days</a>
            </div>
        </div>

        <!-- Inline Custom Date Search Form -->
        <form method="GET" action="index.php" class="lr-dw-filter-bar">
            <input type="hidden" name="page" value="leads-report">
            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; font-weight: 700; color: var(--text-secondary);">
                <label for="dwCFrom"><i class="fa-regular fa-calendar"></i> From:</label>
                <input type="date" id="dwCFrom" name="cf" value="<?= htmlspecialchars($customFrom) ?>" max="<?= $now->format('Y-m-d') ?>" required>
            </div>
            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; font-weight: 700; color: var(--text-secondary);">
                <label for="dwCTo"><i class="fa-regular fa-calendar"></i> To:</label>
                <input type="date" id="dwCTo" name="ct" value="<?= htmlspecialchars($customTo) ?>" max="<?= $now->format('Y-m-d') ?>" required>
            </div>
            <button type="submit" class="btn btn-sm btn-dark" style="padding: 0.35rem 0.8rem; font-size: 0.8rem; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; border-radius: 8px;">
                <i class="fa-solid fa-magnifying-glass"></i> Filter
            </button>
            <?php if ($isCustomActive): ?>
                <a href="index.php?page=leads-report" class="btn btn-sm btn-outline-danger" style="padding: 0.35rem 0.8rem; font-size: 0.8rem; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; border-radius: 8px; text-decoration: none;">
                    <i class="fa-solid fa-xmark"></i> Clear
                </a>
            <?php endif; ?>
        </form>
    </div>
    
    <div style="overflow-x: auto;">
        <table class="lr-summary-table" style="min-width: 600px;">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Day</th>
                    <th style="text-align:center;">Quote Requests</th>
                    <th style="text-align:center;">Contact Inquiries</th>
                    <th style="text-align:center;">Product Queries</th>
                    <th style="text-align:center;">Total Leads</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dayWiseRecords as $rec): 
                    $hasLeads = $rec['total'] > 0;
                    $rowClass = $hasLeads ? 'lr-dw-active-row' : 'lr-dw-zero-row';
                ?>
                <tr class="<?= $rowClass ?>">
                    <td>
                        <div style="display:flex; align-items:center; gap:8px; font-weight:700;">
                            <i class="fa-regular fa-calendar-check" style="color:<?= $hasLeads ? 'var(--primary-color)' : 'var(--text-secondary)' ?>; font-size:0.95rem;"></i>
                            <span><?= htmlspecialchars($rec['date_display']) ?></span>
                        </div>
                    </td>
                    <td>
                        <span style="font-size:0.82rem; color:var(--text-secondary); font-weight:600;"><?= htmlspecialchars($rec['day_name']) ?></span>
                    </td>
                    <td style="text-align:center;">
                        <?php if ($rec['quotes'] > 0): ?>
                            <span class="lr-dw-badge orange" title="Quote Requests"><?= $rec['quotes'] ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-secondary); opacity:0.55;">-</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <?php if ($rec['contacts'] > 0): ?>
                            <span class="lr-dw-badge blue" title="Contact Inquiries"><?= $rec['contacts'] ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-secondary); opacity:0.55;">-</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <?php if ($rec['products'] > 0): ?>
                            <span class="lr-dw-badge purple" title="Product Queries"><?= $rec['products'] ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-secondary); opacity:0.55;">-</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <?php if ($rec['total'] > 0): ?>
                            <span class="lr-dw-total-badge" title="Total Leads on this day"><?= $rec['total'] ?></span>
                        <?php else: ?>
                            <span class="lr-dw-badge gray" title="No leads received">0</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <div style="padding:0.85rem 1.75rem; font-size:0.78rem; color:var(--text-secondary); border-top:1px solid var(--border-color); display:flex; justify-content:space-between; flex-wrap:wrap; gap:0.5rem;">
        <span>
            <i class="fa-solid fa-circle-info"></i>
            <?php if ($isCustomActive): ?>
                Showing custom period of <?= $dwDays ?> day<?= $dwDays !== 1 ? 's' : '' ?>. Active days are highlighted.
            <?php else: ?>
                Showing past <?= $dwDays ?> days. Active days are highlighted.
            <?php endif; ?>
        </span>
        <span>
            Timezone: Europe/Dublin
        </span>
    </div>
</div>

<!-- ─── Custom Date Range Lookup ─────────────────────────── -->
<div class="lr-custom-card" id="lr-custom-section">
    <div>
        <p class="lr-section-title" style="margin-bottom:0.3rem;">
            <i class="fa-solid fa-magnifying-glass-chart"></i>
            Custom Date Range Lookup
        </p>
        <span style="font-size:0.82rem; color:var(--text-secondary);">
            Choose any date range to see exact lead counts for that period.
        </span>
    </div>

    <form method="GET" action="index.php" class="lr-custom-form-row" id="lrCustomForm">
        <input type="hidden" name="page" value="leads-report">

        <div class="lr-custom-form-group">
            <label for="lrCFrom"><i class="fa-regular fa-calendar"></i> From Date</label>
            <input type="date" id="lrCFrom" name="cf"
                   value="<?= htmlspecialchars($customFrom) ?>"
                   max="<?= $now->format('Y-m-d') ?>"
                   required>
        </div>

        <div class="lr-custom-form-group">
            <label for="lrCTo"><i class="fa-regular fa-calendar"></i> To Date</label>
            <input type="date" id="lrCTo" name="ct"
                   value="<?= htmlspecialchars($customTo) ?>"
                   max="<?= $now->format('Y-m-d') ?>"
                   required>
        </div>

        <div class="lr-custom-form-group">
            <label for="lrCSource"><i class="fa-solid fa-layer-group"></i> Source</label>
            <select id="lrCSource" name="cs">
                <option value="all"              <?= $customSource === 'all'              ? 'selected' : '' ?>>All Sources</option>
                <option value="quote_requests"   <?= $customSource === 'quote_requests'   ? 'selected' : '' ?>>Quote Requests</option>
                <option value="contact_inquiries"<?= $customSource === 'contact_inquiries' ? 'selected' : '' ?>>Contact Inquiries</option>
                <option value="product_queries"  <?= $customSource === 'product_queries'  ? 'selected' : '' ?>>Product Queries</option>
            </select>
        </div>

        <button type="submit" class="lr-custom-btn">
            <i class="fa-solid fa-magnifying-glass"></i> Search
        </button>

        <?php if ($customFrom !== '' || $customTo !== ''): ?>
        <a href="index.php?page=leads-report" class="lr-custom-btn-reset">
            <i class="fa-solid fa-xmark"></i> Reset
        </a>
        <?php endif; ?>
    </form>

    <?php if ($customError !== ''): ?>
        <div class="lr-custom-error">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <?= htmlspecialchars($customError) ?>
        </div>
    <?php elseif (is_array($customResults)): ?>

        <!-- Results Header -->
        <div class="lr-custom-result-header">
            <div>
                <div style="font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-secondary); margin-bottom:0.3rem;">Total Leads Found</div>
                <div class="lr-custom-total-big"><?= number_format($customTotal ?? 0) ?></div>
                <div style="font-size:0.82rem; color:var(--text-secondary); margin-top:0.35rem;">
                    <?php
                    // Days span
                    $dayDiff = (int)(clone $cfObj)->diff($ctObj)->days + 1;
                    echo htmlspecialchars($dayDiff . ' day' . ($dayDiff !== 1 ? 's' : '') . ' · ');
                    echo htmlspecialchars(
                        $sources[$customSource]['label'] ?? 'All Sources'
                    );
                    ?>
                </div>
            </div>
            <span class="lr-custom-period-badge">
                <i class="fa-regular fa-calendar-days"></i>
                <?= htmlspecialchars($customFromLabel) ?> &rarr; <?= htmlspecialchars($customToLabel) ?>
            </span>
        </div>

        <!-- Per-source boxes (only shown when all sources selected or relevant) -->
        <?php if (count($customResults) > 1): ?>
        <div class="lr-custom-result-grid">
            <?php foreach ($customResults as $tbl => $cnt):
                $sm = $sources[$tbl];
                $sc = $sm['color'];
            ?>
            <div class="lr-custom-result-box">
                <div class="lr-custom-result-box-icon <?= $sc ?>">
                    <i class="fa-solid <?= $sm['icon'] ?>"></i>
                </div>
                <div>
                    <div class="lr-crb-val"><?= number_format($cnt) ?></div>
                    <div class="lr-crb-lbl"><?= htmlspecialchars($sm['label']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<!-- Chart.js Init -->
<script>
(function () {
    const ctx = document.getElementById('lrDailyChart');
    if (!ctx || typeof Chart === 'undefined') return;

    const labels  = <?= $chartLabelsJson ?>;
    const dQuote  = <?= $chartDataQuoteJson ?>;
    const dContact= <?= $chartDataContactJson ?>;
    const dProduct= <?= $chartDataProductJson ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Quote Requests',
                    data: dQuote,
                    backgroundColor: 'rgba(236, 94, 42, 0.75)',
                    borderRadius: 5,
                    borderSkipped: false,
                },
                {
                    label: 'Contact Inquiries',
                    data: dContact,
                    backgroundColor: 'rgba(59, 130, 246, 0.7)',
                    borderRadius: 5,
                    borderSkipped: false,
                },
                {
                    label: 'Product Queries',
                    data: dProduct,
                    backgroundColor: 'rgba(139, 92, 246, 0.7)',
                    borderRadius: 5,
                    borderSkipped: false,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleColor: '#f8fafc',
                    bodyColor: '#cbd5e1',
                    padding: 12,
                    cornerRadius: 10,
                    callbacks: {
                        footer: (items) => {
                            const sum = items.reduce((a, i) => a + i.parsed.y, 0);
                            return 'Total: ' + sum + ' lead' + (sum !== 1 ? 's' : '');
                        }
                    }
                }
            },
            scales: {
                x: {
                    stacked: true,
                    grid: { display: false },
                    ticks: {
                        color: '#94a3b8',
                        font: { size: 11 },
                        maxTicksLimit: 15,
                    }
                },
                y: {
                    stacked: true,
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.04)' },
                    ticks: {
                        color: '#94a3b8',
                        font: { size: 11 },
                        precision: 0,
                    }
                }
            }
        }
    });
})();
</script>
