<?php
require_once 'admin/config.php';
require_once 'admin/classes/EmailSender.php';
require_once 'admin/classes/EnterpryzeService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$emailSender = new EmailSender();

function normalizeAddressInput(array $source): array {
    $street = trim((string) ($source['street'] ?? $source['address'] ?? ''));
    $eircode = trim((string) ($source['eircode'] ?? $source['zip_code'] ?? $source['zip'] ?? ''));
    $eircodePattern = '/\b([A-Za-z]\d{2}\s?[A-Za-z0-9]{4})\b/u';

    if ($eircode !== '' && preg_match($eircodePattern, $eircode, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
    } else {
        $eircode = '';
    }

    // Fallback: if user typed full address in one field, extract Eircode from street text.
    if ($eircode === '' && $street !== '' && preg_match($eircodePattern, $street, $m)) {
        $eircode = strtoupper(str_replace(' ', '', $m[1]));
        $street = trim((string) preg_replace($eircodePattern, '', $street, 1));
        $street = trim($street, " ,.-\t\n\r\0\x0B");
    }

    return [
        'street' => $street,
        'eircode' => $eircode
    ];
}

function ensureLeadDeliveryLogsTable(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }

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
        error_log('lead_delivery_logs table error: ' . $e->getMessage());
    }

    $columnMigrations = [
        'notes' => "ALTER TABLE lead_delivery_logs ADD COLUMN notes TEXT DEFAULT NULL",
        'is_resolved' => "ALTER TABLE lead_delivery_logs ADD COLUMN is_resolved TINYINT(1) NOT NULL DEFAULT 0",
        'resolved_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN resolved_at DATETIME DEFAULT NULL",
        'assigned_admin_id' => "ALTER TABLE lead_delivery_logs ADD COLUMN assigned_admin_id INT DEFAULT NULL",
        'retry_count' => "ALTER TABLE lead_delivery_logs ADD COLUMN retry_count INT NOT NULL DEFAULT 0",
        'last_retry_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN last_retry_at DATETIME DEFAULT NULL",
        'last_alert_at' => "ALTER TABLE lead_delivery_logs ADD COLUMN last_alert_at DATETIME DEFAULT NULL"
    ];

    foreach ($columnMigrations as $column => $alterSql) {
        try {
            $checkStmt = $pdo->query("SHOW COLUMNS FROM lead_delivery_logs LIKE " . $pdo->quote($column));
            if (!$checkStmt || !$checkStmt->fetch()) {
                $pdo->exec($alterSql);
            }
        } catch (Throwable $e) {
            error_log('lead_delivery_logs migration error (' . $column . '): ' . $e->getMessage());
        }
    }

    $ready = true;
}

function ensureQuoteRequestsStreetColumn(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }

    try {
        $checkStmt = $pdo->query("SHOW COLUMNS FROM quote_requests LIKE " . $pdo->quote('street'));
        if (!$checkStmt || !$checkStmt->fetch()) {
            $pdo->exec("ALTER TABLE quote_requests ADD COLUMN street VARCHAR(500) DEFAULT NULL AFTER eircode");
        }
    } catch (Throwable $e) {
        error_log('quote_requests street migration error: ' . $e->getMessage());
    }

    $ready = true;
}

function computeLeadOverallStatus(string $eventType, string $dbStatus, string $emailStatus, string $apiStatus): string {
    if ($eventType === 'dedupe_blocked') {
        return 'yellow';
    }

    if ($dbStatus === 'success' && $emailStatus === 'success' && $apiStatus === 'success') {
        return 'green';
    }

    $allFailed = $dbStatus === 'failed'
        && $emailStatus === 'failed'
        && in_array($apiStatus, ['failed', 'skipped'], true);

    if ($allFailed) {
        return 'red';
    }

    return 'yellow';
}

