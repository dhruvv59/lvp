<?php
require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? 'fetch';

try {
    if ($action === 'mark_read') {
        // Mark all as read
        $cbPdo->exec("UPDATE chatbot_leads SET is_read = 1 WHERE is_read = 0");
        echo json_encode(['success' => true]);
        exit;
    }

    // Default: fetch
    $countStmt = $cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE is_read = 0");
    $count = (int)$countStmt->fetchColumn();

    $leadsStmt = $cbPdo->query("SELECT id, name, interest, created_at FROM chatbot_leads WHERE is_read = 0 ORDER BY created_at DESC LIMIT 5");
    $recentLeads = $leadsStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'count' => $count,
        'leads' => $recentLeads
    ]);

} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
