<?php
/**
 * Lead Sources Analytics — LVP Admin Panel
 *
 * Shows an advanced unified dashboard of traffic sources, UTM campaigns, and referrals
 * for all leads (quote_requests, contact_inquiries, product_queries).
 *
 * Permission: leads_delivery.view
 */

require_permission('leads_delivery.view');

$tz = new DateTimeZone('Europe/Dublin');
$now = new DateTime('now', $tz);

// --- Handle Date & Filter inputs ---
$dateFrom = trim((string)($_GET['df'] ?? ''));
$dateTo   = trim((string)($_GET['dt'] ?? ''));
$filterSource = trim((string)($_GET['src'] ?? ''));
$filterType = trim((string)($_GET['type'] ?? ''));
$searchQuery = trim((string)($_GET['q'] ?? ''));

// Build where clauses
$whereQuotes = [];
$whereContacts = [];
$whereProducts = [];
$paramsQuotes = [];
$paramsContacts = [];
$paramsProducts = [];

if ($dateFrom !== '') {
    $dfObj = DateTime::createFromFormat('Y-m-d', $dateFrom, $tz);
    if ($dfObj) {
        $dfStart = $dfObj->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $whereQuotes[] = "created_at >= ?";
        $paramsQuotes[] = $dfStart;
        $whereContacts[] = "created_at >= ?";
        $paramsContacts[] = $dfStart;
        $whereProducts[] = "created_at >= ?";
        $paramsProducts[] = $dfStart;
    }
}
if ($dateTo !== '') {
    $dtObj = DateTime::createFromFormat('Y-m-d', $dateTo, $tz);
    if ($dtObj) {
        $dtEnd = $dtObj->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        $whereQuotes[] = "created_at <= ?";
        $paramsQuotes[] = $dtEnd;
        $whereContacts[] = "created_at <= ?";
        $paramsContacts[] = $dtEnd;
        $whereProducts[] = "created_at <= ?";
        $paramsProducts[] = $dtEnd;
    }
}

if ($searchQuery !== '') {
    $like = "%{$searchQuery}%";
    
    $whereQuotes[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR phone LIKE ? OR utm_source LIKE ? OR utm_campaign LIKE ? OR utm_medium LIKE ? OR referrer LIKE ? OR landing_page LIKE ?)";
    $paramsQuotes = array_merge($paramsQuotes, [$like, $like, $like, $like, $like, $like, $like, $like, $like]);
    
    $whereContacts[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ? OR subject LIKE ? OR message LIKE ? OR utm_source LIKE ? OR utm_campaign LIKE ? OR utm_medium LIKE ? OR referrer LIKE ? OR landing_page LIKE ?)";
    $paramsContacts = array_merge($paramsContacts, [$like, $like, $like, $like, $like, $like, $like, $like, $like, $like]);
    
    $whereProducts[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ? OR address LIKE ? OR utm_source LIKE ? OR utm_campaign LIKE ? OR utm_medium LIKE ? OR referrer LIKE ? OR landing_page LIKE ?)";
    $paramsProducts = array_merge($paramsProducts, [$like, $like, $like, $like, $like, $like, $like, $like, $like]);
}

$whereQuotesStr = count($whereQuotes) > 0 ? "WHERE " . implode(" AND ", $whereQuotes) : "";
$whereContactsStr = count($whereContacts) > 0 ? "WHERE " . implode(" AND ", $whereContacts) : "";
$whereProductsStr = count($whereProducts) > 0 ? "WHERE " . implode(" AND ", $whereProducts) : "";

