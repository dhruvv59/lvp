<?php
require_once '../config.php';

// Ensure user is logged in
cbCheckLogin();

header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

// Basic CSRF validation
$csrfToken = $input['csrf_token'] ?? '';
if (!cbVerifyCsrf($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$action = $input['action'] ?? '';

try {
    switch ($action) {
        case 'save_theme':
            $primaryColor = $input['primary_color'] ?? '#00bcd4';
            $headerColor  = $input['header_color'] ?? '#ffffff';
            $launcherColor = $input['launcher_color'] ?? '#f59e0b';
            
            // Example of a real PDO prepared statement updating bot settings
            // We assume a `chatbot_settings` table exists for storing generic JSON or key-value configs
            $stmt = $cbPdo->prepare("
                INSERT INTO chatbot_settings (setting_key, setting_value) 
                VALUES ('theme_config', ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $themeConfig = json_encode([
                'primary_color' => $primaryColor,
                'header_color' => $headerColor,
                'launcher_color' => $launcherColor
            ]);
            $stmt->execute([$themeConfig, $themeConfig]);
            
            echo json_encode(['success' => true]);
            break;

        case 'save_flow':
            $flowData = $input['flow_data'] ?? [];
            
            $stmt = $cbPdo->prepare("
                INSERT INTO chatbot_settings (setting_key, setting_value) 
                VALUES ('flow_config', ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $flowJson = json_encode($flowData);
            $stmt->execute([$flowJson, $flowJson]);
            
            echo json_encode(['success' => true]);
            break;

        case 'save_settings':
            $privacyUrl = $input['privacy_url'] ?? '';
            $hideBranding = !empty($input['hide_branding']) ? 1 : 0;
            $allowedDomains = $input['allowed_domains'] ?? '';
            
            $stmt = $cbPdo->prepare("
                INSERT INTO chatbot_settings (setting_key, setting_value) 
                VALUES ('general_config', ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $configJson = json_encode([
                'privacy_url' => $privacyUrl,
                'hide_branding' => $hideBranding,
                'allowed_domains' => $allowedDomains
            ]);
            $stmt->execute([$configJson, $configJson]);
            
            echo json_encode(['success' => true]);
            break;

        case 'save_email':
            $emails = $input['emails'] ?? '';
            
            $stmt = $cbPdo->prepare("
                INSERT INTO chatbot_settings (setting_key, setting_value) 
                VALUES ('notification_emails', ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $stmt->execute([$emails, $emails]);
            
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }
} catch (PDOException $e) {
    error_log("Bot Builder DB Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error occurred']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
