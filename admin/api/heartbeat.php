<?php
// disable caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config.php';
checkLogin();
require_permission('dashboard.view', true);

// Check Session
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['logged_in' => false]);
    exit;
}

try {
    // 1. CRM Stats
    $total_leads   = $pdo->query("SELECT COUNT(*) FROM quote_requests")->fetchColumn();
    $leads_today   = $pdo->query("SELECT COUNT(*) FROM quote_requests WHERE created_at >= CURDATE()")->fetchColumn();
    $new_leads     = $pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status = 'New'")->fetchColumn();
    $unread_contact = 0;
    $unread_product = 0;
    try {
        $unread_contact = $pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE is_read = 0")->fetchColumn();
        $unread_product = $pdo->query("SELECT COUNT(*) FROM product_queries WHERE is_read = 0")->fetchColumn();
    } catch (Throwable $e) {}
    $unread_msg = $unread_contact + $unread_product;
    
    // 2. SEO & Content Stats (Senior Architect Spec)
    $total_blogs = $pdo->query("SELECT COUNT(*) FROM blog_posts")->fetchColumn();
    $published_blogs = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published'")->fetchColumn();
    $draft_blogs = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Draft'")->fetchColumn();
    $total_categories = $pdo->query("SELECT COUNT(*) FROM blog_categories")->fetchColumn();
    $total_views = $pdo->query("SELECT COUNT(*) FROM blog_views")->fetchColumn();
    $views_today = $pdo->query("SELECT COUNT(*) FROM blog_views WHERE DATE(viewed_at) = CURDATE()")->fetchColumn();
    $avg_seo_score = round($pdo->query("SELECT AVG(seo_score) FROM blog_posts")->fetchColumn() ?: 0);

    // 3. SEO Alerts
    $seo_alerts = [];
    $missing_meta = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE (meta_title IS NULL OR meta_title = '') OR (meta_description IS NULL OR meta_description = '')")->fetchColumn();
    if($missing_meta > 0) $seo_alerts[] = ["type" => "critical", "msg" => "$missing_meta posts missing Meta Title/Desc"];

    $low_score = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE seo_score < 50 AND status='Published'")->fetchColumn();
    if($low_score > 0) $seo_alerts[] = ["type" => "warning", "msg" => "$low_score published posts have poor SEO Score (<50)"];
    
    $no_img_alt = $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE image_alt_text IS NULL OR image_alt_text = ''")->fetchColumn();
    if($no_img_alt > 0) $seo_alerts[] = ["type" => "warning", "msg" => "$no_img_alt posts missing Image Alt Text"];

    // 2. Recent Leads (Top 5)
    $stmt = $pdo->query("SELECT * FROM quote_requests ORDER BY created_at DESC LIMIT 5");
    $recent_leads = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format dates for JS
    foreach($recent_leads as &$lead) {
        $lead['formatted_date'] = date('M d, Y', strtotime($lead['created_at']));
        $fn = $lead['first_name'] ?? '';
        $ln = $lead['last_name'] ?? '';
        $lead['initial'] = strtoupper(substr($fn, 0, 1) ?: substr($ln, 0, 1) ?: '?');
        $lead['full_name'] = htmlspecialchars(trim("$fn $ln") ?: 'Unknown');
        
        // Badge logic matching CSS
        $statusMap = [
            'New' => 'badge-new',
            'Contacted' => 'badge-contacted',
            'Closed' => 'badge-closed'
        ];
        $lead['badge_class'] = $statusMap[$lead['status']] ?? 'badge-default';
    }

    // 3. Recent Activity (Top 5 newest across modules)
    $recentActivities = [];
    $activityBlog = $pdo->query("SELECT title AS text, 'Blog Post' AS type, created_at, 'fa-pen-nib' AS icon, 'text-primary' AS icon_color FROM blog_posts ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $activityQuote = $pdo->query("SELECT CONCAT(CASE WHEN COALESCE(NULLIF(TRIM(first_name), ''), NULLIF(TRIM(last_name), '')) IS NULL THEN 'Someone' ELSE COALESCE(NULLIF(TRIM(first_name), ''), TRIM(last_name)) END, ' requested a quote') AS text, 'Quote Request' AS type, created_at, 'fa-file-invoice' AS icon, 'text-success' AS icon_color FROM quote_requests ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $activityContact = $pdo->query("SELECT CONCAT(CASE WHEN NULLIF(TRIM(name), '') IS NULL THEN 'Someone' ELSE TRIM(name) END, ' sent a message') AS text, 'Contact Message' AS type, created_at, 'fa-envelope' AS icon, 'text-warning' AS icon_color FROM contact_inquiries ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

    $recentActivities = array_merge($activityBlog, $activityQuote, $activityContact);
    usort($recentActivities, function ($a, $b) {
        return strtotime($b['created_at']) <=> strtotime($a['created_at']);
    });
    $recentActivities = array_slice($recentActivities, 0, 5);
    foreach ($recentActivities as &$activity) {
        $activity['formatted_time'] = date('M d, g:i A', strtotime($activity['created_at']));
    }
    unset($activity);

    echo json_encode([
        'logged_in' => true,
        'stats' => [
            'total_leads' => number_format($total_leads),
            'leads_today' => number_format($leads_today),
            'unread_msg'  => number_format($unread_msg),
            'total_blogs' => number_format($total_blogs),
            'published_blogs' => number_format($published_blogs),
            'draft_blogs' => number_format($draft_blogs),
            'total_categories' => number_format($total_categories),
            'total_views' => number_format($total_views),
            'views_today' => number_format($views_today),
            'avg_seo_score' => $avg_seo_score 
        ],
        'seo_alerts' => $seo_alerts,
        'recent_leads' => $recent_leads,
        'recent_activities' => $recentActivities
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>

