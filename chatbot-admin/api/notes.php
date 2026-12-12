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
    if ($action === 'add') {
        $leadId = (int)($input['lead_id'] ?? 0);
        $text   = trim((string)($input['text'] ?? ''));
        
        if ($leadId <= 0 || $text === '') {
            echo json_encode(['success' => false, 'error' => 'Invalid input']);
            exit;
        }

        $user = cbCurrentUser();
        $stmt = $cbPdo->prepare("INSERT INTO chatbot_lead_notes (lead_id, author_id, author_name, note_text) VALUES (?, ?, ?, ?)");
        $stmt->execute([$leadId, $user['id'], $user['name'], $text]);
        
        cbLogActivity($cbPdo, $leadId, 'note_added', 'Added a new note');
        
        echo json_encode(['success' => true]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
