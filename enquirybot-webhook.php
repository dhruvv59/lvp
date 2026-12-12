<?php
require_once __DIR__ . '/admin/config.php';
require_once __DIR__ . '/admin/classes/EnterpryzeService.php';
require_once __DIR__ . '/admin/classes/EmailSender.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

function webhookRespond(int $code, array $payload): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readWebhookBody(): array {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return $_POST;
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    parse_str($raw, $parsed);
    return is_array($parsed) ? $parsed : [];
}

function pickField(array $source, array $keys, string $default = ''): string {
    foreach ($keys as $key) {
        if (!array_key_exists($key, $source)) {
            continue;
        }
        $value = trim((string) $source[$key]);
        if ($value !== '') {
            return $value;
        }
    }
    return $default;
}

function normalizeAddress(array $source): array {
    $street = pickField($source, ['street', 'address', 'street_address', 'full_address']);
    $eircode = pickField($source, ['eircode', 'zip', 'zip_code', 'postcode', 'postal_code']);
    $eircodePattern = '/\b([A-Za-z]\d{2}\s?[A-Za-z0-9]{4})\b/u';

    if ($eircode !== '' && preg_match($eircodePattern, $eircode, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
    } else {
        $eircode = '';
    }

    if ($eircode === '' && $street !== '' && preg_match($eircodePattern, $street, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
        $street = trim((string) preg_replace($eircodePattern, '', $street, 1));
        $street = trim($street, " ,.-\t\n\r\0\x0B");
    }

    return ['street' => $street, 'eircode' => $eircode];
}

function ensureQuoteRequestsStreetColumnWebhook(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;

    try {
        $checkStmt = $pdo->query("SHOW COLUMNS FROM quote_requests LIKE " . $pdo->quote('street'));
        if (!$checkStmt || !$checkStmt->fetch()) {
            $pdo->exec("ALTER TABLE quote_requests ADD COLUMN street VARCHAR(500) DEFAULT NULL AFTER eircode");
        }
    } catch (Throwable $e) {
        error_log('webhook quote_requests street migration error: ' . $e->getMessage());
    }

    $ready = true;
}

function ensureLeadDeliveryLogsTableWebhook(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;

    $sql = "CREATE TABLE IF NOT EXISTS lead_delivery_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        event_type VARCHAR(40) NOT NULL DEFAULT 'attempt',
        form_type VARCHAR(50) NOT NULL DEFAULT '',
        name VARCHAR(255) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        phone VARCHAR(100) NOT NULL DEFAULT '',
        db_status VARCHAR(20) NOT NULL DEFAULT 'not_applicable',
        email_status VARCHAR(20) NOT NULL DEFAULT 'skipped',
        api_status VARCHAR(20) NOT NULL DEFAULT 'skipped',
        overall_status VARCHAR(20) NOT NULL DEFAULT 'yellow',
        source_table VARCHAR(64) DEFAULT NULL,
        source_id BIGINT DEFAULT NULL,
        dedupe_key CHAR(64) DEFAULT NULL,
        error_message TEXT DEFAULT NULL,
        error_json LONGTEXT DEFAULT NULL,
        payload_json LONGTEXT DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        is_resolved TINYINT(1) NOT NULL DEFAULT 0,
        resolved_at DATETIME DEFAULT NULL,
        assigned_admin_id INT DEFAULT NULL,
        retry_count INT NOT NULL DEFAULT 0,
        last_retry_at DATETIME DEFAULT NULL,
        last_alert_at DATETIME DEFAULT NULL,
        ip_address VARCHAR(64) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_overall_status (overall_status),
        INDEX idx_form_type (form_type),
        INDEX idx_event_type (event_type),
        INDEX idx_dedupe_key (dedupe_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        error_log('webhook lead_delivery_logs table error: ' . $e->getMessage());
    }

    $ready = true;
}

$expectedToken = trim((string) (defined('ENQUIRYBOT_WEBHOOK_TOKEN') ? ENQUIRYBOT_WEBHOOK_TOKEN : ''));
$providedToken = trim((string) ($_SERVER['HTTP_X_WEBHOOK_TOKEN'] ?? ($_GET['token'] ?? '')));
if ($expectedToken !== '' && !hash_equals($expectedToken, $providedToken)) {
    webhookRespond(401, ['ok' => false, 'error' => 'Invalid webhook token']);
}

$payload = readWebhookBody();
if (empty($payload)) {
    webhookRespond(400, ['ok' => false, 'error' => 'Empty payload']);
}

$address = normalizeAddress($payload);
$firstName = pickField($payload, ['first_name', 'firstname', 'firstName']);
$lastName = pickField($payload, ['last_name', 'lastname', 'lastName']);
$fullName = trim($firstName . ' ' . $lastName);
if ($fullName === '') {
    $fullName = pickField($payload, ['name', 'full_name', 'fullName'], 'Unknown');
    $parts = preg_split('/\s+/', $fullName, 2);
    $firstName = $firstName !== '' ? $firstName : ($parts[0] ?? '');
    $lastName = $lastName !== '' ? $lastName : ($parts[1] ?? '');
}

$phone = pickField($payload, ['phone', 'mobile', 'telephone']);
$email = pickField($payload, ['email', 'email_address']);
$propertyType = pickField($payload, ['property_type', 'propertyType'], 'Website Lead');
$interest = pickField($payload, ['interest', 'service', 'product_interest'], 'Website Enquiry');
$billEstimate = pickField($payload, ['bill_estimate', 'bill_amount', 'estimated_bill'], '50-100');
$message = pickField($payload, ['message', 'notes', 'enquiry', 'comment']);

ensureQuoteRequestsStreetColumnWebhook($pdo);
ensureLeadDeliveryLogsTableWebhook($pdo);

$dbStatus = 'failed';
$apiStatus = 'skipped';
$errors = [];
$sourceId = null;

try {
    $utmSource = pickField($payload, ['utm_source', 'utmSource']);
    $utmCampaign = pickField($payload, ['utm_campaign', 'utmCampaign']);
    $utmMedium = pickField($payload, ['utm_medium', 'utmMedium']);
    $referrer = pickField($payload, ['referrer', 'initial_referrer', 'initialReferrer']);
    $landingPage = pickField($payload, ['landing_page', 'landingPage', 'initial_landing_page', 'initialLandingPage']);

    $stmt = $pdo->prepare("INSERT INTO quote_requests
        (first_name, last_name, email, phone, eircode, street, property_type, interest, bill_estimate, message, lead_source, utm_source, utm_campaign, utm_medium, referrer, landing_page, last_status_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'enquirybot', ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([
        $firstName,
        $lastName,
        $email,
        $phone,
        $address['eircode'],
        $address['street'],
        $propertyType,
        $interest,
        $billEstimate,
        $message,
        $utmSource !== '' ? $utmSource : null,
        $utmCampaign !== '' ? $utmCampaign : null,
        $utmMedium !== '' ? $utmMedium : null,
        $referrer !== '' ? $referrer : null,
        $landingPage !== '' ? $landingPage : null
    ]);
    $dbStatus = 'success';
    $sourceId = (int) $pdo->lastInsertId();

    // Send Email Notification (similar to submit-form.php)
    try {
        $emailSender = new EmailSender();
        $emailData = [
            'name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'address' => trim((string) ($address['street'] ?? '')),
            'eircode' => trim((string) ($address['eircode'] ?? '')),
            'property_type' => $propertyType,
            'interest' => $interest,
            'bills' => $billEstimate,
            'message' => $message . "\n\n(Source: EnquiryBot)"
        ];
        $emailSender->sendQuoteNotification($emailData);
    } catch (Throwable $e) {
        error_log('webhook email notification error: ' . $e->getMessage());
    }
} catch (Throwable $e) {
    $errors[] = 'DB: ' . $e->getMessage();
}

if ($dbStatus === 'success') {
    $svc = new EnterpryzeService();
    if ($svc->isConfigured()) {
        $apiData = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'street' => $address['street'],
            'eircode' => $address['eircode'],
            'property_type' => $propertyType,
            'interest' => $interest,
            'bill_estimate' => $billEstimate,
            'message' => $message
        ];
        $apiStatus = $svc->createLead($apiData) ? 'success' : 'failed';
        if ($apiStatus !== 'success') {
            $errors[] = 'API: ' . trim((string) $svc->getLastError());
        }
    } else {
        $apiStatus = 'skipped';
        $errors[] = 'API: Enterpryze not configured';
    }
}

$overall = ($dbStatus === 'success' && $apiStatus === 'success') ? 'green' : (($dbStatus === 'failed') ? 'red' : 'yellow');
try {
    $logStmt = $pdo->prepare("INSERT INTO lead_delivery_logs
        (event_type, form_type, name, email, phone, db_status, email_status, api_status, overall_status, source_table, source_id, error_message, error_json, payload_json, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $logStmt->execute([
        'attempt',
        'enquirybot_webhook',
        $fullName,
        $email,
        $phone,
        $dbStatus,
        'skipped',
        $apiStatus,
        $overall,
        'quote_requests',
        $sourceId,
        empty($errors) ? null : implode(' | ', $errors),
        json_encode(['errors' => $errors], JSON_UNESCAPED_UNICODE),
        json_encode($payload, JSON_UNESCAPED_UNICODE),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);
} catch (Throwable $e) {
    error_log('webhook lead log insert error: ' . $e->getMessage());
}

if ($dbStatus !== 'success') {
    webhookRespond(500, ['ok' => false, 'error' => 'Database insert failed', 'details' => $errors]);
}
if ($apiStatus !== 'success') {
    webhookRespond(202, ['ok' => true, 'warning' => 'Saved locally; CRM sync failed', 'details' => $errors]);
}

webhookRespond(200, ['ok' => true, 'message' => 'Lead saved and synced to CRM']);

