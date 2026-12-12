<?php
// ─── Reports Page ──────────────────────────────

$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$dateCondition = "DATE(created_at) >= :start_date AND DATE(created_at) <= :end_date";
$queryParams = ['start_date' => $startDate, 'end_date' => $endDate];

// Fetch Real KPIs
$stats = [
    'total_enquiries' => 0,
    'won_deals' => 0,
    'conversion' => 0,
    'total_value' => 0
];

try {
    $stmt = $cbPdo->prepare("SELECT COUNT(*) FROM chatbot_leads WHERE status != 'closed' AND $dateCondition");
    $stmt->execute($queryParams);
    $stats['total_enquiries'] = (int)$stmt->fetchColumn();
    
    $stmt = $cbPdo->prepare("SELECT COUNT(*) FROM chatbot_leads WHERE stage = 'Won' AND $dateCondition");
    $stmt->execute($queryParams);
    $stats['won_deals'] = (int)$stmt->fetchColumn();
    
    $stmt = $cbPdo->prepare("SELECT SUM(deal_value) FROM chatbot_leads WHERE status != 'closed' AND $dateCondition");
    $stmt->execute($queryParams);
    $stats['total_value'] = (float)$stmt->fetchColumn();
    
    if ($stats['total_enquiries'] > 0) {
        $stats['conversion'] = round(($stats['won_deals'] / $stats['total_enquiries']) * 100);
    }
} catch (Throwable $e) {}

// Fetch enquiry types for Doughnut chart
$types = [];
try {
    $stmt = $cbPdo->prepare("SELECT path_taken, COUNT(*) as count FROM chatbot_leads WHERE status != 'closed' AND $dateCondition GROUP BY path_taken");
    $stmt->execute($queryParams);
    while ($row = $stmt->fetch()) {
        $pt = $row['path_taken'] ?: 'General Enquiry';
        $types[$pt] = ($types[$pt] ?? 0) + (int)$row['count'];
    }
} catch (Throwable $e) {}
$chartLabels = array_keys($types);
$chartData = array_values($types);
$chartColors = ['#3b82f6', '#14b8a6', '#f59e0b', '#8b5cf6'];

// Time of day data
$timeLabels = ['12am-4am', '4am-8am', '8am-12pm', '12pm-4pm', '4pm-8pm', '8pm-12am'];
$timeData = [0, 0, 0, 0, 0, 0];
try {
    $stmt = $cbPdo->prepare("SELECT HOUR(created_at) as h, COUNT(*) as c FROM chatbot_leads WHERE $dateCondition GROUP BY HOUR(created_at)");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        $h = (int)$r['h'];
        if ($h < 4) $timeData[0] += $r['c'];
        elseif ($h < 8) $timeData[1] += $r['c'];
        elseif ($h < 12) $timeData[2] += $r['c'];
        elseif ($h < 16) $timeData[3] += $r['c'];
        elseif ($h < 20) $timeData[4] += $r['c'];
        else $timeData[5] += $r['c'];
    }
} catch (Throwable $e) {}

// Sales & Conversions
$sales = [];
try {
    $stmt = $cbPdo->prepare("SELECT interest, SUM(deal_value) as val FROM chatbot_leads WHERE stage='Won' AND $dateCondition GROUP BY interest");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        if ($r['val'] > 0) {
            $sales[$r['interest'] ?: 'General'] = $r['val'];
        }
    }
} catch (Throwable $e) {}

// Top Referrals (Enquiry Sources)
$referrals = [];
try {
    $stmt = $cbPdo->prepare("SELECT enquiry_source, COUNT(*) as c FROM chatbot_leads WHERE status != 'closed' AND $dateCondition GROUP BY enquiry_source ORDER BY c DESC LIMIT 5");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        $src = $r['enquiry_source'] ?: 'Direct / Web';
        $referrals[$src] = $r['c'];
    }
} catch (Throwable $e) {}

// Top Enquiry URLs
$topEnquiryUrls = [];
try {
    $stmt = $cbPdo->prepare("SELECT enquiry_url, COUNT(*) as c FROM chatbot_leads WHERE status != 'closed' AND enquiry_url IS NOT NULL AND enquiry_url != '' AND $dateCondition GROUP BY enquiry_url ORDER BY c DESC LIMIT 10");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        $topEnquiryUrls[$r['enquiry_url']] = $r['c'];
    }
} catch (Throwable $e) {}

