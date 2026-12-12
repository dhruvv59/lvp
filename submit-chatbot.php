<?php
require_once __DIR__ . '/admin/config.php';
require_once __DIR__ . '/admin/classes/EmailSender.php';
require_once __DIR__ . '/admin/classes/EnterpryzeService.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Ensure the new isolated table exists
function ensureChatbotLeadsTable(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;

    $sql = "CREATE TABLE IF NOT EXISTS chatbot_leads (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        path_taken VARCHAR(100) NOT NULL DEFAULT '',
        name VARCHAR(255) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        phone VARCHAR(100) NOT NULL DEFAULT '',
        eircode VARCHAR(50) DEFAULT NULL,
        street VARCHAR(500) DEFAULT NULL,
        interest VARCHAR(255) DEFAULT NULL,
        power_usage VARCHAR(100) DEFAULT NULL,
        timeline VARCHAR(100) DEFAULT NULL,
        referral_source VARCHAR(255) DEFAULT NULL,
        enquiry_source VARCHAR(100) DEFAULT NULL,
        enquiry_url VARCHAR(1000) DEFAULT NULL,
        referrer_url VARCHAR(1000) DEFAULT NULL,
        message TEXT DEFAULT NULL,
        conversation_log LONGTEXT DEFAULT NULL,
        db_status VARCHAR(20) DEFAULT 'pending',
        email_status VARCHAR(20) DEFAULT 'skipped',
        api_status VARCHAR(20) DEFAULT 'skipped',
        failed_reason TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        error_log("Chatbot table creation failed: " . $e->getMessage());
    }

    $columnsToAdd = [
        'enquiry_source' => 'VARCHAR(100) DEFAULT NULL',
        'enquiry_url' => 'VARCHAR(1000) DEFAULT NULL',
        'referrer_url' => 'VARCHAR(1000) DEFAULT NULL',
        'conversation_log' => 'LONGTEXT DEFAULT NULL',
        'db_status' => "VARCHAR(20) DEFAULT 'pending'",
        'email_status' => "VARCHAR(20) DEFAULT 'skipped'",
        'api_status' => "VARCHAR(20) DEFAULT 'skipped'",
        'failed_reason' => 'TEXT DEFAULT NULL'
    ];

    foreach ($columnsToAdd as $col => $def) {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM chatbot_leads LIKE '$col'");
            if ($stmt && $stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE chatbot_leads ADD COLUMN $col $def");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $ready = true;
}

ensureChatbotLeadsTable($pdo);

// Read JSON Payload or fallback to POST
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    if (!empty($_POST)) {
        $data = $_POST;
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON payload and empty POST data']);
        exit;
    }
}

// Extract fields
$pathTaken = trim($data['path_taken'] ?? '');
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$phone = trim($data['phone'] ?? '');
$addressInput = trim($data['address'] ?? '');
$interest = trim($data['interest'] ?? '');
$powerUsage = trim($data['power_usage'] ?? '');
$timeline = trim($data['timeline'] ?? '');
$referralSource = trim($data['referral_source'] ?? '');
$enquirySource = trim($data['enquiry_source'] ?? 'Web');
$message = trim($data['message'] ?? '');
$conversationLog = !empty($data['conversation_log']) ? json_encode($data['conversation_log']) : null;
$enquiryUrl = trim($data['enquiry_url'] ?? '');
$referrerUrl = trim($data['referrer_url'] ?? '');

// Simple logic to extract eircode (same as main form logic if needed)
$eircode = '';
$street = $addressInput;
$eircodePattern = '/\b([A-Za-z]\d{2}\s?[A-Za-z0-9]{4})\b/u';
if ($street !== '' && preg_match($eircodePattern, $street, $m)) {
    $eircode = strtoupper(str_replace(' ', '', $m[1]));
    $street = trim((string) preg_replace($eircodePattern, '', $street, 1));
    $street = trim($street, " ,.-\t\n\r\0\x0B");
}

$dbStatus = 'failed';
$emailStatus = 'skipped';
$apiStatus = 'skipped';
$errors = [];

// 1. Get original tracking data from visitor_tracking securely
function maskIpAddressForTracking(string $ip): string {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        $parts[3] = '0';
        return implode('.', $parts);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        if ($bin !== false) {
            $masked = substr($bin, 0, 6) . str_repeat("\x00", 10);
            return inet_ntop($masked) ?: $ip;
        }
    }
    return $ip;
}

