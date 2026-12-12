<?php
/**
 * Heavy dashboard metrics (charts + CRM) — single source for dashboard-metrics API
 * and optional eager renders. Keep in sync with dashboard business rules.
 */
declare(strict_types=1);

/**
 * @return array<string,mixed>
 */
function lvp_dashboard_fetch_payload(PDO $pdo, array $ctx): array
{
    $showLeads = (bool)($ctx['showLeads'] ?? false);
    $showInquiries = (bool)($ctx['showInquiries'] ?? false);
    $showContent = (bool)($ctx['showContent'] ?? false);
    $showSecurity = (bool)($ctx['showSecurity'] ?? false);
    $slaCritH = (int)($ctx['slaCritH'] ?? 48);
    $anomalyPct = (int)($ctx['anomalyPct'] ?? 200);
    $anomalyLeadPct = (int)($ctx['anomalyLeadPct'] ?? 200);

    $out = [
        'published_blogs' => 0,
        'draft_blogs' => 0,
        'total_views' => 0,
        'views_today' => 0,
        'char_dates' => [],
        'visits_data' => [],
        'leads_data' => [],
        'forecastNote' => '',
        'visitAnomaly' => ['active' => false, 'message' => ''],
        'leadAnomaly' => ['active' => false, 'message' => ''],
        'chartLabels' => [],
        'visitsExtended' => [],
        'leadsExtended' => [],
        'forecastOnly' => [],
        'cohortLabels' => [],
        'cohortQuotes' => [],
        'cohortClosed' => [],
        'topPages' => [],
        'activities' => [],
        'crm' => null,
    ];

    $stmt = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published'");
    $out['published_blogs'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Draft'");
    $out['draft_blogs'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->query("SELECT COUNT(*) FROM blog_views");
    $out['total_views'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->query("SELECT COUNT(*) FROM blog_views WHERE DATE(viewed_at) = CURDATE()");
    $out['views_today'] = (int)$stmt->fetchColumn();

    $char_dates = [];
    $visits_data = [];
    $leads_data = [];

    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $char_dates[] = date('M d', strtotime($date));
        $vStmt = $pdo->prepare("SELECT COUNT(*) FROM visitor_tracking WHERE DATE(visit_time) = ?");
        $vStmt->execute([$date]);
        $visits_data[] = (int)$vStmt->fetchColumn();
        if ($showLeads) {
            $lStmt = $pdo->prepare("SELECT 
                (SELECT COUNT(*) FROM quote_requests WHERE DATE(created_at) = ?) +
                (SELECT COUNT(*) FROM contact_inquiries WHERE DATE(created_at) = ?) +
                (SELECT COUNT(*) FROM product_queries WHERE DATE(created_at) = ?)");
            $lStmt->execute([$date, $date, $date]);
        } else {
            $lStmt = $pdo->prepare("SELECT 
                (SELECT COUNT(*) FROM contact_inquiries WHERE DATE(created_at) = ?) +
                (SELECT COUNT(*) FROM product_queries WHERE DATE(created_at) = ?)");
            $lStmt->execute([$date, $date]);
        }
        $leads_data[] = (int)$lStmt->fetchColumn();
    }

    $last7 = array_slice($leads_data, -7);
    $forecastAvg = count($last7) ? array_sum($last7) / count($last7) : 0;
    $out['forecastNote'] = '7-day avg new leads/day: ' . number_format($forecastAvg, 1);

    $lastVisit = end($visits_data) ?: 0;
    $prevVisits = array_slice($visits_data, 0, -1);
    $visitAvg = count($prevVisits) ? array_sum($prevVisits) / count($prevVisits) : 0;
    if ($visitAvg > 0 && $lastVisit >= ($visitAvg * ($anomalyPct / 100))) {
        $out['visitAnomaly'] = ['active' => true, 'message' => 'Traffic spike: today vs 30-day avg is +' . round((($lastVisit / $visitAvg) - 1) * 100) . '%.'];
    }

    $lastLeadDay = (int)(end($leads_data) ?: 0);
    $prevLeadSlice = array_slice($leads_data, 0, -1);
    $leadDayAvg = count($prevLeadSlice) ? (array_sum($prevLeadSlice) / count($prevLeadSlice)) : 0.0;
    if ($leadDayAvg > 0 && $lastLeadDay >= ($leadDayAvg * ($anomalyLeadPct / 100))) {
        $out['leadAnomaly'] = ['active' => true, 'message' => 'Lead spike: today vs prior 29-day avg +' . round((($lastLeadDay / $leadDayAvg) - 1) * 100) . '%.'];
    } elseif ($leadDayAvg > 0 && $lastLeadDay > 0 && $lastLeadDay < ($leadDayAvg * (100 / max($anomalyLeadPct, 100)))) {
        $out['leadAnomaly'] = ['active' => true, 'message' => 'Lead drop: today is well below the recent daily average — check sources and SLA.'];
    }

    $forecastLabels = [];
    $forecastVals = [];
    for ($fi = 1; $fi <= 7; $fi++) {
        $forecastLabels[] = date('M d', strtotime("+{$fi} days"));
        $forecastVals[] = round($forecastAvg, 2);
    }
    $out['char_dates'] = $char_dates;
    $out['visits_data'] = $visits_data;
    $out['leads_data'] = $leads_data;
    $out['chartLabels'] = array_merge($char_dates, $forecastLabels);
    $out['visitsExtended'] = array_merge($visits_data, array_fill(0, 7, null));
    $out['leadsExtended'] = array_merge($leads_data, array_fill(0, 7, null));
    $out['forecastOnly'] = array_merge(array_fill(0, count($char_dates), null), $forecastVals);

    $crm = [
        'funnel' => ['New' => 0, 'Contacted' => 0, 'In Progress' => 0, 'Closed' => 0],
        'sourceBreakdown' => [],
        'leadsToday' => 0,
        'leadsNeedingActionToday' => 0,
        'overdueFollowups' => 0,
        'duplicateGroupCount' => 0,
        'atRiskCount' => 0,
        'stageAging' => [],
        'stageStuck' => [],
        'heatmap' => [],
        'heatmapMax' => 1,
        'cohortWeeks' => [],
        'recentLeadsPick' => [],
        'adminOptions' => [],
        'dataQualityPct' => null,
        'disposableLeadCount' => 0,
        'weakPhoneCount' => 0,
    ];

    if ($showLeads) {
        $quoteCols = [];
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM quote_requests")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $c) {
                $name = (string)($c['Field'] ?? '');
                if ($name !== '') {
                    $quoteCols[$name] = true;
                }
            }
        } catch (Throwable $e) {
            // Keep an empty map; queries below will use conservative fallbacks.
            $quoteCols = [];
        }
        $hasLeadSource = isset($quoteCols['lead_source']);
        $hasFollowUpAt = isset($quoteCols['follow_up_at']);
        $hasCallbackAt = isset($quoteCols['callback_at']);
        $hasLastStatusAt = isset($quoteCols['last_status_at']);

        foreach ($pdo->query("SELECT status, COUNT(*) AS c FROM quote_requests GROUP BY status")->fetchAll() as $row) {
            $st = (string)$row['status'];
            if (isset($crm['funnel'][$st])) {
                $crm['funnel'][$st] = (int)$row['c'];
            }
        }
        $sourceSql = $hasLeadSource
            ? "SELECT COALESCE(NULLIF(TRIM(lead_source), ''), 'website_form') AS src, COUNT(*) AS c FROM quote_requests GROUP BY src ORDER BY c DESC"
            : "SELECT 'website_form' AS src, COUNT(*) AS c FROM quote_requests";
        $sourceStmt = $pdo->query($sourceSql);
        foreach ($sourceStmt->fetchAll() as $r) {
            $crm['sourceBreakdown'][] = ['src' => 'quotes:' . $r['src'], 'c' => (int)$r['c']];
        }
        if ($showInquiries) {
            $crm['sourceBreakdown'][] = ['src' => 'contact_inquiries (all)', 'c' => (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries")->fetchColumn()];
            $crm['sourceBreakdown'][] = ['src' => 'product_queries (all)', 'c' => (int)$pdo->query("SELECT COUNT(*) FROM product_queries")->fetchColumn()];
        }
        $crm['leadsToday'] = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE DATE(created_at) = CURDATE()")->fetchColumn();
        $needsActionParts = ["DATE(created_at) = CURDATE()"];
        if ($hasFollowUpAt) {
            $needsActionParts[] = "(follow_up_at IS NOT NULL AND DATE(follow_up_at) <= CURDATE())";
        }
        if ($hasCallbackAt) {
            $needsActionParts[] = "(callback_at IS NOT NULL AND DATE(callback_at) <= CURDATE())";
        }
        $crm['leadsNeedingActionToday'] = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status <> 'Closed' AND (" . implode(' OR ', $needsActionParts) . ")")->fetchColumn();
        if ($hasFollowUpAt) {
            $crm['overdueFollowups'] = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE follow_up_at IS NOT NULL AND follow_up_at < NOW() AND status <> 'Closed'")->fetchColumn();
        } else {
            $crm['overdueFollowups'] = 0;
        }
        $riskAgeExpr = $hasLastStatusAt ? "COALESCE(last_status_at, created_at)" : "created_at";
        $crm['atRiskCount'] = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status IN ('New','Contacted','In Progress')
            AND (
                (status = 'New' AND TIMESTAMPDIFF(HOUR, created_at, NOW()) >= {$slaCritH})
                OR (status IN ('Contacted','In Progress') AND TIMESTAMPDIFF(HOUR, {$riskAgeExpr}, NOW()) >= {$slaCritH})
            )")->fetchColumn();
        $dupStmt = $pdo->query("SELECT COUNT(*) FROM (
            SELECT email FROM quote_requests WHERE email IS NOT NULL AND TRIM(email) <> '' GROUP BY email HAVING COUNT(*) > 1
        ) t");
        $crm['duplicateGroupCount'] = (int)$dupStmt->fetchColumn();
        $dqRow = $pdo->query("SELECT COUNT(*) AS total,
            SUM(email IS NOT NULL AND TRIM(email) <> '') AS has_email,
            SUM(phone IS NOT NULL AND TRIM(phone) <> '') AS has_phone,
            SUM(eircode IS NOT NULL AND TRIM(eircode) <> '') AS has_eir,
            SUM(message IS NOT NULL AND TRIM(message) <> '') AS has_msg
            FROM quote_requests WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch();
        if ($dqRow && (int)$dqRow['total'] > 0) {
            $t = (int)$dqRow['total'];
            $crm['dataQualityPct'] = round(((int)$dqRow['has_email'] + (int)$dqRow['has_phone'] + (int)$dqRow['has_eir'] + (int)$dqRow['has_msg']) / (4 * $t) * 100, 1);
        }
        $emRows = $pdo->query("SELECT DISTINCT email FROM quote_requests WHERE email IS NOT NULL AND TRIM(email) <> '' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);
        $disp = 0;
        foreach ($emRows as $em) {
            if (is_disposable_email((string)$em)) {
                $disp++;
            }
        }
        $crm['disposableLeadCount'] = $disp;
        $cohortWeeks = [];
        for ($iw = 7; $iw >= 0; $iw--) {
            $wEnd = date('Y-m-d', strtotime('-' . ($iw * 7) . ' days'));
            $wStart = date('Y-m-d', strtotime($wEnd . ' -6 days'));
            $stmtW = $pdo->prepare("SELECT COUNT(*) FROM quote_requests WHERE DATE(created_at) BETWEEN ? AND ?");
            $stmtW->execute([$wStart, $wEnd]);
            $qN = (int)$stmtW->fetchColumn();
            $stmtC = $pdo->prepare("SELECT COUNT(*) FROM quote_requests WHERE status = 'Closed' AND DATE(created_at) BETWEEN ? AND ?");
            $stmtC->execute([$wStart, $wEnd]);
            $cN = (int)$stmtC->fetchColumn();
            $cohortWeeks[] = ['label' => date('M j', strtotime($wStart)) . ' – ' . date('M j', strtotime($wEnd)), 'quotes' => $qN, 'closed' => $cN];
        }
        $crm['cohortWeeks'] = $cohortWeeks;
        $stageStuck = [];
        foreach (['New', 'Contacted', 'In Progress'] as $stKey) {
            $stSql = $pdo->prepare("SELECT id, first_name, last_name, email, status,
                TIMESTAMPDIFF(DAY, {$riskAgeExpr}, NOW()) AS stuck_days
                FROM quote_requests WHERE status = ?
                ORDER BY {$riskAgeExpr} ASC LIMIT 6");
            $stSql->execute([$stKey]);
            $stageStuck[$stKey] = $stSql->fetchAll();
        }
        $crm['stageStuck'] = $stageStuck;
        try {
            $crm['weakPhoneCount'] = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                AND phone IS NOT NULL AND TRIM(phone) <> ''
                AND CHAR_LENGTH(TRIM(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''))) < 7")->fetchColumn();
        } catch (Throwable $e) {
            $crm['weakPhoneCount'] = 0;
        }
        $crm['adminOptions'] = $pdo->query("SELECT id, name FROM admins WHERE is_active = 1 ORDER BY name")->fetchAll();
        $crm['stageAging'] = $pdo->query("SELECT status,
            ROUND(AVG(TIMESTAMPDIFF(DAY, {$riskAgeExpr}, NOW())), 1) AS avg_days
            FROM quote_requests WHERE status IN ('New','Contacted','In Progress','Closed')
            GROUP BY status")->fetchAll();
        $heatmap = [];
        $heatmapMax = 1;
        $hmStmt = $pdo->query("SELECT DAYOFWEEK(created_at) AS dow, HOUR(created_at) AS hr, COUNT(*) AS c
            FROM quote_requests WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY dow, hr");
        foreach ($hmStmt->fetchAll() as $r) {
            $d = (int)$r['dow'];
            $h = (int)$r['hr'];
            if (!isset($heatmap[$d])) {
                $heatmap[$d] = [];
            }
            $heatmap[$d][$h] = (int)$r['c'];
            $heatmapMax = max($heatmapMax, (int)$r['c']);
        }
        $crm['heatmap'] = $heatmap;
        $crm['heatmapMax'] = $heatmapMax;
        $crm['recentLeadsPick'] = $pdo->query("SELECT id, CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) AS label FROM quote_requests ORDER BY created_at DESC LIMIT 12")->fetchAll();
        $out['crm'] = $crm;
        $out['cohortLabels'] = array_column($cohortWeeks, 'label');
        $out['cohortQuotes'] = array_column($cohortWeeks, 'quotes');
        $out['cohortClosed'] = array_column($cohortWeeks, 'closed');
    }

    $topStmt = $pdo->query("SELECT page_visited, COUNT(*) AS c FROM visitor_tracking WHERE visit_time >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND page_visited IS NOT NULL AND page_visited <> '' GROUP BY page_visited ORDER BY c DESC LIMIT 5");
    $out['topPages'] = $topStmt->fetchAll();

    $activities = [];
    $bStmt = $pdo->query("SELECT title as text, 'Blog Post' as type, created_at, 'fa-pen-nib' as icon, 'text-primary' as icon_color FROM blog_posts ORDER BY created_at DESC LIMIT 5");
    $activities = array_merge($activities, $bStmt->fetchAll(PDO::FETCH_ASSOC));
    if ($showLeads) {
        $qStmt = $pdo->query("SELECT CONCAT(CASE WHEN COALESCE(NULLIF(TRIM(first_name), ''), NULLIF(TRIM(last_name), '')) IS NULL THEN 'Someone' ELSE COALESCE(NULLIF(TRIM(first_name), ''), TRIM(last_name)) END, ' requested a quote') as text, 'Quote Request' as type, created_at, 'fa-file-invoice' as icon, 'text-success' as icon_color FROM quote_requests ORDER BY created_at DESC LIMIT 5");
        $activities = array_merge($activities, $qStmt->fetchAll(PDO::FETCH_ASSOC));
    }
    if ($showInquiries) {
        $cStmt = $pdo->query("SELECT CONCAT(CASE WHEN NULLIF(TRIM(name), '') IS NULL THEN 'Someone' ELSE TRIM(name) END, ' sent a message') as text, 'Contact Message' as type, created_at, 'fa-envelope' as icon, 'text-warning' as icon_color FROM contact_inquiries ORDER BY created_at DESC LIMIT 5");
        $activities = array_merge($activities, $cStmt->fetchAll(PDO::FETCH_ASSOC));
    }
    usort($activities, function ($a, $b) {
        return strtotime($b['created_at']) <=> strtotime($a['created_at']);
    });
    $out['activities'] = array_slice($activities, 0, 5);

    $out['security'] = [
        'failedLogins24h' => 0,
        'securityEvents24h' => 0,
        'suspiciousActivity24h' => 0,
        'blockedIpCount24h' => 0,
        'bulkOps24h' => 0,
        'exportCount24h' => 0,
        'bulkDeleteCount24h' => 0,
        'anomalyExportBurst' => false,
        'anomalyBulkDeleteBurst' => false,
    ];
    if ($showSecurity) {
        try {
            $out['security']['failedLogins24h'] = (int)$pdo->query("SELECT COUNT(*) FROM admin_login_history WHERE login_time >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND status <> 'Success'")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $pdo->query("SELECT 1 FROM auth_security_events LIMIT 1");
            $out['security']['securityEvents24h'] = (int)$pdo->query("SELECT COUNT(*) FROM auth_security_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $out['security']['suspiciousActivity24h'] = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action IN ('permission_denied','csrf_failed')")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $out['security']['blockedIpCount24h'] = (int)$pdo->query("SELECT COUNT(*) FROM blocked_ips WHERE blocked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $out['security']['bulkOps24h'] = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                AND (action LIKE 'bulk_%' OR action IN ('leads_bulk_assign','leads_bulk_priority','leads_csv_export','lead_merge'))")->fetchColumn();
            $out['security']['exportCount24h'] = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action = 'leads_csv_export'")->fetchColumn();
            $out['security']['bulkDeleteCount24h'] = (int)$pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND action IN ('bulk_blog_deleted','blog_post_deleted','blog_deleted')")->fetchColumn();
        } catch (Throwable $e) {
        }
        $out['security']['anomalyExportBurst'] = $out['security']['exportCount24h'] >= 5;
        $out['security']['anomalyBulkDeleteBurst'] = $out['security']['bulkDeleteCount24h'] >= 8;
    }

    return $out;
}
