<?php
// c:\xampp\htdocs\mb\api\google-sheets-webhook.php
require_once dirname(__DIR__) . '/admin/config.php';
require_once dirname(__DIR__) . '/admin/classes/EmailSender.php';
require_once dirname(__DIR__) . '/admin/classes/EnterpryzeService.php';

// Debug logger
function debug_log($message) {
    $logFile = __DIR__ . '/webhook_debug.log';
    $time = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$time] $message\n", FILE_APPEND);
}

debug_log("=== NEW REQUEST ===");

header('Content-Type: application/json');

$SECRET_KEY = 'YOUR_GOOGLE_SHEETS_WEBHOOK_SECRET_KEY';

// Read JSON payload
$rawInput = file_get_contents('php://input');
debug_log("Raw Payload: " . $rawInput);

$data = json_decode($rawInput, true);

if (!$data) {
    debug_log("JSON Decode Failed.");
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

// Check authorization key passed inside the JSON payload (Bypasses Apache header stripping issues)
$providedKey = $data['secret_key'] ?? '';

if ($providedKey !== $SECRET_KEY) {
    debug_log("Auth Failed. Provided key in JSON: " . $providedKey);
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

global $pdo;
$emailSender = new EmailSender();
$enterpryzeSvc = new EnterpryzeService();

// Extract data from payload
$fullName = trim($data['name'] ?? '');
$nameParts = preg_split('/\s+/', $fullName, 2);
$firstName = $nameParts[0] ?? '';
$lastName = $nameParts[1] ?? '';

$email = trim($data['email'] ?? '');
$phone = trim($data['phone'] ?? '');

// Format Phone Number
if (strpos($phone, 'p:') === 0) {
    $phone = substr($phone, 2);
}

$eircode = trim($data['eircode'] ?? '');
$street = ''; 
$propertyType = 'Residential'; 
$interest = trim($data['interest'] ?? 'Facebook Lead');
$billEstimate = trim($data['bill_amount'] ?? '');
$campaignName = trim($data['campaign_name'] ?? '');
$message = "Lead from Facebook Ads via Google Sheets";
if ($campaignName) {
    $message .= "\nCampaign: " . $campaignName;
}

// Basic validation
if (empty($firstName) || empty($email)) {
    debug_log("Missing fields. Name: $firstName, Email: $email");
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields (name, email)']);
    exit;
}

$dbStatus = 'failed';
$emailStatus = 'skipped';
$apiStatus = 'skipped';
$errors = [];
$sourceId = 0;

// 1. Insert into Database (quote_requests)
try {
    $stmt = $pdo->prepare("INSERT INTO quote_requests 
        (first_name, last_name, email, phone, eircode, street, property_type, interest, bill_estimate, message, lead_source, utm_campaign, last_status_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'facebook_ads', ?, NOW())");
    
    $stmt->execute([
        $firstName,
        $lastName,
        $email,
        $phone,
        $eircode,
        $street,
        $propertyType,
        $interest,
        $billEstimate,
        $message,
        $campaignName
    ]);
    
    $sourceId = (int) $pdo->lastInsertId();
    $dbStatus = 'success';
    debug_log("DB Insert Success. ID: " . $sourceId);
} catch (PDOException $e) {
    debug_log("DB Error: " . $e->getMessage());
    $errors[] = 'DB: ' . $e->getMessage();
}

// 2. Send Email Notification
if ($dbStatus === 'success') {
    $emailData = [
        'name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'address' => $street,
        'eircode' => $eircode,
        'property_type' => $propertyType,
        'interest' => $interest,
        'bills' => $billEstimate,
        'message' => $message
    ];
    
    $emailSuccess = $emailSender->sendQuoteNotification($emailData);
    $emailStatus = $emailSuccess ? 'success' : 'failed';
    if (!$emailSuccess) {
        debug_log("Email Error: Failed to send notification.");
        $errors[] = 'Email: failed to send notification';
    } else {
        debug_log("Email Sent Successfully.");
    }
}

// 3. Send to Enterpryze CRM
if ($dbStatus === 'success') {
    $leadDataForApi = [
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'phone' => $phone,
        'street' => $street,
        'eircode' => $eircode,
        'property_type' => $propertyType,
        'interest' => $interest,
        'bill_estimate' => $billEstimate,
        'message' => $message
    ];
    
    if ($enterpryzeSvc->isConfigured()) {
        $apiSuccess = $enterpryzeSvc->createLead($leadDataForApi);
        $apiStatus = $apiSuccess ? 'success' : 'failed';
        if (!$apiSuccess) {
            $err = $enterpryzeSvc->getLastError();
            debug_log("CRM API Error: " . $err);
            $errors[] = 'API: ' . $err;
        } else {
            debug_log("CRM API Success.");
        }
    } else {
        debug_log("CRM API: Not configured.");
        $errors[] = 'API: Enterpryze not configured';
    }
}

$response = [
    'success' => empty($errors),
    'db_status' => $dbStatus,
    'email_status' => $emailStatus,
    'api_status' => $apiStatus,
    'errors' => $errors,
    'lead_id' => $sourceId
];

if (!empty($errors)) {
    http_response_code(500);
}

debug_log("Response: " . json_encode($response));
echo json_encode($response);
?>