// Combined query using UNION (including address/eircode for geolocation insights)
$unionSql = "
    SELECT * FROM (
        SELECT 
            'quote_request' as lead_type,
            id,
            CONCAT(first_name, ' ', last_name) as name,
            email,
            phone,
            eircode,
            street as address,
            utm_source,
            utm_campaign,
            utm_medium,
            referrer,
            landing_page,
            created_at,
            CASE
                WHEN utm_source IS NOT NULL AND utm_source != '' THEN utm_source
                WHEN referrer IS NULL OR referrer = '' OR referrer = 'Direct' THEN 'Direct'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'google.%' THEN 'Organic (Google)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'bing.%' THEN 'Organic (Bing)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'yahoo.%' THEN 'Organic (Yahoo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'duckduckgo.%' THEN 'Organic (DuckDuckGo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'ecosia.%' THEN 'Organic (Ecosia)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'facebook.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'fb.me%' THEN 'Social (Facebook)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'instagram.com%' THEN 'Social (Instagram)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'twitter.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'x.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 't.co%' THEN 'Social (Twitter)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'linkedin.com%' THEN 'Social (LinkedIn)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'youtube.com%' THEN 'Social (YouTube)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'chatgpt.com%' THEN 'Referral (ChatGPT)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'lvprenewables.ie%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'localhost%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE '127.0.0.1%' THEN 'Direct'
                ELSE CONCAT('Referral (', LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')), ')')
            END AS acquisition_source
        FROM quote_requests
        $whereQuotesStr
        
        UNION ALL
        
        SELECT 
            'contact_inquiry' as lead_type,
            id,
            name,
            email,
            phone,
            '' as eircode,
            '' as address,
            utm_source,
            utm_campaign,
            utm_medium,
            referrer,
            landing_page,
            created_at,
            CASE
                WHEN utm_source IS NOT NULL AND utm_source != '' THEN utm_source
                WHEN referrer IS NULL OR referrer = '' OR referrer = 'Direct' THEN 'Direct'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'google.%' THEN 'Organic (Google)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'bing.%' THEN 'Organic (Bing)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'yahoo.%' THEN 'Organic (Yahoo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'duckduckgo.%' THEN 'Organic (DuckDuckGo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'ecosia.%' THEN 'Organic (Ecosia)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'facebook.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'fb.me%' THEN 'Social (Facebook)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'instagram.com%' THEN 'Social (Instagram)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'twitter.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'x.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 't.co%' THEN 'Social (Twitter)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'linkedin.com%' THEN 'Social (LinkedIn)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'youtube.com%' THEN 'Social (YouTube)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'chatgpt.com%' THEN 'Referral (ChatGPT)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'lvprenewables.ie%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'localhost%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE '127.0.0.1%' THEN 'Direct'
                ELSE CONCAT('Referral (', LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')), ')')
            END AS acquisition_source
        FROM contact_inquiries
        $whereContactsStr
        
        UNION ALL
        
        SELECT 
            'product_query' as lead_type,
            id,
            name,
            email,
            phone,
            '' as eircode,
            address,
            utm_source,
            utm_campaign,
            utm_medium,
            referrer,
            landing_page,
            created_at,
            CASE
                WHEN utm_source IS NOT NULL AND utm_source != '' THEN utm_source
                WHEN referrer IS NULL OR referrer = '' OR referrer = 'Direct' THEN 'Direct'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'google.%' THEN 'Organic (Google)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'bing.%' THEN 'Organic (Bing)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'yahoo.%' THEN 'Organic (Yahoo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'duckduckgo.%' THEN 'Organic (DuckDuckGo)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'ecosia.%' THEN 'Organic (Ecosia)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'facebook.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'fb.me%' THEN 'Social (Facebook)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'instagram.com%' THEN 'Social (Instagram)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'twitter.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'x.com%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 't.co%' THEN 'Social (Twitter)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'linkedin.com%' THEN 'Social (LinkedIn)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'youtube.com%' THEN 'Social (YouTube)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'chatgpt.com%' THEN 'Referral (ChatGPT)'
                WHEN LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'lvprenewables.ie%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE 'localhost%' OR LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')) LIKE '127.0.0.1%' THEN 'Direct'
                ELSE CONCAT('Referral (', LOWER(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '://', -1), '/', 1), ':', 1), 'www.', '')), ')')
            END AS acquisition_source
        FROM product_queries
        $whereProductsStr
    ) AS combined
";

// Apply combined filters (like lead_type and acquisition_source after union)
$unionWhere = [];
$unionParams = array_merge($paramsQuotes, $paramsContacts, $paramsProducts);

if ($filterType !== '') {
    $unionWhere[] = "lead_type = ?";
    $unionParams[] = $filterType;
}

if ($filterSource !== '') {
    $unionWhere[] = "acquisition_source = ?";
    $unionParams[] = $filterSource;
}

$unionWhereStr = count($unionWhere) > 0 ? "WHERE " . implode(" AND ", $unionWhere) : "";

// ─── 📊 OPTION 1: Handle CSV Export ─────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=lead-sources-report-' . date('Y-m-d') . '.csv');
    $output = fopen('php://output', 'w');
    
    // Header Row
    fputcsv($output, ['Lead ID', 'Lead Form Type', 'Customer Name', 'Email Address', 'Phone Number', 'Eircode', 'Address', 'Acquisition Source', 'UTM Campaign', 'UTM Medium', 'Referrer', 'Landing Page', 'Submission Date']);
    
    // Fetch ALL records matching filters (no pagination limit)
    $exportSql = "
        SELECT * FROM ({$unionSql}) AS temp
        $unionWhereStr
        ORDER BY created_at DESC
    ";
    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($unionParams);
    
    while ($row = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $row['id'],
            $row['lead_type'],
            $row['name'],
            $row['email'],
            $row['phone'],
            $row['eircode'],
            $row['address'],
            $row['acquisition_source'],
            $row['utm_campaign'],
            $row['utm_medium'],
            $row['referrer'],
            $row['landing_page'],
            $row['created_at']
        ]);
    }
    fclose($output);
    exit;
}

// Total count for pagination
$countSql = "SELECT COUNT(*) FROM ({$unionSql}) AS temp $unionWhereStr";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($unionParams);
$totalLeads = (int)$countStmt->fetchColumn();

// Pagination setup
$perPage = 15;
$page = max(1, (int)($_GET['p'] ?? 1));
$totalPages = ceil($totalLeads / $perPage);
$offset = ($page - 1) * $perPage;

// Fetch filtered rows
$dataSql = "
    SELECT * FROM ({$unionSql}) AS temp
    $unionWhereStr
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?
";

// Prepare with pagination params
$dataParams = $unionParams;
$dataParams[] = $perPage;
$dataParams[] = $offset;