try {
    // Try to find the real visitor based on IP
    $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (strpos($clientIp, ',') !== false) {
        $clientIp = explode(',', $clientIp)[0];
    }
    $clientIp = trim($clientIp);
    $maskedIp = maskIpAddressForTracking($clientIp);
    
    $vStmt = $pdo->prepare("SELECT referrer FROM visitor_tracking WHERE ip_address = ? ORDER BY id DESC LIMIT 1");
    $vStmt->execute([$maskedIp]);
    $visitor = $vStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($visitor && !empty($visitor['referrer']) && $visitor['referrer'] !== 'Direct') {
        $realReferrer = 'System Tracked: ' . $visitor['referrer'];
        if (empty($referralSource)) {
            $referralSource = $realReferrer;
        } else if (strpos(strtolower($referralSource), strtolower($visitor['referrer'])) === false) {
            $referralSource = $referralSource . ' | ' . $realReferrer;
        }
    }
} catch (Throwable $e) {
    // Silently continue if tracking lookup fails
}

// 2. Save to Database
try {
    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("INSERT INTO chatbot_leads (
        path_taken, name, email, phone, eircode, street, interest, power_usage, timeline, referral_source, enquiry_source, message, conversation_log, enquiry_url, referrer_url, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $stmt->execute([
        $pathTaken, $name, $email, $phone, $eircode, $street, $interest, $powerUsage, $timeline, $referralSource, $enquirySource, $message, $conversationLog, $enquiryUrl, $referrerUrl, $now
    ]);
    
    $leadId = (int)$pdo->lastInsertId();
    $dbStatus = 'success';
} catch (PDOException $e) {
    $errors[] = 'DB: ' . $e->getMessage();
}

$isLocal = defined('IS_LOCAL') ? IS_LOCAL : false;

// 3. Send Email Notification
if ($dbStatus === 'success') {
    if (!$isLocal) {
        $emailSender = new EmailSender();
        
        // Prepare data format for EmailSender
        $emailData = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'address' => $street,
            'eircode' => $eircode,
            'property_type' => 'Chatbot Lead',
            'interest' => $interest . ($powerUsage ? " (Usage: $powerUsage)" : ""),
            'bills' => '',
            'message' => ($timeline ? "Timeline: $timeline\n" : "") . 
                         ($referralSource ? "Referral: $referralSource\n" : "") . 
                         "Message: $message",
            'conversation_log' => !empty($data['conversation_log']) ? $data['conversation_log'] : null
        ];
        
        // Extra email ONLY for chatbot leads
        $extraEmails = ['jaydipbhalani140194@gmail.com']; 

        // We use the dedicated sendChatbotNotification for chatbot leads
        $emailStatus = $emailSender->sendChatbotNotification($emailData, $extraEmails) ? 'success' : 'failed';
        if ($emailStatus !== 'success') {
            $errors[] = 'Email: failed to send notification';
        }
    } else {
        $emailStatus = 'skipped (local)';
    }
}

// 4. Send to Enterpryze CRM
if ($dbStatus === 'success') {
    if (!$isLocal) {
        $svc = new EnterpryzeService();
        
        $nameParts = preg_split('/\s+/', $name, 2);
        $leadDataForApi = [
            'first_name' => $nameParts[0] ?? '',
            'last_name' => $nameParts[1] ?? (count($nameParts) === 1 ? '.' : ''),
            'email' => $email,
            'phone' => $phone,
            'street' => $street,
            'eircode' => $eircode,
            'property_type' => 'Chatbot Lead',
            'interest' => $interest ? $interest : 'General Enquiry',
            'bill_estimate' => '50-100', // Default fallback
            'message' => "Source: Chatbot ($pathTaken)\n" . 
                         ($powerUsage ? "Power Usage: $powerUsage\n" : "") .
                         ($timeline ? "Timeline: $timeline\n" : "") .
                         ($referralSource ? "Referral: $referralSource\n" : "") .
                         "Message: $message"
        ];
        
        if ($svc->isConfigured()) {
            $apiStatus = $svc->createLead($leadDataForApi) ? 'success' : 'failed';
            if ($apiStatus !== 'success') {
                $svcError = trim($svc->getLastError());
                $errors[] = $svcError !== '' ? ('API: ' . $svcError) : 'API: Enterpryze lead creation failed';
            }
        } else {
            $apiStatus = 'skipped';
            $errors[] = 'API: Enterpryze not configured';
        }
    } else {
        $apiStatus = 'skipped (local)';
    }
}

