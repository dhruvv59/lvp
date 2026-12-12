<?php
require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

$startDate = $_GET['start_date'] ?? null;
$endDate = $_GET['end_date'] ?? null;

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="leads_export_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
// Add BOM for Excel UTF-8 support
fputs($output, $bom =(chr(0xEF) . chr(0xBB) . chr(0xBF)));

fputcsv($output, [
    'Date', 'Time', 'Name', 'Email', 'Phone', 'Company', 
    'Enquiry Type (Interest)', 'Stage', 'Status', 
    'Enquiry Source (Page/Platform)', 'Deal Value'
]);

try {
    $whereClause = "1=1";
    $params = [];
    if ($startDate && $endDate) {
        $whereClause .= " AND DATE(created_at) >= ? AND DATE(created_at) <= ?";
        $params[] = $startDate;
        $params[] = $endDate;
    }

    $stmt = $cbPdo->prepare("
        SELECT 
            created_at, name, email, phone, company_name, 
            interest, stage, status, enquiry_source, deal_value 
        FROM chatbot_leads 
        WHERE $whereClause
        ORDER BY created_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    
    foreach ($rows as $r) {
        $timestamp = strtotime($r['created_at'] ?? 'now');
        $date = date('d-m-Y', $timestamp);
        $time = date('h:i A', $timestamp);
        fputcsv($output, [
            $date,
            $time,
            $r['name'],
            $r['email'],
            $r['phone'],
            $r['company_name'],
            $r['interest'],
            $r['stage'],
            $r['status'],
            $r['enquiry_source'],
            $r['deal_value']
        ]);
    }
} catch (Throwable $e) {
    fputcsv($output, ['Error generating export', $e->getMessage()]);
}
fclose($output);