$dataStmt = $pdo->prepare($dataSql);
$bindIdx = 1;
foreach ($unionParams as $pVal) {
    $dataStmt->bindValue($bindIdx++, $pVal);
}
$dataStmt->bindValue($bindIdx++, $perPage, PDO::PARAM_INT);
$dataStmt->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$dataStmt->execute();
$leads = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch Aggregated Analytics (Overall Stats for charts - no pagination limits) ---
$analyticsSql = "
    SELECT 
        lead_type,
        utm_source,
        utm_campaign,
        utm_medium,
        referrer,
        acquisition_source,
        address,
        eircode,
        created_at
    FROM ({$unionSql}) AS temp
    $unionWhereStr
";
$analyticsStmt = $pdo->prepare($analyticsSql);
$analyticsStmt->execute($unionParams);
$allLeadsAnalytics = $analyticsStmt->fetchAll(PDO::FETCH_ASSOC);

// ─── 🌍 OPTION 2: Geolocation County Extractor Function ──────────────────────
function getIrishCounty(string $address, string $eircode): string {
    $address = strtolower($address . ' ' . $eircode);
    $counties = [
        'dublin' => 'Dublin',
        'cork' => 'Cork',
        'galway' => 'Galway',
        'limerick' => 'Limerick',
        'waterford' => 'Waterford',
        'kildare' => 'Kildare',
        'meath' => 'Meath',
        'wicklow' => 'Wicklow',
        'louth' => 'Louth',
        'kerry' => 'Kerry',
        'tipperary' => 'Tipperary',
        'wexford' => 'Wexford',
        'donegal' => 'Donegal',
        'mayo' => 'Mayo',
        'clare' => 'Clare',
        'sligo' => 'Sligo',
        'monaghan' => 'Monaghan',
        'cavan' => 'Cavan',
        'kilkenny' => 'Kilkenny',
        'westmeath' => 'Westmeath',
        'laois' => 'Laois',
        'offaly' => 'Offaly',
        'carlow' => 'Carlow',
        'roscommon' => 'Roscommon',
        'longford' => 'Longford',
        'leitrim' => 'Leitrim'
    ];
    foreach ($counties as $key => $name) {
        if (str_contains($address, $key)) {
            return $name;
        }
    }
    // Eircode prefix fallback
    if ($eircode !== '' && stripos($eircode, 'd') === 0 && preg_match('/^[dD]\d{2}/', $eircode)) {
        return 'Dublin';
    }
    return 'Other / Unknown';
}

// Process Analytics for Charts & Cards
$stats = [
    'total' => count($allLeadsAnalytics),
    'tracked' => 0,
    'direct' => 0,
    'campaigns' => 0,
    'sources' => [],
    'campaign_counts' => [],
    'medium_counts' => [],
    'counties' => [], // For Geolocation
];

foreach ($allLeadsAnalytics as $l) {
    $src = trim($l['acquisition_source'] ?? 'Direct');
    $camp = trim($l['utm_campaign'] ?? '');
    $med = trim($l['utm_medium'] ?? '');
    $addr = trim($l['address'] ?? '');
    $eir = trim($l['eircode'] ?? '');
    
    if ($src !== 'Direct') {
        $stats['tracked']++;
    } else {
        $stats['direct']++;
    }
    
    if ($camp !== '') {
        $stats['campaigns']++;
        $stats['campaign_counts'][$camp] = ($stats['campaign_counts'][$camp] ?? 0) + 1;
    }
    
    $stats['sources'][$src] = ($stats['sources'][$src] ?? 0) + 1;
    
    if ($med !== '') {
        $stats['medium_counts'][$med] = ($stats['medium_counts'][$med] ?? 0) + 1;
    }
    
    // Geolocation Calculation
    if ($l['lead_type'] !== 'contact_inquiry') {
        $county = getIrishCounty($addr, $eir);
        $stats['counties'][$county] = ($stats['counties'][$county] ?? 0) + 1;
    }
}

// Sort breakdowns
arsort($stats['sources']);
arsort($stats['campaign_counts']);
arsort($stats['medium_counts']);
arsort($stats['counties']);

// Get top campaign and channel for display
$topChannel = !empty($stats['sources']) ? array_key_first($stats['sources']) : 'Direct';
$topCampaign = !empty($stats['campaign_counts']) ? array_key_first($stats['campaign_counts']) : 'N/A';

// Prepare Chart JS inputs
$chartSourcesLabels = [];
$chartSourcesData = [];
$idx = 0;
foreach ($stats['sources'] as $lbl => $val) {
    if ($idx < 5) {
        $chartSourcesLabels[] = $lbl;
        $chartSourcesData[] = $val;
    } else {
        $chartSourcesLabels[4] = 'Other';
        $chartSourcesData[4] = ($chartSourcesData[4] ?? 0) + $val;
    }
    $idx++;
}

$chartCampaignLabels = [];
$chartCampaignData = [];
$idx = 0;
foreach ($stats['campaign_counts'] as $lbl => $val) {
    if ($idx < 5) {
        $chartCampaignLabels[] = $lbl;
        $chartCampaignData[] = $val;
    }
    $idx++;
}

