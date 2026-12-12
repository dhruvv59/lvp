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
        $leadId  = (int)($input['lead_id'] ?? 0);
        $title   = trim((string)($input['title'] ?? ''));
        $due     = trim((string)($input['due_date'] ?? ''));
        
        if ($title === '') {
            echo json_encode(['success' => false, 'error' => 'Title required']);
            exit;
        }
        
        $dueVal = $due !== '' ? date('Y-m-d H:i:s', strtotime($due)) : null;

        $user = cbCurrentUser();
        $stmt = $cbPdo->prepare("INSERT INTO chatbot_lead_tasks (lead_id, title, due_date, created_by) VALUES (?, ?, ?, ?)");
        $stmt->execute([$leadId > 0 ? $leadId : null, $title, $dueVal, $user['id']]);
        
        if ($leadId > 0) {
            cbLogActivity($cbPdo, $leadId, 'task_added', 'Created task: ' . $title);
        }
        
        echo json_encode(['success' => true]);
        
    } elseif ($action === 'toggle') {
        $taskId = (int)($input['id'] ?? 0);
        if ($taskId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid ID']);
            exit;
        }
        
        $stmt = $cbPdo->prepare("SELECT status, lead_id, title FROM chatbot_lead_tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        
        if ($task) {
            $newStatus = $task['status'] === 'done' ? 'open' : 'done';
            $cbPdo->prepare("UPDATE chatbot_lead_tasks SET status = ? WHERE id = ?")->execute([$newStatus, $taskId]);
            
            if ($task['lead_id'] > 0) {
                cbLogActivity($cbPdo, $task['lead_id'], 'task_updated', "Marked task '{$task['title']}' as {$newStatus}");
            }
            
            echo json_encode(['success' => true, 'new_status' => $newStatus]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Task not found']);
        }
        
    } elseif ($action === 'delete') {
        $taskId = (int)($input['id'] ?? 0);
        if ($taskId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid ID']);
            exit;
        }
        
        $stmt = $cbPdo->prepare("SELECT lead_id, title FROM chatbot_lead_tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        
        if ($task) {
            $cbPdo->prepare("DELETE FROM chatbot_lead_tasks WHERE id = ?")->execute([$taskId]);
            
            if ($task['lead_id'] > 0) {
                cbLogActivity($cbPdo, $task['lead_id'], 'task_deleted', "Deleted task: '{$task['title']}'");
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Task not found']);
        }
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