function createLeadDeliveryLog(PDO $pdo, array $data): int {
    ensureLeadDeliveryLogsTable($pdo);

    $sql = "INSERT INTO lead_delivery_logs (
        event_type, form_type, name, email, phone,
        db_status, email_status, api_status, overall_status,
        source_table, source_id, dedupe_key, error_message, error_json,
        payload_json, ip_address, user_agent
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $data['event_type'] ?? 'attempt',
            $data['form_type'] ?? '',
            $data['name'] ?? '',
            $data['email'] ?? '',
            $data['phone'] ?? '',
            $data['db_status'] ?? 'not_applicable',
            $data['email_status'] ?? 'skipped',
            $data['api_status'] ?? 'skipped',
            $data['overall_status'] ?? 'yellow',
            $data['source_table'] ?? null,
            $data['source_id'] ?? null,
            $data['dedupe_key'] ?? null,
            $data['error_message'] ?? null,
            $data['error_json'] ?? null,
            $data['payload_json'] ?? null,
            $data['ip_address'] ?? null,
            $data['user_agent'] ?? null
        ]);
        return (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('createLeadDeliveryLog error: ' . $e->getMessage());
        return 0;
    }
}

function updateLeadDeliveryLog(PDO $pdo, int $id, array $data): void {
    if ($id <= 0) {
        return;
    }
    $sql = "UPDATE lead_delivery_logs
        SET db_status = ?, email_status = ?, api_status = ?, overall_status = ?,
            source_table = ?, source_id = ?, error_message = ?, error_json = ?
        WHERE id = ?";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $data['db_status'] ?? 'not_applicable',
            $data['email_status'] ?? 'skipped',
            $data['api_status'] ?? 'skipped',
            $data['overall_status'] ?? 'yellow',
            $data['source_table'] ?? null,
            $data['source_id'] ?? null,
            $data['error_message'] ?? null,
            $data['error_json'] ?? null,
            $id
        ]);
    } catch (Throwable $e) {
        error_log('updateLeadDeliveryLog error: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensureQuoteRequestsStreetColumn($pdo);

    // --- Global Traffic Source Tracking (UTM & Referrer/Landing Page) ---
    $utmSource = substr(trim((string) ($_POST['utm_source'] ?? $_GET['utm_source'] ?? $_SESSION['utm_source'] ?? '')), 0, 120);
    $utmCampaign = substr(trim((string) ($_POST['utm_campaign'] ?? $_GET['utm_campaign'] ?? $_SESSION['utm_campaign'] ?? '')), 0, 120);
    $utmMedium = substr(trim((string) ($_POST['utm_medium'] ?? $_GET['utm_medium'] ?? $_SESSION['utm_medium'] ?? '')), 0, 120);
    if ($utmSource === '' && $utmCampaign === '' && $utmMedium !== '') {
        $utmSource = $utmMedium;
    }
    $referrer = substr(trim((string) ($_POST['referrer'] ?? $_SESSION['initial_referrer'] ?? $_SERVER['HTTP_REFERER'] ?? 'Direct')), 0, 255);
    $landingPage = substr(trim((string) ($_POST['landing_page'] ?? $_SESSION['initial_landing_page'] ?? '')), 0, 255);


    // --- Cloudflare Turnstile Verification (skip on localhost) ---
    $is_local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1']) || 
                (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false);

    if (!$is_local) {
        $turnstile_response = $_POST['cf-turnstile-response'] ?? '';
        $secret_key = '0x4AAAAAACgK8y0pW_98wJll5hLWXgtcVp4';
        
        if(empty($turnstile_response)){
            echo "<script>alert('Please complete the Captcha verification.'); window.history.back();</script>";
            exit;
        }

        $verify_url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $data = ['secret' => $secret_key, 'response' => $turnstile_response];
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($data)
            ]
        ];
        $context = stream_context_create($options);
        $response = file_get_contents($verify_url, false, $context);
        $response_data = json_decode($response);

        if (!$response_data->success) {
            echo "<script>alert('Failed Captcha verification. Please try again.'); window.history.back();</script>";
            exit;
        }
    }
    // --- End Cloudflare Turnstile Verification ---

    $formType = $_POST['form_type'] ?? '';

    /**
     * Prevent duplicate form submissions in a short window.
     * This handles accidental double-clicks and browser retries.
     */
    $normalize = static function ($value): string {
        $value = trim((string) $value);
        $value = strtolower($value);
        return preg_replace('/\s+/', ' ', $value);
    };
    $dedupeWindowSeconds = 20;
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $dedupeParts = [$formType, $remoteIp, $userAgent];

    if ($formType === 'quote_request') {
        $dedupeParts[] = $normalize($_POST['first_name'] ?? '');
        $dedupeParts[] = $normalize($_POST['last_name'] ?? '');
        $dedupeParts[] = $normalize($_POST['email'] ?? '');
        $dedupeParts[] = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
        $dedupeParts[] = $normalize($_POST['address'] ?? '');
        $dedupeParts[] = $normalize($_POST['interest'] ?? '');
    } elseif ($formType === 'contact_inquiry') {
        $dedupeParts[] = $normalize($_POST['name'] ?? '');
        $dedupeParts[] = $normalize($_POST['email'] ?? '');
        $dedupeParts[] = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
        $dedupeParts[] = $normalize($_POST['subject'] ?? '');
        $dedupeParts[] = $normalize($_POST['message'] ?? '');
    } elseif ($formType === 'product_query') {
        $dedupeParts[] = $normalize($_POST['name'] ?? '');
        $dedupeParts[] = $normalize($_POST['email'] ?? '');
        $dedupeParts[] = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
        $dedupeParts[] = $normalize($_POST['address'] ?? '');
    }

    // Redirect: use hidden redirect_to (reliable on live) else HTTP_REFERER
    $redirectPath = trim($_POST['redirect_to'] ?? '');
    if (!empty($redirectPath)) {
        $base = rtrim(defined('SITE_URL') ? SITE_URL : '/', '/');
        $redirect = $base . '/' . ltrim($redirectPath, '/');
    } else {
        $redirect = $_SERVER['HTTP_REFERER'] ?? 'index.php';
    }

    $dedupeKey = hash('sha256', implode('|', $dedupeParts));
    if (!isset($_SESSION['submission_guard']) || !is_array($_SESSION['submission_guard'])) {
        $_SESSION['submission_guard'] = [];
    }
    $lastSubmittedAt = (int) ($_SESSION['submission_guard'][$dedupeKey] ?? 0);
    if ($lastSubmittedAt > 0 && (time() - $lastSubmittedAt) < $dedupeWindowSeconds) {
        createLeadDeliveryLog($pdo, [
            'event_type' => 'dedupe_blocked',
            'form_type' => $formType,
            'name' => trim((string) ($_POST['name'] ?? (($_POST['first_name'] ?? '') . ' ' . ($_POST['last_name'] ?? '')))),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'db_status' => 'not_applicable',
            'email_status' => 'skipped',
            'api_status' => 'skipped',
            'overall_status' => 'yellow',
            'dedupe_key' => $dedupeKey,
            'error_message' => "Blocked duplicate submission within {$dedupeWindowSeconds}s window",
            'payload_json' => json_encode($_POST, JSON_UNESCAPED_UNICODE),
            'ip_address' => $remoteIp,
            'user_agent' => substr((string) $userAgent, 0, 255),
        ]);

        $sep = (strpos($redirect, '?') !== false) ? '&' : '?';
        $redirect .= $sep . 'submitted=1';
        echo "<script>window.location.href='" . htmlspecialchars($redirect) . "';</script>";
        exit;
    }

    $dbStatus = 'failed';
    $emailStatus = 'skipped';
    $apiStatus = 'skipped';
    $sourceTable = null;
    $sourceId = null;
    $errors = [];
    $leadDataForApi = null;
    $logName = '';
    $logEmail = trim((string) ($_POST['email'] ?? ''));
    $logPhone = trim((string) ($_POST['phone'] ?? ''));
    $payloadJson = json_encode($_POST, JSON_UNESCAPED_UNICODE);
    $attemptLogId = 0;
    $success = false;

    if ($formType === 'quote_request') {
        $addressParts = normalizeAddressInput($_POST);
        $data = [
            'name' => trim((isset($_POST['first_name']) ? $_POST['first_name'] : '') . ' ' . (isset($_POST['last_name']) ? $_POST['last_name'] : '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'address' => $addressParts['street'],
            'eircode' => $addressParts['eircode'],
            'property_type' => trim((string) ($_POST['property_type'] ?? '')),
            'interest' => trim((string) ($_POST['interest'] ?? '')),
            'bills' => trim((string) ($_POST['bill_amount'] ?? '')),
            'message' => trim((string) ($_POST['message'] ?? ''))
        ];
        $logName = trim((string) (($_POST['first_name'] ?? '') . ' ' . ($_POST['last_name'] ?? '')));
        $attemptLogId = createLeadDeliveryLog($pdo, [
            'event_type' => 'attempt',
            'form_type' => $formType,
            'name' => $logName,
            'email' => $logEmail,
            'phone' => $logPhone,
            'db_status' => 'failed',
            'email_status' => 'skipped',
            'api_status' => 'skipped',
            'overall_status' => 'yellow',
            'dedupe_key' => $dedupeKey,
            'payload_json' => $payloadJson,
            'ip_address' => $remoteIp,
            'user_agent' => substr((string) $userAgent, 0, 255),
        ]);

        if ($logEmail !== '' && is_disposable_email($logEmail)) {
            $errors[] = 'Disposable email addresses are not accepted. Please use your real email.';
        }
        if (trim((string) ($_POST['first_name'] ?? '')) === '') {
            $errors[] = 'First Name is required.';
        }
        if (trim((string) ($_POST['last_name'] ?? '')) === '') {
            $errors[] = 'Last Name is required.';
        }
        if ($logEmail === '') {
            $errors[] = 'Email Address is required.';
        } elseif (!filter_var($logEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!lvp_phone_has_min_digits($logPhone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        // Relaxed address validation: don't enforce strict backend checks since frontend has a single address field
        // if (trim((string) ($addressParts['street'] ?? '')) === '') {
        //     $errors[] = 'Street Address is required.';
        // }
        // if (trim((string) ($addressParts['eircode'] ?? '')) === '') {
        //     $errors[] = 'Eircode is required.';
        // }
        if (trim((string) ($_POST['property_type'] ?? '')) === '') {
            $errors[] = 'Property Type is required.';
        }
        if (trim((string) ($_POST['interest'] ?? '')) === '') {
            $errors[] = 'Interest is required.';
        }

        $success = false;
        if (!$errors) {
            try {
                $stmt = $pdo->prepare("INSERT INTO quote_requests (first_name, last_name, email, phone, eircode, street, property_type, interest, bill_estimate, message, lead_source, utm_source, utm_campaign, utm_medium, referrer, landing_page, last_status_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'website_form', ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([
                    trim($_POST['first_name'] ?? ''),
                    trim($_POST['last_name'] ?? ''),
                    $_POST['email'] ?? '',
                    $_POST['phone'] ?? '',
                    $addressParts['eircode'],
                    $addressParts['street'],
                    $_POST['property_type'] ?? '',
                    $_POST['interest'] ?? '',
                    $_POST['bill_amount'] ?? '',
                    $_POST['message'] ?? '',
                    $utmSource !== '' ? $utmSource : null,
                    $utmCampaign !== '' ? $utmCampaign : null,
                    $utmMedium !== '' ? $utmMedium : null,
                    $referrer !== '' ? $referrer : null,
                    $landingPage !== '' ? $landingPage : null,
                ]);
                $success = true;
                $dbStatus = 'success';
                $sourceTable = 'quote_requests';
                $sourceId = (int) $pdo->lastInsertId();
                if ($sourceId > 0) {
                    lvp_apply_lead_enrichment_for_id($pdo, $sourceId);
                }
            } catch (PDOException $e) {
                error_log("Quote INSERT error: " . $e->getMessage());
                $errors[] = 'DB: ' . $e->getMessage();
            }
        }
        $emailStatus = 'skipped';
        if ($success) {
            $emailStatus = $emailSender->sendQuoteNotification($data) ? 'success' : 'failed';
            if ($emailStatus !== 'success') {
                $errors[] = 'Email: failed to send quote notification';
            }
        }
        // Enterpryze CRM - send lead when quote saved
        if ($success) {
            $svc = new EnterpryzeService();
            $leadDataForApi = [
                'first_name' => trim($_POST['first_name'] ?? ''),
                'last_name' => trim($_POST['last_name'] ?? ''),
                'email' => $_POST['email'] ?? '',
                'phone' => $_POST['phone'] ?? '',
                'street' => $addressParts['street'],
                'eircode' => $addressParts['eircode'],
                'property_type' => $_POST['property_type'] ?? '',
                'interest' => $_POST['interest'] ?? '',
                'bill_estimate' => $_POST['bill_amount'] ?? '',
                'message' => $_POST['message'] ?? ''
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
            $apiStatus = 'skipped';
        }

    } elseif ($formType === 'contact_inquiry') {
        $data = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'subject' => trim((string) ($_POST['subject'] ?? '')),
            'message' => trim((string) ($_POST['message'] ?? ''))
        ];
        $logName = trim((string) ($_POST['name'] ?? ''));
        $attemptLogId = createLeadDeliveryLog($pdo, [
            'event_type' => 'attempt',
            'form_type' => $formType,
            'name' => $logName,
            'email' => $logEmail,
            'phone' => $logPhone,
            'db_status' => 'failed',
            'email_status' => 'skipped',
            'api_status' => 'skipped',
            'overall_status' => 'yellow',
            'dedupe_key' => $dedupeKey,
            'payload_json' => $payloadJson,
            'ip_address' => $remoteIp,
            'user_agent' => substr((string) $userAgent, 0, 255),
        ]);

        if ($logEmail !== '' && is_disposable_email($logEmail)) {
            $errors[] = 'Disposable email addresses are not accepted.';
        }
        if (trim((string) ($_POST['name'] ?? '')) === '') {
            $errors[] = 'Full Name is required.';
        }
        if ($logEmail === '') {
            $errors[] = 'Email Address is required.';
        }
        if ($logEmail !== '' && !filter_var($logEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!lvp_phone_has_min_digits($logPhone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        if (trim((string) ($_POST['subject'] ?? '')) === '') {
            $errors[] = 'Subject is required.';
        }
        if (trim((string) ($_POST['message'] ?? '')) === '') {
            $errors[] = 'Message is required.';
        }

        $success = false;
        if (!$errors) {
            try {
                $stmt = $pdo->prepare("INSERT INTO contact_inquiries (name, email, phone, subject, message, utm_source, utm_campaign, utm_medium, referrer, landing_page) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $_POST['name'] ?? '',
                    $_POST['email'] ?? '',
                    $_POST['phone'] ?? '',
                    $_POST['subject'] ?? '',
                    $_POST['message'] ?? '',
                    $utmSource !== '' ? $utmSource : null,
                    $utmCampaign !== '' ? $utmCampaign : null,
                    $utmMedium !== '' ? $utmMedium : null,
                    $referrer !== '' ? $referrer : null,
                    $landingPage !== '' ? $landingPage : null,
                ]);
                $success = true;
                $dbStatus = 'success';
                $sourceTable = 'contact_inquiries';
                $sourceId = (int) $pdo->lastInsertId();
                // mirror_contact_to_quotes: DISABLED — contact form saves to contact_inquiries only.
            } catch (PDOException $e) {
                error_log("Contact INSERT error: " . $e->getMessage());
                $errors[] = 'DB: ' . $e->getMessage();
            }
        }
        $emailStatus = 'skipped';
        if ($success) {
            $emailStatus = $emailSender->sendContactNotification($data) ? 'success' : 'failed';
            if ($emailStatus !== 'success') {
                $errors[] = 'Email: failed to send contact notification';
            }
        }
        // Enterpryze CRM - contact form as lead (payload aligned with Quote form for Lead creation)
        if ($success) {
            $nameParts = preg_split('/\s+/', trim($_POST['name'] ?? ''), 2);
            $subject = $_POST['subject'] ?? 'Contact Enquiry';
            $svc = new EnterpryzeService();
            $leadDataForApi = [
                'first_name' => $nameParts[0] ?? '',
                'last_name' => $nameParts[1] ?? '',
                'email' => $_POST['email'] ?? '',
                'phone' => $_POST['phone'] ?? '',
                'eircode' => '',
                'property_type' => 'Contact Form',
                'interest' => 'Contact Form - ' . $subject,
                'bill_estimate' => '50-100',
                'message' => "Subject: $subject\n\n" . ($_POST['message'] ?? '')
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
            $apiStatus = 'skipped';
        }
    
    } elseif ($formType === 'product_query') {
        $referral = isset($_POST['referral']) ? 'Yes' : 'No';
        $addressParts = normalizeAddressInput($_POST);
        $data = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'address' => $addressParts['street'],
            'referral' => $referral
        ];
        $logName = trim((string) ($_POST['name'] ?? ''));
        $attemptLogId = createLeadDeliveryLog($pdo, [
            'event_type' => 'attempt',
            'form_type' => $formType,
            'name' => $logName,
            'email' => $logEmail,
            'phone' => $logPhone,
            'db_status' => 'failed',
            'email_status' => 'skipped',
            'api_status' => 'skipped',
            'overall_status' => 'yellow',
            'dedupe_key' => $dedupeKey,
            'payload_json' => $payloadJson,
            'ip_address' => $remoteIp,
            'user_agent' => substr((string) $userAgent, 0, 255),
        ]);

        if ($logEmail !== '' && is_disposable_email($logEmail)) {
            $errors[] = 'Disposable email addresses are not accepted.';
        }
        if (trim((string) ($_POST['name'] ?? '')) === '') {
            $errors[] = 'Full Name is required.';
        }
        if ($logEmail === '') {
            $errors[] = 'Email Address is required.';
        }
        if ($logEmail !== '' && !filter_var($logEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!lvp_phone_has_min_digits($logPhone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        // Relaxed address validation
        // if (trim((string) ($addressParts['street'] ?? '')) === '') {
        //     $errors[] = 'Street Address is required.';
        // }

        $success = false;
        if (!$errors) {
            try {
                $stmt = $pdo->prepare("INSERT INTO product_queries (name, email, phone, address, referral, utm_source, utm_campaign, utm_medium, referrer, landing_page) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $_POST['name'] ?? '',
                    $_POST['email'] ?? '',
                    $_POST['phone'] ?? '',
                    $_POST['address'] ?? '',
                    $referral,
                    $utmSource !== '' ? $utmSource : null,
                    $utmCampaign !== '' ? $utmCampaign : null,
                    $utmMedium !== '' ? $utmMedium : null,
                    $referrer !== '' ? $referrer : null,
                    $landingPage !== '' ? $landingPage : null,
                ]);
                $success = true;
                $dbStatus = 'success';
                $sourceTable = 'product_queries';
                $sourceId = (int) $pdo->lastInsertId();
            } catch (PDOException $e) {
                error_log("Product query INSERT error: " . $e->getMessage());
                $errors[] = 'DB: ' . $e->getMessage();
            }
        }
        $emailStatus = 'skipped';
        if ($success) {
            $emailStatus = $emailSender->sendProductQueryNotification($data) ? 'success' : 'failed';
            if ($emailStatus !== 'success') {
                $errors[] = 'Email: failed to send product notification';
            }
        }
        // Enterpryze CRM - product popup as lead
        if ($success) {
            $nameParts = preg_split('/\s+/', trim($_POST['name'] ?? ''), 2);
            $svc = new EnterpryzeService();
            $leadDataForApi = [
                'first_name' => $nameParts[0] ?? '',
                'last_name' => $nameParts[1] ?? '',
                'email' => $_POST['email'] ?? '',
                'phone' => $_POST['phone'] ?? '',
                'street' => $addressParts['street'],
                'eircode' => $addressParts['eircode'],
                'property_type' => 'Product Form',
                'interest' => 'Product Enquiry',
                'bill_estimate' => '50-100',
                'message' => 'From product/popup form'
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
            $apiStatus = 'skipped';
        }
    } else {
        $errors[] = 'Unsupported form type';
        $success = false;
        $dbStatus = 'failed';
        $emailStatus = 'skipped';
        $apiStatus = 'skipped';
    }

    if ($emailStatus === 'skipped') {
        $errors[] = 'Email: skipped';
    }
    if ($apiStatus === 'skipped') {
        $errors[] = 'API: skipped';
    }

    $overallStatus = computeLeadOverallStatus('attempt', $dbStatus, $emailStatus, $apiStatus);
    updateLeadDeliveryLog($pdo, $attemptLogId, [
        'db_status' => $dbStatus,
        'email_status' => $emailStatus,
        'api_status' => $apiStatus,
        'overall_status' => $overallStatus,
        'source_table' => $sourceTable,
        'source_id' => $sourceId,
        'error_message' => empty($errors) ? null : implode(' | ', $errors),
        'error_json' => json_encode([
            'errors' => $errors,
            'lead_data_for_api' => $leadDataForApi
        ], JSON_UNESCAPED_UNICODE),
    ]);

    if ($overallStatus === 'red' && $attemptLogId > 0) {
        try {
            $alertMsg = "Red lead detected.\n"
                . "Form: {$formType}\n"
                . "Name: " . ($logName !== '' ? $logName : 'Unknown') . "\n"
                . "Email: " . ($logEmail !== '' ? $logEmail : '-') . "\n"
                . "Phone: " . ($logPhone !== '' ? $logPhone : '-') . "\n"
                . "Reason: " . (empty($errors) ? 'Unknown failure' : implode(' | ', $errors));
            $emailSender->sendSystemAlert('Red Lead Alert - Immediate Attention Needed', $alertMsg);
            $markAlert = $pdo->prepare("UPDATE lead_delivery_logs SET last_alert_at = NOW() WHERE id = ?");
            $markAlert->execute([$attemptLogId]);
        } catch (Throwable $e) {
            error_log('Red alert notification failed: ' . $e->getMessage());
        }
    }

    if ($success) {
        $_SESSION['submission_guard'][$dedupeKey] = time();
        $sep = (strpos($redirect, '?') !== false) ? '&' : '?';
        $redirect .= $sep . 'submitted=1';
        echo "<script>window.location.href='" . htmlspecialchars($redirect) . "';</script>";
    } else {
        $userFacingError = 'Unable to send message. Please try again or call us directly.';
        foreach ($errors as $err) {
            $errText = trim((string) $err);
            if ($errText === '') {
                continue;
            }
            if (stripos($errText, 'Please enter a valid phone number') !== false
                || stripos($errText, 'Please enter a valid email address') !== false
                || stripos($errText, 'Disposable email addresses are not accepted') !== false
                || stripos($errText, 'is required.') !== false
            ) {
                $userFacingError = $errText;
                break;
            }
        }
        echo "<script>alert(" . json_encode($userFacingError, JSON_UNESCAPED_UNICODE) . "); window.history.back();</script>";
    }

} else {
    // If accessed directly
    header("Location: index.php");
    exit;
}
?>

