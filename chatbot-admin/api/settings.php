<?php
require_once '../config.php';

cbCheckLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!cbVerifyCsrf($input['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$action = $input['action'] ?? '';

try {
    switch ($action) {
        // --- USERS ---
        case 'add_user':
            $name = trim($input['name'] ?? '');
            $email = trim($input['email'] ?? '');
            $type = trim($input['type'] ?? 'admin');
            $pass = trim($input['password'] ?? '');

            if (!$name || !$email || !$pass) {
                echo json_encode(['success' => false, 'error' => 'Missing fields']);
                exit;
            }
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            
            $stmt = $cbPdo->prepare("INSERT INTO chatbot_admin_users (name, email, password_hash, type) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $email, $hash, $type]);
            echo json_encode(['success' => true]);
            break;

        case 'update_password':
            $newPass = trim($input['password'] ?? '');
            if (!$newPass) {
                echo json_encode(['success' => false, 'error' => 'Empty password']);
                exit;
            }
            $hash = password_hash($newPass, PASSWORD_BCRYPT);
            $userId = $_SESSION['cb_admin_id'];
            $stmt = $cbPdo->prepare("UPDATE chatbot_admin_users SET password_hash = ? WHERE id = ?");
            $stmt->execute([$hash, $userId]);
            echo json_encode(['success' => true]);
            break;

        // --- LOST REASONS ---
        case 'add_lost_reason':
            $name = trim($input['name'] ?? '');
            if ($name) {
                $cbPdo->prepare("INSERT INTO chatbot_lost_reasons (name) VALUES (?)")->execute([$name]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'edit_lost_reason':
            $id = (int)($input['id'] ?? 0);
            $name = trim($input['name'] ?? '');
            if ($id && $name) {
                $cbPdo->prepare("UPDATE chatbot_lost_reasons SET name = ? WHERE id = ?")->execute([$name, $id]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'delete_lost_reason':
            $id = (int)($input['id'] ?? 0);
            if ($id) $cbPdo->prepare("DELETE FROM chatbot_lost_reasons WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        // --- SOURCES ---
        case 'add_source':
            $name = trim($input['name'] ?? '');
            if ($name) $cbPdo->prepare("INSERT INTO chatbot_enquiry_sources (name) VALUES (?)")->execute([$name]);
            echo json_encode(['success' => true]);
            break;

        case 'edit_source':
            $id = (int)($input['id'] ?? 0);
            $name = trim($input['name'] ?? '');
            if ($id && $name) $cbPdo->prepare("UPDATE chatbot_enquiry_sources SET name = ? WHERE id = ?")->execute([$name, $id]);
            echo json_encode(['success' => true]);
            break;

        case 'delete_source':
            $id = (int)($input['id'] ?? 0);
            if ($id) $cbPdo->prepare("DELETE FROM chatbot_enquiry_sources WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        // --- PRODUCTS ---
        case 'add_product':
            $name = trim($input['name'] ?? '');
            $price = (float)($input['price'] ?? 0);
            $freq = trim($input['frequency'] ?? 'one-time');
            if ($name) {
                $cbPdo->prepare("INSERT INTO chatbot_products (name, price, frequency) VALUES (?, ?, ?)")->execute([$name, $price, $freq]);
            }
            echo json_encode(['success' => true]);
            break;
            
        case 'delete_product':
            $id = (int)($input['id'] ?? 0);
            if ($id) $cbPdo->prepare("DELETE FROM chatbot_products WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        // --- EXTRA INFO FIELDS ---
        case 'add_extra_field':
            $name = trim($input['name'] ?? '');
            $type = trim($input['type'] ?? 'text');
            if ($name) {
                $cbPdo->prepare("INSERT INTO chatbot_extra_fields (field_name, field_type) VALUES (?, ?)")->execute([$name, $type]);
            }
            echo json_encode(['success' => true]);
            break;
            
        case 'delete_extra_field':
            $id = (int)($input['id'] ?? 0);
            if ($id) $cbPdo->prepare("DELETE FROM chatbot_extra_fields WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        // --- REPLY TEMPLATES ---
        case 'add_template':
            $name = trim($input['name'] ?? '');
            $body = trim($input['body'] ?? '');
            if ($name && $body) {
                $cbPdo->prepare("INSERT INTO chatbot_reply_templates (name, body) VALUES (?, ?)")->execute([$name, $body]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'delete_template':
            $id = (int)($input['id'] ?? 0);
            if ($id) $cbPdo->prepare("DELETE FROM chatbot_reply_templates WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