// Top Referrer URLs
$topReferrerUrls = [];
try {
    $stmt = $cbPdo->prepare("SELECT referrer_url, COUNT(*) as c FROM chatbot_leads WHERE status != 'closed' AND referrer_url IS NOT NULL AND referrer_url != '' AND $dateCondition GROUP BY referrer_url ORDER BY c DESC LIMIT 10");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        $topReferrerUrls[$r['referrer_url']] = $r['c'];
    }
} catch (Throwable $e) {}

// Leads Overview (Independent of date filter)
$overview = ['today'=>0, 'yesterday'=>0, 'week'=>0, 'month'=>0, 'last_month'=>0];
try {
    $overview['today'] = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $overview['yesterday'] = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();
    $overview['week'] = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)")->fetchColumn();
    $overview['month'] = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())")->fetchColumn();
    $overview['last_month'] = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))")->fetchColumn();
} catch(Throwable $e) {}

// Channels Breakdown
$channels = ['Web' => 0, 'Messenger Ads' => 0, 'Facebook' => 0, 'Instagram' => 0, 'WhatsApp' => 0];
try {
    $stmt = $cbPdo->prepare("SELECT enquiry_source, COUNT(*) as c FROM chatbot_leads WHERE status != 'closed' AND $dateCondition GROUP BY enquiry_source");
    $stmt->execute($queryParams);
    while ($r = $stmt->fetch()) {
        $src = strtolower(trim($r['enquiry_source'] ?: 'web'));
        if (strpos($src, 'messenger') !== false) $channels['Messenger Ads'] += $r['c'];
        elseif (strpos($src, 'facebook') !== false) $channels['Facebook'] += $r['c'];
        elseif (strpos($src, 'instagram') !== false || strpos($src, 'insta') !== false) $channels['Instagram'] += $r['c'];
        elseif (strpos($src, 'whatsapp') !== false || strpos($src, 'wa') !== false) $channels['WhatsApp'] += $r['c'];
        else $channels['Web'] += $r['c'];
    }
} catch(Throwable $e) {}
?>
<style>
.quick-btn { background: var(--bg-light); border: 1px solid var(--border-light); color: var(--text-muted); padding: 6px 12px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; cursor: pointer; transition: 0.2s; }
.quick-btn:hover { background: var(--border-light); color: var(--text); }
.overview-row { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; margin-bottom: 16px; }
.ov-box { background: var(--bg-light); padding: 12px 16px; border-radius: 8px; border: 1px solid var(--border-light); text-align: center; }
.ov-title { font-size: 0.75rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase; margin-bottom: 4px; }
.ov-val { font-size: 1.5rem; font-weight: 700; color: var(--text); }
/* Dashboard Grid Layout Matching Screenshot */
.kpi-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 16px; }
.kpi-box { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); display: flex; flex-direction: column; justify-content: space-between; border: 1px solid var(--border-light); }
.kpi-box-top { display: flex; justify-content: space-between; align-items: center; font-size: 0.75rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase; margin-bottom: 12px; }
.kpi-box-value { font-size: 1.8rem; font-weight: 700; color: var(--text); display: flex; justify-content: space-between; align-items: baseline; }
.kpi-box-pct { font-size: 1rem; color: var(--text); font-weight: 500; }

.dash-grid-top { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }
.dash-grid-mid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px; }

@media (max-width: 1024px) {
    .kpi-row { grid-template-columns: repeat(2, 1fr); }
    .dash-grid-top, .dash-grid-mid { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
    .kpi-row { grid-template-columns: 1fr; }
    .donut-wrap { flex-direction: column; gap: 20px; text-align: center; }
}

.dash-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); border: 1px solid var(--border-light); }
.dash-card-title { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }

/* Custom Donut Legend */
.donut-wrap { display: flex; align-items: center; gap: 40px; }
.donut-chart { width: 150px; height: 150px; position: relative; }
.donut-legend { flex: 1; display: flex; flex-direction: column; gap: 12px; }
.legend-item { display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; font-weight: 600; color: var(--text); }
.legend-dot { width: 10px; height: 10px; border-radius: 2px; display: inline-block; margin-right: 8px; }

