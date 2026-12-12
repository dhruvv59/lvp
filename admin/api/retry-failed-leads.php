<?php
/**
 * AJAX Endpoint: Retry Failed Leads
 * Called by the Failed Leads Dashboard.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../classes/EmailSender.php';
require_once __DIR__ . '/../classes/EnterpryzeService.php';

header('Content-Type: application/json');

// Security Check
checkLogin();
require_permission('leads.view');

$isLocal = defined('IS_LOCAL') ? IS_LOCAL : false;
$logs = [];

try {
    // Find leads where email or api failed, but they exist in the DB
    $query = "SELECT * FROM chatbot_leads WHERE db_status = 'success' AND (email_status = 'failed' OR api_status = 'failed')";
    $params = [];
    if (!empty($_GET['id']) && is_numeric($_GET['id'])) {
        $query .= " AND id = ?";
        $params[] = (int)$_GET['id'];
    }
    $query .= " LIMIT 50";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $failedLeads = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($failedLeads)) {
        echo json_encode(['success' => true, 'message' => 'No failed leads found.', 'logs' => $logs]);
        exit;
    }

    $emailSender = new EmailSender();
    $crmService = new EnterpryzeService();

    $processedCount = 0;

    foreach ($failedLeads as $lead) {
        $logs[] = "Processing Lead ID: {$lead['id']}...";
        
        $newEmailStatus = $lead['email_status'];
        $newApiStatus = $lead['api_status'];

        // 1. Retry Email if it failed
        if ($lead['email_status'] === 'failed') {
            if (!$isLocal) {
                $emailData = [
                    'name' => $lead['name'],
                    'email' => $lead['email'],
                    'phone' => $lead['phone'],
                    'address' => $lead['street'],
                    'eircode' => $lead['eircode']
                ];
                
                $success = $emailSender->sendQuoteNotification($emailData);
                if ($success) {
                    $newEmailStatus = 'success';
                    $logs[] = " - Email Retry: SUCCESS";
                } else {
                    $logs[] = " - Email Retry: FAILED";
                }
            } else {
                $newEmailStatus = 'skipped (local)';
                $logs[] = " - Email Retry: SKIPPED (LOCAL MODE)";
            }
        }

        // 2. Retry CRM API if it failed
        if ($lead['api_status'] === 'failed') {
            if (!$isLocal) {
                $nameParts = preg_split('/\s+/', trim($lead['name']), 2);
                $leadDataForApi = [
                    'first_name' => $nameParts[0] ?? '',
                    'last_name' => $nameParts[1] ?? (count($nameParts) === 1 ? '.' : ''),
                    'email' => $lead['email'] ?? '',
                    'phone' => $lead['phone'] ?? '',
                    'street' => $lead['street'] ?? '',
                    'eircode' => $lead['eircode'] ?? '',
                    'property_type' => 'Chatbot Lead',
                    'interest' => !empty($lead['interest']) ? $lead['interest'] : 'General Enquiry',
                    'bill_estimate' => '50-100',
                    'message' => "Source: Chatbot (" . ($lead['path_taken'] ?? 'Enquiry') . ")\n" .
                                 (!empty($lead['power_usage']) ? "Power Usage: {$lead['power_usage']}\n" : "") .
                                 (!empty($lead['timeline']) ? "Timeline: {$lead['timeline']}\n" : "") .
                                 (!empty($lead['referral_source']) ? "Referral: {$lead['referral_source']}\n" : "") .
                                 "Message: " . ($lead['message'] ?? '')
                ];

                $crmSuccess = $crmService->createLead($leadDataForApi);
                if ($crmSuccess) {
                    $newApiStatus = 'success';
                    $logs[] = " - CRM Retry: SUCCESS";
                } else {
                    $newApiStatus = 'failed';
                    $errMsg = $crmService->getLastError() ?: 'Unknown error';
                    $logs[] = " - CRM Retry: FAILED ({$errMsg})";
                }
            } else {
                $newApiStatus = 'skipped (local)';
                $logs[] = " - CRM Retry: SKIPPED (LOCAL MODE)";
            }
        }

        // 3. Update DB if statuses or error reasons changed
        $newFailedReason = $lead['failed_reason'];
        if ($newApiStatus === 'success' && $newEmailStatus === 'success') {
            $newFailedReason = null;
        } elseif ($newApiStatus === 'failed') {
            $newFailedReason = 'API: ' . ($crmService->getLastError() ?: 'Enterpryze lead creation failed');
        }

        if ($newEmailStatus !== $lead['email_status'] || $newApiStatus !== $lead['api_status'] || $newFailedReason !== $lead['failed_reason']) {
            $upd = $pdo->prepare("UPDATE chatbot_leads SET email_status = ?, api_status = ?, failed_reason = ? WHERE id = ?");
            $upd->execute([$newEmailStatus, $newApiStatus, $newFailedReason, $lead['id']]);
            $logs[] = " - DB Statuses Updated for Lead #{$lead['id']}.";
        }
        
        $processedCount++;
    }

    echo json_encode([
        'success' => true, 
        'message' => "Successfully processed $processedCount leads.", 
        'logs' => $logs
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