$chartSourcesLabelsJson = json_encode($chartSourcesLabels);
$chartSourcesDataJson = json_encode($chartSourcesData);
$chartCampaignLabelsJson = json_encode($chartCampaignLabels);
$chartCampaignDataJson = json_encode($chartCampaignData);

?>

<style>
/* ──── Lead Sources Premium Dashboard Styles ──────────────────────────────── */
.ls-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
}
.ls-page-title {
    font-size: 1.45rem;
    font-weight: 800;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 0.65rem;
}
.ls-page-title i {
    color: var(--primary-color);
    font-size: 1.3rem;
}
.ls-subtitle {
    font-size: 0.85rem;
    color: var(--text-secondary);
    margin-top: 0.2rem;
}
.ls-badge-live {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 999px;
    letter-spacing: 0.03em;
}
.ls-badge-live::before {
    content: '';
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #0284c7;
    animation: ls-pulse 1.6s infinite;
}
@keyframes ls-pulse {
    0%,100% { opacity: 1; transform: scale(1); }
    50%      { opacity: .55; transform: scale(1.3); }
}

/* ─── KPI Cards Row ─────────────────────────────────────────────────── */
.ls-kpi-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1.25rem;
    margin-bottom: 2rem;
}
@media (max-width: 1200px) { .ls-kpi-row { grid-template-columns: 1fr 1fr; } }
@media (max-width: 576px) { .ls-kpi-row { grid-template-columns: 1fr; } }