// Update the statuses and error reason in the DB record
if ($dbStatus === 'success' && $leadId > 0) {
    try {
        $failedReason = empty($errors) ? null : implode(' | ', $errors);
        $upd = $pdo->prepare("UPDATE chatbot_leads SET db_status = ?, email_status = ?, api_status = ?, failed_reason = ? WHERE id = ?");
        $upd->execute([$dbStatus, $emailStatus, $apiStatus, $failedReason, $leadId]);
    } catch (Throwable $e) {
        // ignore
    }
}

if ($dbStatus === 'success') {
    echo json_encode(['success' => true, 'message' => 'Lead captured successfully', 'lead_id' => $leadId, 'errors' => $errors, 'statuses' => ['db' => $dbStatus, 'email' => $emailStatus, 'crm' => $apiStatus]]);
} else {
    // === EMERGENCY FAILOVER LOGIC ===
    // 1. Write to secure log file
    $logDir = __DIR__ . '/admin/logs';
    if (!is_dir($logDir)) { mkdir($logDir, 0755, true); }
    $logFile = $logDir . '/failed_leads.log';
    $logEntry = "[" . date('Y-m-d H:i:s') . "] FAILED LEAD\n";
    $logEntry .= "Name: $name | Email: $email | Phone: $phone\n";
    $logEntry .= "Raw Data: " . json_encode($data) . "\n";
    $logEntry .= "DB Errors: " . json_encode($errors) . "\n-------------------------\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND);

    // 2. Send Emergency Admin Alert via EmailSender (if possible)
    if (!$isLocal) {
        try {
            $adminEmailSender = new EmailSender();
            $emergencyHtml = "<div style='font-family: Arial, sans-serif;'>";
            $emergencyHtml .= "<h2 style='color:#d9534f;'>URGENT: Chatbot Lead Capture Failed (Database Error)</h2>";
            $emergencyHtml .= "<p>A user submitted their details but the database failed to save them. The details have been recovered below:</p>";
            
            $emergencyHtml .= "<table style='width:100%; border-collapse: collapse; margin-bottom: 20px;'>";
            $emergencyHtml .= "<tr><td style='padding:10px; border:1px solid #ddd; background:#f9f9f9; width:120px;'><strong>Name:</strong></td><td style='padding:10px; border:1px solid #ddd;'>" . htmlspecialchars($name) . "</td></tr>";
            $emergencyHtml .= "<tr><td style='padding:10px; border:1px solid #ddd; background:#f9f9f9;'><strong>Email:</strong></td><td style='padding:10px; border:1px solid #ddd;'>" . htmlspecialchars($email) . "</td></tr>";
            $emergencyHtml .= "<tr><td style='padding:10px; border:1px solid #ddd; background:#f9f9f9;'><strong>Phone:</strong></td><td style='padding:10px; border:1px solid #ddd;'>" . htmlspecialchars($phone) . "</td></tr>";
            $emergencyHtml .= "</table>";

            if (!empty($data['conversation_log']) && is_array($data['conversation_log'])) {
                $emergencyHtml .= "<h3>Chat History</h3>";
                $emergencyHtml .= "<div style='background:#f4f4f4; padding: 15px; border-radius: 5px; font-family: sans-serif; font-size: 14px;'>";
                foreach ($data['conversation_log'] as $msg) {
                    $senderName = ($msg['sender'] === 'bot') ? '<strong style="color:#ec5e2a;">Bot:</strong>' : '<strong style="color:#007bff;">User:</strong>';
                    $emergencyHtml .= "<div style='margin-bottom: 8px;'>{$senderName} " . htmlspecialchars($msg['message']) . "</div>";
                }
                $emergencyHtml .= "</div>";
            }
            $emergencyHtml .= "</div>";
            
            // Sending to admin
            $adminEmailSender->sendSystemAlert('[URGENT] Database Failure - Lead Captured', $emergencyHtml);
        } catch (Throwable $e) {
            // Silently fail if email is also down
        }
    }
    // =================================

    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error', 'details' => $errors, 'statuses' => ['db' => $dbStatus, 'email' => $emailStatus, 'crm' => $apiStatus]]);
}