/* Simple List */
.dash-list { list-style: none; padding: 0; margin: 0; }
.dash-list li { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border-light); font-size: 0.85rem; font-weight: 500; color: var(--text); }
.dash-list li:last-child { border-bottom: none; }
.dash-list .icon-wrap { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 50%; background: var(--bg-light); margin-right: 12px; font-size: 12px; color: var(--primary); }

/* Progress Bar */
.prog-wrap { margin-bottom: 12px; }
.prog-label { display: flex; justify-content: space-between; font-size: 0.75rem; font-weight: 600; margin-bottom: 4px; color: var(--text); text-transform: uppercase; }
.prog-bar { height: 12px; background: var(--bg-light); border-radius: 6px; overflow: hidden; display: flex; }
.prog-fill { height: 100%; }
</style>

<div class="page-wrapper" style="width:100%; padding-top:10px;">
    <!-- Top Bar -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;background:white;padding:12px 20px;border-radius:8px;border:1px solid var(--border-light);">
        <div style="font-weight:600;font-size:0.9rem;">
            LVP Renewables, Energy
        </div>
        <div style="display:flex;gap:10px;align-items:center;">
            <div style="display:flex;gap:4px;">
                <button type="button" class="quick-btn" onclick="setFilter('today')">Today</button>
                <button type="button" class="quick-btn" onclick="setFilter('yesterday')">Yesterday</button>
                <button type="button" class="quick-btn" onclick="setFilter('week')">This Week</button>
                <button type="button" class="quick-btn" onclick="setFilter('month')">This Month</button>
                <button type="button" class="quick-btn" onclick="setFilter('last_month')">Last Month</button>
            </div>
            <form method="GET" action="index.php" id="dateFilterForm" style="display:flex;gap:10px;align-items:center;margin:0;">
                <input type="hidden" name="page" value="reports">
                <input type="date" id="sd" name="start_date" class="form-control-cb" style="padding:6px 12px;font-size:0.8rem;" value="<?= htmlspecialchars($startDate) ?>" onchange="document.getElementById('dateFilterForm').submit();">
                <span>to</span>
                <input type="date" id="ed" name="end_date" class="form-control-cb" style="padding:6px 12px;font-size:0.8rem;" value="<?= htmlspecialchars($endDate) ?>" onchange="document.getElementById('dateFilterForm').submit();">
                
                <a href="<?= CB_BASE_URL ?>api/export.php?start_date=<?= htmlspecialchars($startDate) ?>&end_date=<?= htmlspecialchars($endDate) ?>" 
                   target="_blank" 
                   class="quick-btn" 
                   style="background:var(--teal); color:white; border-color:var(--teal); text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                   <i class="fa-solid fa-file-excel"></i> Export Excel
                </a>
            </form>
        </div>
    </div>

    <!-- Leads Overview -->
    <div class="dash-card" style="margin-bottom:16px; padding: 16px;">
        <div class="dash-card-title" style="margin-bottom:12px;">Leads Overview (All Time)</div>
        <div class="overview-row" style="margin-bottom:0;">
            <div class="ov-box"><div class="ov-title">Today</div><div class="ov-val"><?= $overview['today'] ?></div></div>
            <div class="ov-box"><div class="ov-title">Yesterday</div><div class="ov-val"><?= $overview['yesterday'] ?></div></div>
            <div class="ov-box"><div class="ov-title">This Week</div><div class="ov-val"><?= $overview['week'] ?></div></div>
            <div class="ov-box"><div class="ov-title">This Month</div><div class="ov-val"><?= $overview['month'] ?></div></div>
            <div class="ov-box"><div class="ov-title">Last Month</div><div class="ov-val"><?= $overview['last_month'] ?></div></div>
        </div>
    </div>

    <!-- KPIs -->
    <div class="kpi-row">
        <div class="kpi-box">
            <div class="kpi-box-top">Total Enquiries <i class="fa-solid fa-circle-info"></i></div>
            <div class="kpi-box-value"><?= number_format($stats['total_enquiries']) ?></div>
        </div>
        <div class="kpi-box">
            <div class="kpi-box-top">Won Deals <i class="fa-solid fa-circle-info"></i></div>
            <div class="kpi-box-value"><?= number_format($stats['won_deals']) ?></div>
        </div>
        <div class="kpi-box">
            <div class="kpi-box-top">Win Rate <i class="fa-solid fa-circle-info"></i></div>
            <div class="kpi-box-value"><?= $stats['conversion'] ?>%</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-box-top">Pipeline Value <i class="fa-solid fa-circle-info"></i></div>
            <div class="kpi-box-value">€<?= number_format($stats['total_value'], 2) ?></div>
        </div>
    </div>

    <!-- Row 1: Types & Breakdown -->
    <div class="dash-grid-top">
        <div class="dash-card">
            <div class="dash-card-title">Enquiry Types <select style="border:none;background:none;font-weight:600;font-size:0.75rem;color:var(--text);"><option>Leads</option></select></div>
            <div class="donut-wrap">
                <div class="donut-chart"><canvas id="typeChart"></canvas></div>
                <div class="donut-legend">
                    <?php if(empty($types)): ?>
                        <div class="legend-item" style="color:var(--text-muted);font-weight:400;">No data for selected dates</div>
                    <?php else: ?>
                        <?php foreach($types as $idx => $tCount): $color = $chartColors[array_search($idx, array_keys($types)) % count($chartColors)]; ?>
                        <div class="legend-item">
                            <div><span class="legend-dot" style="background:<?= $color ?>;"></span> <?= htmlspecialchars($idx) ?></div>
                            <div style="color:var(--text-muted);"><?= $tCount ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="dash-card">
            <div class="dash-card-title">Top Traffic Sources <i class="fa-solid fa-link" style="color:var(--text-muted);"></i></div>
            <div style="height:150px; display:flex; align-items:center; justify-content:center;">
                <?php if(empty($referrals)): ?>
                    <span style="color:var(--text-muted);font-size:0.85rem;">No sources found</span>
                <?php else: ?>
                    <canvas id="sourceChart"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Row 2: Time & Channels & Sales -->
    <div class="dash-grid-mid">
        <div class="dash-card">
            <div class="dash-card-title">Bot Usage by Time of Day</div>
            <div style="height:250px;"><canvas id="timeChart"></canvas></div>
        </div>
        <div class="dash-card">
            <div class="dash-card-title">Enquiry by Channel</div>
            <ul class="dash-list">
                <li><span><span class="icon-wrap"><i class="fa-solid fa-globe"></i></span> Web</span> <strong><?= $channels['Web'] ?></strong></li>
                <li><span><span class="icon-wrap"><i class="fa-brands fa-facebook-messenger"></i></span> Messenger Ads</span> <strong><?= $channels['Messenger Ads'] ?></strong></li>
                <li><span><span class="icon-wrap"><i class="fa-brands fa-facebook"></i></span> Facebook</span> <strong><?= $channels['Facebook'] ?></strong></li>
                <li><span><span class="icon-wrap"><i class="fa-brands fa-instagram"></i></span> Instagram</span> <strong><?= $channels['Instagram'] ?></strong></li>
                <li><span><span class="icon-wrap"><i class="fa-brands fa-whatsapp"></i></span> WhatsApp</span> <strong><?= $channels['WhatsApp'] ?></strong></li>
            </ul>
        </div>
        <div class="dash-card">
            <div class="dash-card-title">Sales & Conversions</div>
            <div class="donut-wrap">
                <div class="donut-chart"><canvas id="salesChart"></canvas></div>
                <div class="donut-legend">
                    <?php if(empty($sales) || (count($sales)==2 && array_sum($sales)==0)): ?>
                        <div class="legend-item" style="color:var(--text-muted);font-weight:400;">No sales yet</div>
                    <?php else: ?>
                        <?php foreach($sales as $idx => $val): $color = $chartColors[array_search($idx, array_keys($sales)) % count($chartColors)]; ?>
                        <div class="legend-item">
                            <div><span class="legend-dot" style="background:<?= $color ?>;"></span> <?= htmlspecialchars($idx) ?></div>
                            <div style="color:var(--text-muted);">€<?= number_format($val) ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Row 3: URL Tracking -->
    <div class="dash-grid-top" style="margin-top: 20px;">
        <div class="dash-card">
            <div class="dash-card-title">Top 10 Enquiry URLs <i class="fa-solid fa-link" style="color:var(--text-muted);"></i></div>
            <ul class="dash-list">
                <?php if (empty($topEnquiryUrls)): ?>
                    <li style="color:var(--text-muted);font-weight:400;">No URL data found</li>
                <?php else: ?>
                    <?php foreach($topEnquiryUrls as $url => $count): ?>
                        <li>
                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 80%;">
                                <a href="<?= htmlspecialchars($url) ?>" target="_blank" style="color:var(--primary);text-decoration:none;" title="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars(urldecode($url)) ?></a>
                            </span>
                            <strong><?= $count ?></strong>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
        
        <div class="dash-card">
            <div class="dash-card-title">Top 10 Referrer URLs <i class="fa-solid fa-arrow-right-to-bracket" style="color:var(--text-muted);"></i></div>
            <ul class="dash-list">
                <?php if (empty($topReferrerUrls)): ?>
                    <li style="color:var(--text-muted);font-weight:400;">No Referrer data found</li>
                <?php else: ?>
                    <?php foreach($topReferrerUrls as $url => $count): ?>
                        <li>
                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 80%;">
                                <a href="<?= htmlspecialchars($url) ?>" target="_blank" style="color:var(--primary);text-decoration:none;" title="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars(urldecode($url)) ?></a>
                            </span>
                            <strong><?= $count ?></strong>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Donut Chart
    <?php if (!empty($chartData)): ?>
    new Chart(document.getElementById('typeChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                data: <?= json_encode($chartData) ?>,
                backgroundColor: <?= json_encode($chartColors) ?>,
                borderWidth: 0, hoverOffset: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '75%',
            plugins: { legend: { display: false } }
        }
    });
    <?php endif; ?>

    // 2. Time of Day Bar Chart
    new Chart(document.getElementById('timeChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($timeLabels) ?>,
            datasets: [{
                label: 'Enquiries',
                data: <?= json_encode($timeData) ?>,
                backgroundColor: '#3b82f6',
                barPercentage: 0.15,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { borderDash: [4,4], color: '#e5e7eb' }, border: { display: false }, ticks: { precision: 0 } },
                x: { grid: { display: false }, border: { display: false } }
            }
        }
    });

    // 3. Traffic Sources Horizontal Bar Chart
    <?php if (!empty($referrals)): ?>
    new Chart(document.getElementById('sourceChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_keys($referrals)) ?>,
            datasets: [{
                label: 'Enquiries',
                data: <?= json_encode(array_values($referrals)) ?>,
                backgroundColor: '#14b8a6',
                borderRadius: 4,
                barPercentage: 0.5
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, grid: { borderDash: [4,4], color: '#e5e7eb' }, border: { display: false }, ticks: { precision: 0 } },
                y: { grid: { display: false }, border: { display: false } }
            }
        }
    });
    <?php endif; ?>

    // 4. Sales & Conversions Donut Chart
    <?php if (!empty($sales) && array_sum($sales) > 0): ?>
    new Chart(document.getElementById('salesChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_keys($sales)) ?>,
            datasets: [{
                data: <?= json_encode(array_values($sales)) ?>,
                backgroundColor: <?= json_encode($chartColors) ?>,
                borderWidth: 0, hoverOffset: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '75%',
            plugins: { legend: { display: false } }
        }
    });
    <?php endif; ?>
});

function setFilter(type) {
    const sd = document.getElementById('sd');
    const ed = document.getElementById('ed');
    const today = new Date();
    const format = d => {
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        return `${d.getFullYear()}-${mm}-${dd}`;
    };
    
    if (type === 'today') {
        sd.value = format(today);
        ed.value = format(today);
    } else if (type === 'yesterday') {
        const y = new Date(today); y.setDate(y.getDate()-1);
        sd.value = format(y); ed.value = format(y);
    } else if (type === 'week') {
        const mon = new Date(today);
        const day = mon.getDay();
        const diff = mon.getDate() - day + (day == 0 ? -6:1);
        mon.setDate(diff);
        sd.value = format(mon); ed.value = format(today);
    } else if (type === 'month') {
        const m = new Date(today.getFullYear(), today.getMonth(), 1);
        sd.value = format(m); ed.value = format(today);
    } else if (type === 'last_month') {
        const firstDay = new Date(today.getFullYear(), today.getMonth() - 1, 1);
        const lastDay = new Date(today.getFullYear(), today.getMonth(), 0);
        sd.value = format(firstDay); ed.value = format(lastDay);
    }
    document.getElementById('dateFilterForm').submit();
}
</script>
