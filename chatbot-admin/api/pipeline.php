<?php
require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

header('Content-Type: application/json');
$input = json_decode(file_get_contents('php://input'), true) ?: [];

$action = $input['action'] ?? '';
$csrf   = $input['csrf_token'] ?? '';

if (!cbVerifyCsrf($csrf)) {
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

try {
    if ($action === 'move') {
        $id = (int)($input['id'] ?? 0);
        $stage = trim((string)($input['stage'] ?? ''));
        $reason = trim((string)($input['lost_reason'] ?? ''));
        
        if ($id <= 0 || $stage === '') {
            echo json_encode(['success' => false, 'error' => 'Invalid input']);
            exit;
        }

        $stmt = $cbPdo->prepare("UPDATE chatbot_leads SET stage = ?, lost_reason = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$stage, $reason ?: null, $id]);
        
        cbLogActivity($cbPdo, $id, 'pipeline_move', "Moved on kanban board to: $stage" . ($reason ? " (Reason: $reason)" : ''));
        
        echo json_encode(['success' => true]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