.ls-kpi {
    background: var(--bg-card);
    border-radius: 18px;
    padding: 1.5rem 1.6rem;
    border: 1px solid var(--border-color);
    box-shadow: 0 4px 24px rgba(0,0,0,0.03);
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    position: relative;
    overflow: hidden;
    transition: transform 0.2s, box-shadow 0.2s;
}
.ls-kpi:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 36px rgba(0,0,0,0.08);
}
.ls-kpi-accent {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    border-radius: 18px 18px 0 0;
}
.ls-kpi-accent.orange { background: linear-gradient(90deg, #ec5e2a, #f97316); }
.ls-kpi-accent.blue   { background: linear-gradient(90deg, #0284c7, #38bdf8); }
.ls-kpi-accent.green  { background: linear-gradient(90deg, #059669, #34d399); }
.ls-kpi-accent.purple { background: linear-gradient(90deg, #7c3aed, #a78bfa); }

.ls-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.ls-kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}
.ls-kpi-icon.orange { background: #fff7ed; color: #ea580c; }
.ls-kpi-icon.blue   { background: #f0f9ff; color: #0284c7; }
.ls-kpi-icon.green  { background: #ecfdf5; color: #059669; }
.ls-kpi-icon.purple { background: #f5f3ff; color: #7c3aed; }
body.dark-mode .ls-kpi-icon.orange { background: rgba(234,88,12,0.15); }
body.dark-mode .ls-kpi-icon.blue   { background: rgba(2,132,199,0.15); }
body.dark-mode .ls-kpi-icon.green  { background: rgba(5,150,105,0.15); }
body.dark-mode .ls-kpi-icon.purple { background: rgba(124,58,237,0.15); }

.ls-kpi-value {
    font-size: 2.2rem;
    font-weight: 800;
    color: var(--text-primary);
    line-height: 1;
    margin: 0.4rem 0 0.1rem;
}
.ls-kpi-label {
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary);
}
.ls-kpi-sublabel {
    font-size: 0.78rem;
    color: var(--text-secondary);
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
}

/* ─── Filter Panel ──────────────────────────────────────────────────── */
.ls-filter-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 15px rgba(0,0,0,0.02);
}
.ls-filter-card form {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    align-items: flex-end;
}
.ls-form-group {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    flex: 1;
    min-width: 170px;
}
.ls-form-group.btn-group-wrapper {
    flex: 0;
    min-width: fit-content;
    flex-direction: row;
    gap: 0.5rem;
}
.ls-form-group label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary);
}
.ls-form-group input, .ls-form-group select {
    padding: 0.58rem 0.85rem;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.88rem;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.ls-form-group input:focus, .ls-form-group select:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgba(236,94,42,0.12);
}
.ls-btn {
    padding: 0.58rem 1.4rem;
    background: var(--primary-color);
    color: white;
    font-weight: 700;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: opacity 0.2s, transform 0.1s;
    font-size: 0.88rem;
}
.ls-btn:hover { opacity: 0.9; transform: translateY(-1px); }
.ls-btn-reset {
    padding: 0.58rem 1rem;
    background: transparent;
    color: var(--text-secondary);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: border-color 0.2s, color 0.2s;
    font-size: 0.88rem;
}
.ls-btn-reset:hover { border-color: #94a3b8; color: var(--text-primary); }

.ls-btn-export {
    padding: 0.58rem 1.25rem;
    background: #10b981;
    color: white;
    font-weight: 700;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background-color 0.2s, transform 0.15s;
    font-size: 0.88rem;
    text-decoration: none;
}
.ls-btn-export:hover { background-color: #059669; transform: translateY(-1px); color:white; }

/* ─── Analytics Charts Grid ─────────────────────────────────────────── */
.ls-charts-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1.5rem;
    margin-bottom: 2rem;
}
@media (max-width: 1200px) { .ls-charts-grid { grid-template-columns: 1fr 1fr; } }
@media (max-width: 768px) { .ls-charts-grid { grid-template-columns: 1fr; } }

.ls-chart-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 18px;
    padding: 1.5rem;
    box-shadow: 0 4px 24px rgba(0,0,0,0.03);
    display: flex;
    flex-direction: column;
}
.ls-chart-title {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}
.ls-chart-title span { display: flex; align-items: center; gap: 6px; }
.ls-chart-title i { color: var(--primary-color); }
.ls-chart-wrapper {
    position: relative;
    height: 240px;
    width: 100%;
}

/* Geolocation Premium Widget */
.ls-geo-list {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    overflow-y: auto;
    max-height: 240px;
    padding-right: 4px;
}
.ls-geo-item {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}
.ls-geo-item-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.85rem;
    font-weight: 600;
}
.ls-geo-name { color: var(--text-primary); }
.ls-geo-val { color: var(--text-secondary); font-weight: 700; }
.ls-geo-progress-bar {
    width: 100%;
    height: 6px;
    background: #f1f5f9;
    border-radius: 10px;
    overflow: hidden;
}
body.dark-mode .ls-geo-progress-bar { background: rgba(255,255,255,0.05); }
.ls-geo-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #ec5e2a, #f97316);
    border-radius: 10px;
    transition: width 0.6s ease-in-out;
}

/* ─── Table Premium Styles ─────────────────────────────────────────── */
.ls-table-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 18px;
    box-shadow: 0 4px 24px rgba(0,0,0,0.03);
    overflow: hidden;
    margin-bottom: 2rem;
}
.ls-table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1.25rem 1.5rem;
    border-bottom: 1px solid var(--border-color);
    flex-wrap: wrap;
    gap: 0.75rem;
}
.ls-table-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 6px;
}
.ls-table-title i { color: var(--primary-color); }

.ls-table {
    width: 100%;
    border-collapse: collapse;
}
.ls-table th {
    background: #f8fafc;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--border-color);
    text-align: left;
}
body.dark-mode .ls-table th { background: rgba(255,255,255,0.03); }
.ls-table td {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--border-color);
    font-size: 0.88rem;
    color: var(--text-primary);
    vertical-align: middle;
}
.ls-table tbody tr:last-child td { border-bottom: none; }
.ls-table tbody tr:hover td {
    background-color: rgba(236,94,42,0.015);
}

/* Form Type Badges */
.badge-type {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 700;
    text-transform: capitalize;
}
.badge-type.quote { background: #fff7ed; color: #c2410c; }
.badge-type.contact { background: #eff6ff; color: #1d4ed8; }
.badge-type.product { background: #faf5ff; color: #6d28d9; }
body.dark-mode .badge-type.quote { background: rgba(234,88,12,0.15); color: #fb923c; }
body.dark-mode .badge-type.contact { background: rgba(37,99,235,0.15); color: #60a5fa; }
body.dark-mode .badge-type.product { background: rgba(124,58,237,0.15); color: #c084fc; }

.badge-source {
    display: inline-flex;
    align-items: center;
    background: #f1f5f9;
    color: #475569;
    font-size: 0.78rem;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: 4px;
}
body.dark-mode .badge-source {
    background: rgba(255,255,255,0.06);
    color: #cbd5e1;
}

.traffic-details {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}
.traffic-main {
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 5px;
}
.traffic-sub {
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.lead-contact {
    display: flex;
    flex-direction: column;
}
.lead-name {
    font-weight: 700;
    color: var(--text-primary);
}
.lead-sub {
    font-size: 0.78rem;
    color: var(--text-secondary);
}

.action-link {
    color: var(--primary-color);
    text-decoration: none;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.8rem;
    transition: opacity 0.2s;
}
.action-link:hover { opacity: 0.8; }

/* ─── Pagination Premium ────────────────────────────────────────────── */
.ls-pagination-wrapper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1.25rem 1.5rem;
    border-top: 1px solid var(--border-color);
    background: var(--bg-card);
    flex-wrap: wrap;
    gap: 1rem;
}
.pagination-info {
    font-size: 0.82rem;
    color: var(--text-secondary);
}
.pagination-controls {
    display: flex;
    gap: 0.25rem;
    list-style: none;
    padding: 0;
    margin: 0;
}
.pagination-controls .page-item .page-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    padding: 0 8px;
    border-radius: 8px;
    border: 1px solid var(--border-color);
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.82rem;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}
.pagination-controls .page-item.active .page-link {
    background: var(--primary-color);
    color: white;
    border-color: var(--primary-color);
}
.pagination-controls .page-item .page-link:hover:not(.active) {
    border-color: #cbd5e1;
    color: var(--text-primary);
}
</style>

<!-- Page Header -->
<div class="ls-page-header">
    <div>
        <h2 class="ls-page-title">
            <i class="fa-solid fa-map-location-dot"></i> Lead Source Analytics
        </h2>
        <div class="ls-subtitle">End-to-End tracking of UTM campaigns, referral sources, and lead acquisition channels</div>
    </div>
    <div>
        <span class="ls-badge-live">Traffic Tracking Active</span>
    </div>
</div>

<!-- Stats Row -->
<div class="ls-kpi-row">
    <div class="ls-kpi">
        <div class="ls-kpi-accent orange"></div>
        <div class="ls-kpi-top">
            <span class="ls-kpi-label">Total Leads</span>
            <div class="ls-kpi-icon orange"><i class="fa-solid fa-users"></i></div>
        </div>
        <div class="ls-kpi-value"><?= number_format($stats['total']) ?></div>
        <div class="ls-kpi-sublabel">Unified count of all channels</div>
    </div>
    
    <div class="ls-kpi">
        <div class="ls-kpi-accent blue"></div>
        <div class="ls-kpi-top">
            <span class="ls-kpi-label">Tracked Leads</span>
            <div class="ls-kpi-icon blue"><i class="fa-solid fa-circle-nodes"></i></div>
        </div>
        <div class="ls-kpi-value">
            <?= number_format($stats['tracked']) ?>
            <span style="font-size:0.9rem; font-weight:600; color:var(--text-secondary); margin-left: 2px;">
                (<?= $stats['total'] > 0 ? round(($stats['tracked'] / $stats['total']) * 100) : 0 ?>%)
            </span>
        </div>
        <div class="ls-kpi-sublabel">Leads with UTM/source tags</div>
    </div>
    
    <div class="ls-kpi">
        <div class="ls-kpi-accent green"></div>
        <div class="ls-kpi-top">
            <span class="ls-kpi-label">Top Lead Source</span>
            <div class="ls-kpi-icon green"><i class="fa-solid fa-star"></i></div>
        </div>
        <div class="ls-kpi-value" style="font-size: 1.45rem; padding: 0.5rem 0 0.4rem; text-transform: capitalize;">
            <?= htmlspecialchars($topChannel) ?>
        </div>
        <div class="ls-kpi-sublabel">Highest acquiring channel</div>
    </div>
    
    <div class="ls-kpi">
        <div class="ls-kpi-accent purple"></div>
        <div class="ls-kpi-top">
            <span class="ls-kpi-label">Active Campaigns</span>
            <div class="ls-kpi-icon purple"><i class="fa-solid fa-bullhorn"></i></div>
        </div>
        <div class="ls-kpi-value"><?= number_format($stats['campaigns']) ?></div>
        <div class="ls-kpi-sublabel">Top: <?= htmlspecialchars($topCampaign) ?></div>
    </div>
</div>

<!-- Filters Panel -->
<div class="ls-filter-card">
    <form method="GET" action="index.php">
        <input type="hidden" name="page" value="lead-sources">
        
        <div class="ls-form-group" style="flex: 2; min-width:240px;">
            <label for="q">Keyword Search</label>
            <input type="text" id="q" name="q" placeholder="Search by name, email, phone, campaign..." value="<?= htmlspecialchars($searchQuery) ?>">
        </div>

        <div class="ls-form-group">
            <label for="df">From Date</label>
            <input type="date" id="df" name="df" value="<?= htmlspecialchars($dateFrom) ?>">
        </div>
        
        <div class="ls-form-group">
            <label for="dt">To Date</label>
            <input type="date" id="dt" name="dt" value="<?= htmlspecialchars($dateTo) ?>">
        </div>
        
        <div class="ls-form-group">
            <label for="src">Source/Channel</label>
            <select id="src" name="src">
                <option value="">All Channels</option>
                <?php foreach ($stats['sources'] as $lbl => $val): ?>
                    <?php if ($lbl !== ''): ?>
                        <option value="<?= htmlspecialchars($lbl) ?>" <?= $filterSource === $lbl ? 'selected' : '' ?>>
                            <?= htmlspecialchars($lbl) ?> (<?= $val ?>)
                        </option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="ls-form-group">
            <label for="type">Lead Form Type</label>
            <select id="type" name="type">
                <option value="">All Form Types</option>
                <option value="quote_request" <?= $filterType === 'quote_request' ? 'selected' : '' ?>>Quote Requests</option>
                <option value="contact_inquiry" <?= $filterType === 'contact_inquiry' ? 'selected' : '' ?>>Contact Inquiries</option>
                <option value="product_query" <?= $filterType === 'product_query' ? 'selected' : '' ?>>Product Queries</option>
            </select>
        </div>

        <div class="ls-form-group btn-group-wrapper" style="margin-top: 1.15rem;">
            <button type="submit" class="ls-btn"><i class="fa-solid fa-filter"></i> Filter</button>
            <a href="index.php?page=lead-sources&export=csv<?= ($searchQuery ? '&q=' . urlencode($searchQuery) : '') . ($dateFrom ? '&df=' . urlencode($dateFrom) : '') . ($dateTo ? '&dt=' . urlencode($dateTo) : '') . ($filterSource ? '&src=' . urlencode($filterSource) : '') . ($filterType ? '&type=' . urlencode($filterType) : '') ?>" class="ls-btn-export">
                <i class="fa-solid fa-file-excel"></i> Export to Excel/CSV
            </a>
            <?php if ($searchQuery || $dateFrom || $dateTo || $filterSource || $filterType): ?>
                <a href="index.php?page=lead-sources" class="ls-btn-reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Charts & Geolocation Grid -->
<div class="ls-charts-grid">
    <!-- Channel Breakdown -->
    <div class="ls-chart-card">
        <h4 class="ls-chart-title">
            <span><i class="fa-solid fa-chart-pie"></i> Lead Acquisition Channels</span>
        </h4>
        <div class="ls-chart-wrapper d-flex align-items-center justify-content-center">
            <?php if (empty($stats['sources'])): ?>
                <div class="text-muted small">No channel data available.</div>
            <?php else: ?>
                <canvas id="channelBreakdownChart"></canvas>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Top Campaigns -->
    <div class="ls-chart-card">
        <h4 class="ls-chart-title">
            <span><i class="fa-solid fa-chart-bar"></i> Top Marketing Campaigns</span>
        </h4>
        <div class="ls-chart-wrapper d-flex align-items-center justify-content-center">
            <?php if (empty($stats['campaign_counts'])): ?>
                <div class="text-muted small">No campaign metrics recorded yet. Make sure to use UTM parameters in URLs (e.g. <code>?utm_source=facebook&utm_campaign=summer_promo</code>).</div>
            <?php else: ?>
                <canvas id="campaignChart"></canvas>
            <?php endif; ?>
        </div>
    </div>

    <!-- 🌍 Geolocation Insights Premium Widget -->
    <div class="ls-chart-card">
        <h4 class="ls-chart-title">
            <span><i class="fa-solid fa-earth-europe"></i> Geolocation Insights (Counties)</span>
        </h4>
        <div style="padding: 0.5rem 0;">
            <?php if (empty($stats['counties'])): ?>
                <div class="text-muted small text-center py-5">No regional data tracked from incoming forms yet.</div>
            <?php else: ?>
                <div class="ls-geo-list">
                    <?php 
                    $maxCountyLeads = max($stats['counties']) ?: 1;
                    foreach ($stats['counties'] as $cName => $cCount): 
                        $pct = round(($cCount / $maxCountyLeads) * 100);
                    ?>
                        <div class="ls-geo-item">
                            <div class="ls-geo-item-top">
                                <span class="ls-geo-name"><?= htmlspecialchars($cName) ?></span>
                                <span class="ls-geo-val"><?= $cCount ?> lead<?= $cCount > 1 ? 's' : '' ?></span>
                            </div>
                            <div class="ls-geo-progress-bar">
                                <div class="ls-geo-progress-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Data Table Card -->
<div class="ls-table-card">
    <div class="ls-table-header">
        <h4 class="ls-table-title"><i class="fa-solid fa-list"></i> Detailed Acquisition Log</h4>
        <div class="small text-muted d-flex align-items-center gap-2">
            <span>Showing <strong><?= count($leads) ?></strong> of <strong><?= $totalLeads ?></strong> leads</span>
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="ls-table">
            <thead>
                <tr>
                    <th>Lead Details</th>
                    <th>Form Type</th>
                    <th>Acquisition Source</th>
                    <th>Campaign Info</th>
                    <th>Landing & Referrer</th>
                    <th>Submission Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($leads)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-folder-open fa-2x mb-3 text-muted" style="display:block;"></i>
                            No leads found matching your criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($leads as $row): ?>
                        <tr>
                            <!-- Lead Details -->
                            <td>
                                <div class="lead-contact">
                                    <span class="lead-name"><?= htmlspecialchars($row['name']) ?></span>
                                    <span class="lead-sub"><i class="fa-regular fa-envelope me-1"></i><?= htmlspecialchars($row['email']) ?></span>
                                    <span class="lead-sub"><i class="fa-solid fa-phone me-1"></i><?= htmlspecialchars($row['phone']) ?></span>
                                </div>
                            </td>
                            
                            <!-- Form Type -->
                            <td>
                                <?php
                                $typeLabel = 'Quote';
                                $typeClass = 'quote';
                                $typeIcon = 'fa-file-invoice';
                                if ($row['lead_type'] === 'contact_inquiry') {
                                    $typeLabel = 'Contact';
                                    $typeClass = 'contact';
                                    $typeIcon = 'fa-envelope';
                                } elseif ($row['lead_type'] === 'product_query') {
                                    $typeLabel = 'Product';
                                    $typeClass = 'product';
                                    $typeIcon = 'fa-cart-shopping';
                                }
                                ?>
                                <span class="badge-type <?= $typeClass ?>">
                                    <i class="fa-solid <?= $typeIcon ?> me-1"></i> <?= $typeLabel ?>
                                </span>
                            </td>
                            
                            <!-- Acquisition Source -->
                            <td>
                                <div class="traffic-details">
                                    <span class="traffic-main">
                                        <i class="fa-solid fa-share-nodes text-muted small me-1"></i>
                                        <?= htmlspecialchars($row['acquisition_source']) ?>
                                    </span>
                                    <?php if (!empty($row['utm_medium'])): ?>
                                        <span class="traffic-sub">Medium: <?= htmlspecialchars($row['utm_medium']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            
                            <!-- Campaign Info -->
                            <td>
                                <?php if (!empty($row['utm_campaign'])): ?>
                                    <span class="badge-source" title="Campaign Name">
                                        <i class="fa-solid fa-bullhorn text-muted me-1"></i>
                                        <?= htmlspecialchars($row['utm_campaign']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">No Campaign</span>
                                <?php endif; ?>
                            </td>
                            
                            <!-- Landing & Referrer -->
                            <td>
                                <div class="traffic-details" style="max-width: 250px;">
                                    <?php if (!empty($row['landing_page'])): ?>
                                        <span class="traffic-sub text-truncate" title="<?= htmlspecialchars($row['landing_page']) ?>">
                                            <i class="fa-solid fa-arrow-right-to-bracket me-1"></i>Landed: <?= htmlspecialchars($row['landing_page']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['referrer']) && $row['referrer'] !== 'Direct'): ?>
                                        <span class="traffic-sub text-truncate" title="<?= htmlspecialchars($row['referrer']) ?>">
                                            <i class="fa-solid fa-link me-1"></i>From: <?= htmlspecialchars(parse_url($row['referrer'], PHP_URL_HOST) ?: $row['referrer']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="traffic-sub"><i class="fa-solid fa-compass me-1"></i>Direct Entry</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            
                            <!-- Submission Date -->
                            <td>
                                <?php
                                $submittedDt = new DateTime($row['created_at'], new DateTimeZone('Europe/Dublin'));
                                ?>
                                <div class="fw-bold text-dark"><?= $submittedDt->format('d M Y') ?></div>
                                <div class="small text-muted"><?= $submittedDt->format('h:i A') ?></div>
                            </td>
                            
                            <!-- Action Link -->
                            <td>
                                <?php
                                $actionUrl = 'index.php?page=leads';
                                if ($row['lead_type'] === 'contact_inquiry') {
                                    $actionUrl = 'index.php?page=inquiries&tab=contact';
                                } elseif ($row['lead_type'] === 'product_query') {
                                    $actionUrl = 'index.php?page=inquiries&tab=product';
                                }
                                ?>
                                <a href="<?= $actionUrl ?>" class="action-link" target="_blank">
                                    View Details <i class="fa-solid fa-circle-chevron-right"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Pagination Wrap -->
    <?php if ($totalPages > 1): ?>
        <div class="ls-pagination-wrapper">
            <span class="pagination-info">Showing page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong></span>
            
            <ul class="pagination-controls">
                <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a href="?page=lead-sources&p=<?= $page - 1 ?>&q=<?= urlencode($searchQuery) ?>&df=<?= urlencode($dateFrom) ?>&dt=<?= urlencode($dateTo) ?>&src=<?= urlencode($filterSource) ?>&type=<?= urlencode($filterType) ?>" class="page-link">
                            <i class="fa-solid fa-chevron-left"></i>
                        </a>
                    </li>
                <?php endif; ?>
                
                <?php
                $range = 2;
                $start = max(1, $page - $range);
                $end = min($totalPages, $page + $range);
                for ($i = $start; $i <= $end; $i++):
                ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a href="?page=lead-sources&p=<?= $i ?>&q=<?= urlencode($searchQuery) ?>&df=<?= urlencode($dateFrom) ?>&dt=<?= urlencode($dateTo) ?>&src=<?= urlencode($filterSource) ?>&type=<?= urlencode($filterType) ?>" class="page-link"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <li class="page-item">
                        <a href="?page=lead-sources&p=<?= $page + 1 ?>&q=<?= urlencode($searchQuery) ?>&df=<?= urlencode($dateFrom) ?>&dt=<?= urlencode($dateTo) ?>&src=<?= urlencode($filterSource) ?>&type=<?= urlencode($filterType) ?>" class="page-link">
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // --- Chart 1: Channels Doughnut Chart ---
    const channelCtx = document.getElementById('channelBreakdownChart');
    if (channelCtx) {
        new Chart(channelCtx, {
            type: 'doughnut',
            data: {
                labels: <?= $chartSourcesLabelsJson ?>,
                datasets: [{
                    data: <?= $chartSourcesDataJson ?>,
                    backgroundColor: [
                        '#ea580c', // Dark Orange
                        '#0284c7', // Sky Blue
                        '#059669', // Emerald Green
                        '#7c3aed', // Purple
                        '#475569', // Slate Gray
                    ],
                    borderWidth: 2,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            font: { family: 'Outfit, sans-serif', size: 11, weight: '600' },
                            usePointStyle: true,
                            padding: 15
                        }
                    }
                },
                cutout: '65%'
            }
        });
    }

    // --- Chart 2: Campaigns Horizontal Bar Chart ---
    const campaignCtx = document.getElementById('campaignChart');
    if (campaignCtx) {
        new Chart(campaignCtx, {
            type: 'bar',
            data: {
                labels: <?= $chartCampaignLabelsJson ?>,
                datasets: [{
                    label: 'Leads generated',
                    data: <?= $chartCampaignDataJson ?>,
                    backgroundColor: '#7c3aed', // Purple
                    borderRadius: 6,
                    barThickness: 18,
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Outfit, sans-serif' }, precision: 0 }
                    },
                    y: {
                        grid: { display: false },
                        ticks: { font: { family: 'Outfit, sans-serif', weight: '600' } }
                    }
                }
            }
        });
    }
});
</script>
