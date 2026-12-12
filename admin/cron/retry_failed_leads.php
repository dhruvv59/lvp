<?php
/**
 * Cron Job Script: Retry Failed Leads
 * 
 * This script should be run periodically (e.g., every hour via a cron job).
 * It fetches leads where the database insertion was successful, but the
 * Email or CRM API step failed, and attempts to retry them.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../classes/EmailSender.php';
require_once __DIR__ . '/../classes/EnterpryzeService.php';

$isLocal = defined('IS_LOCAL') ? IS_LOCAL : false;
if ($isLocal) {
    echo "Running in local mode. Skipping real email/CRM sync.\n";
}

try {
    // Find leads where email or api failed, but they exist in the DB
    $stmt = $pdo->prepare("SELECT * FROM chatbot_leads WHERE db_status = 'success' AND (email_status = 'failed' OR api_status = 'failed') LIMIT 50");
    $stmt->execute();
    $failedLeads = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($failedLeads)) {
        echo "No failed leads found. Everything is synced!\n";
        exit;
    }

    $emailSender = new EmailSender();
    $crmService = new EnterpryzeService();

    foreach ($failedLeads as $lead) {
        echo "Processing Lead ID: {$lead['id']}...\n";
        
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
                    echo " - Email Retry: SUCCESS\n";
                } else {
                    echo " - Email Retry: FAILED\n";
                }
            } else {
                $newEmailStatus = 'skipped (local)';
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
                    echo " - CRM Retry: SUCCESS\n";
                } else {
                    $newApiStatus = 'failed';
                    $errMsg = $crmService->getLastError() ?: 'Unknown error';
                    echo " - CRM Retry: FAILED ({$errMsg})\n";
                }
            } else {
                $newApiStatus = 'skipped (local)';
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
            echo " - DB Statuses Updated.\n";
        }
    }

} catch (Throwable $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}