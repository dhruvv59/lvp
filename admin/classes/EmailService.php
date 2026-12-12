<?php
class EmailService {
    private $tenantId = TENANT_ID;
    private $clientId = CLIENT_ID;
    private $clientSecret = CLIENT_SECRET;
    private $fromEmail = FROM_EMAIL;

    // Helper to get Access Token with local file cache
    private function getAccessToken() {
        $logDir = __DIR__ . '/../logs';
        $cacheFile = $logDir . '/.graph_token_cache.json';

        // 1. Check if cached token is still valid (with 300s safety buffer)
        if (file_exists($cacheFile)) {
            $cached = @json_decode(@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['access_token']) && !empty($cached['expires_at'])) {
                if ($cached['expires_at'] > time()) {
                    return $cached['access_token'];
                }
            }
        }

        // 2. Fetch new token from Microsoft OAuth
        $url = "https://login.microsoftonline.com/" . $this->tenantId . "/oauth2/v2.0/token";
        $data = [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200) {
            $json = json_decode($response, true);
            $token = $json['access_token'] ?? null;
            if ($token) {
                $expiresIn = (int)($json['expires_in'] ?? 3600);
                if (!is_dir($logDir)) {
                    @mkdir($logDir, 0777, true);
                }
                @file_put_contents($cacheFile, json_encode([
                    'access_token' => $token,
                    'expires_at' => time() + max(300, $expiresIn - 300)
                ]), LOCK_EX);
                return $token;
            }
        }
        
        // Log Error with cURL error details
        $errMsg = $err ? "cURL error: $err | " : "";
        $this->logError("Token Error ($httpCode): {$errMsg}{$response}");
        return null;
    }

    // Main Send Mail Function using Microsoft Graph
    private function sendMail($to, $subject, $content, bool $allowOtpOnLocal = false) {
        // Local testing: do NOT send to live inbox - log instead
        // Exception: FORCE_SEND_TEST or SEND_EMAIL_ON_LOCAL allows actual send
        $allowLocalOtp = $allowOtpOnLocal
            && (defined('SEND_OTP_ON_LOCAL') && (bool) constant('SEND_OTP_ON_LOCAL'));
        $skipLocalBlock = (defined('FORCE_SEND_TEST') && (bool) constant('FORCE_SEND_TEST'))
            || (defined('SEND_EMAIL_ON_LOCAL') && (bool) constant('SEND_EMAIL_ON_LOCAL'))
            || $allowLocalOtp;
        if ((defined('IS_LOCAL') && (bool) constant('IS_LOCAL')) && !$skipLocalBlock) {
            $this->logLocalEmail($to, $subject, $content);
            return true; // Form still shows success
        }

        $token = $this->getAccessToken();
        if (!$token) {
            return false;
        }

        $url = "https://graph.microsoft.com/v1.0/users/" . $this->fromEmail . "/sendMail";

        $emailData = [
            "message" => [
                "subject" => $subject,
                "body" => [
                    "contentType" => "HTML",
                    "content" => $content
                ],
                "toRecipients" => [
                    [
                        "emailAddress" => [
                            "address" => $to
                        ]
                    ]
                ]
            ],
            "saveToSentItems" => "true"
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($emailData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer $token",
            "Content-Type: application/json"
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // 202 Accepted = Success
        if ($httpCode === 202) {
            return true;
        } else {
            $errMsg = $err ? "cURL error: $err | " : "";
            $this->logError("Send Mail Error ($httpCode): {$errMsg}{$response}");
            return false;
        }
    }

    // On local: save email to file instead of sending (no spam to info@)
    private function logLocalEmail($to, $subject, $content) {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        $line = "\n" . str_repeat('=', 80) . "\n";
        $line .= "[" . date('Y-m-d H:i:s') . "] LOCAL - Email NOT sent (would go to: $to)\n";
        $line .= "Subject: $subject\n";
        $line .= str_repeat('-', 80) . "\n";
        $line .= strip_tags($content) . "\n";
        file_put_contents($logDir . '/email_preview.log', $line, FILE_APPEND);
    }

    // Logging Helper
    private function logError($msg) {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) mkdir($logDir, 0777, true);
        file_put_contents($logDir . '/oauth_errors.log', "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
    }

    private function e($value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    // --- Public Methods (Unchanged Logic, just calling new sendMail) ---

    public function sendOTP($to, $otp) {
        // Emergency Debug Logger - records generated OTP so admins can always retrieve it if mail is delayed
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        @file_put_contents($logDir . '/otp_debug.log', "[" . date('Y-m-d H:i:s') . "] To: $to | OTP: $otp | Subject: Your LVP Admin Login Code" . PHP_EOL, FILE_APPEND | LOCK_EX);

        $subject = "Your LVP Admin Login Code";
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; color: #333;'>
            <div style='max-width: 500px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                <h2 style='color: #ec5e2a;'>LVP Admin Access</h2>
                <p>Hello,</p>
                <p>You requested a secure login code for the LVP Renewables Admin Panel.</p>
                <div style='background: #f4f4f4; padding: 15px; text-align: center; font-size: 24px; font-weight: bold; letter-spacing: 5px; border-radius: 5px; margin: 20px 0;'>
                    $otp
                </div>
                <p>This code is valid for 10 minutes. Do not share it with anyone.</p>
                <br>
                <p style='font-size: 12px; color: #888;'>If you did not request this, please ignore this email.</p>
            </div>
        </body>
        </html>
        ";
        return $this->sendMail($to, $subject, $body, true);
    }

    public function sendQuoteNotification($data, $extraEmails = []) {
        $recipients = [
            "info@lvprenewables.ie"
        ];
        
        if (!empty($extraEmails) && is_array($extraEmails)) {
            foreach ($extraEmails as $e) {
                if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $e;
                }
            }
        }

        $subject = "New Quote Request - " . ($data['name'] ?? '');
        $safeName = $this->e($data['name'] ?? '');
        $safeEmail = $this->e($data['email'] ?? '');
        $safePhone = $this->e($data['phone'] ?? '');
        $safeAddress = $this->e($data['address'] ?? '');
        $safeEircode = $this->e($data['eircode'] ?? '');
        $safePropertyType = $this->e($data['property_type'] ?? '');
        $safeInterest = $this->e($data['interest'] ?? '');
        $safeBills = $this->e($data['bills'] ?? '');
        $safeMessage = nl2br($this->e($data['message'] ?? ''));
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                <h2 style='color: #ec5e2a; border-bottom: 2px solid #ec5e2a; padding-bottom: 10px;'>New Quote Request Received</h2>
                <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>Personal Details</h3>
                <p><strong>Name:</strong> {$safeName}</p>
                <p><strong>Email:</strong> {$safeEmail}</p>
                <p><strong>Phone:</strong> {$safePhone}</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>Property & Interest</h3>
                <p><strong>Address:</strong> {$safeAddress}</p>
                <p><strong>Eircode:</strong> {$safeEircode}</p>
                <p><strong>Property Type:</strong> {$safePropertyType}</p>
                <p><strong>Interest:</strong> {$safeInterest}</p>
                <p><strong>Bills:</strong> {$safeBills}</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>Message</h3>
                <p>{$safeMessage}</p>
                <div style='margin-top: 20px; font-size: 12px; color: #888; border-top: 1px solid #eee; padding-top: 10px;'>
                    Sent from LVP Renewables Website
                </div>
            </div>
        </body>
        </html>
        ";
        
        $success = true;
        foreach ($recipients as $to) {
            if (!$this->sendMail($to, $subject, $body)) {
                $success = false;
            }
        }
        return $success;
    }

    public function sendContactNotification($data) {
        $recipients = [
            "info@lvprenewables.ie"
        ];
        $subject = "New Contact Inquiry - " . ($data['name'] ?? '');
        $safeName = $this->e($data['name'] ?? '');
        $safeEmail = $this->e($data['email'] ?? '');
        $safePhone = $this->e($data['phone'] ?? '');
        $safeSubject = $this->e($data['subject'] ?? '');
        $safeMessage = nl2br($this->e($data['message'] ?? ''));
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                <h2 style='color: #2563eb; border-bottom: 2px solid #2563eb; padding-bottom: 10px;'>New Contact Form Submission</h2>
                <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>Contact Details</h3>
                <p><strong>Name:</strong> {$safeName}</p>
                <p><strong>Email:</strong> {$safeEmail}</p>
                <p><strong>Phone:</strong> {$safePhone}</p>
                <p><strong>Subject:</strong> {$safeSubject}</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>Message</h3>
                <p>{$safeMessage}</p>
                <div style='margin-top: 20px; font-size: 12px; color: #888; border-top: 1px solid #eee; padding-top: 10px;'>
                    Sent from LVP Renewables Contact Page
                </div>
            </div>
        </body>
        </html>
        ";
        
        $success = true;
        foreach ($recipients as $to) {
            if (!$this->sendMail($to, $subject, $body)) {
                $success = false;
            }
        }
        return $success;
    }

    public function sendProductQueryNotification($data) {
        $recipients = [
            "info@lvprenewables.ie"
        ];
        $subject = "New Product Query - " . ($data['name'] ?? '');
        $safeName = $this->e($data['name'] ?? '');
        $safeEmail = $this->e($data['email'] ?? '');
        $safePhone = $this->e($data['phone'] ?? '');
        $safeAddress = $this->e($data['address'] ?? '');
        $safeReferral = $this->e($data['referral'] ?? '');
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                <h2 style='color: #ec5e2a; border-bottom: 2px solid #ec5e2a; padding-bottom: 10px;'>New Product Page Inquiry</h2>
                <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                <h3 style='background: #f4f4f4; padding: 10px;'>User Details</h3>
                <p><strong>Name:</strong> {$safeName}</p>
                <p><strong>Email:</strong> {$safeEmail}</p>
                <p><strong>Mobile:</strong> {$safePhone}</p>
                <p><strong>Address:</strong> {$safeAddress}</p>
                <p><strong>Referral:</strong> {$safeReferral}</p>
                <div style='margin-top: 20px; font-size: 12px; color: #888; border-top: 1px solid #eee; padding-top: 10px;'>
                    Sent from LVP Renewables 'Our Products' Page
                </div>
            </div>
        </body>
        </html>
        ";
        
        $success = true;
        foreach ($recipients as $to) {
            if (!$this->sendMail($to, $subject, $body)) {
                $success = false;
            }
        }
        return $success;
    }

    public function sendSystemAlert($subject, $message) {
        $recipients = [
            "info@lvprenewables.ie"
        ];
        $safeMessage = nl2br(htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8'));
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 680px; margin: auto; padding: 20px; border: 1px solid #fca5a5; border-radius: 10px; background: #fff7f7;'>
                <h2 style='color: #b91c1c; border-bottom: 2px solid #ef4444; padding-bottom: 10px;'>System Alert</h2>
                <p><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
                <div style='background: #fff; border: 1px solid #fecaca; border-radius: 8px; padding: 12px;'>
                    {$safeMessage}
                </div>
                <p style='margin-top: 16px; font-size: 12px; color: #6b7280;'>Sent automatically from Lead Delivery Dashboard monitoring.</p>
            </div>
        </body>
        </html>
        ";

        $success = true;
        foreach ($recipients as $to) {
            if (!$this->sendMail($to, (string) $subject, $body)) {
                $success = false;
            }
        }
        return $success;
    }

    public function sendChatbotNotification($data, $extraEmails = []) {
        $recipients = [
            "info@lvprenewables.ie"
        ];
        
        if (!empty($extraEmails) && is_array($extraEmails)) {
            foreach ($extraEmails as $e) {
                if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $e;
                }
            }
        }

        $subject = "New Chatbot Lead - " . ($data['name'] ?? '');
        $safeName = $this->e($data['name'] ?? '');
        $safeEmail = $this->e($data['email'] ?? '');
        $safePhone = $this->e($data['phone'] ?? '');
        $safeAddress = $this->e($data['address'] ?? '');
        $safeEircode = $this->e($data['eircode'] ?? '');
        $safeInterest = $this->e($data['interest'] ?? '');
        $safeMessage = nl2br($this->e($data['message'] ?? ''));
        
        $body = "
        <html>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 650px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                <h2 style='color: #2563eb; border-bottom: 2px solid #2563eb; padding-bottom: 10px;'>New Chatbot Lead Received</h2>
                <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                
                <table style='width: 100%; border-collapse: collapse; margin-top: 20px;'>
                    <tr>
                        <th colspan='2' style='background: #f4f4f4; padding: 10px; text-align: left; font-size: 16px; border: 1px solid #ddd;'>Lead Details</th>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; width: 130px;'>Name</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeName}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>Email</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeEmail}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>Phone</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safePhone}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>Address</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeAddress}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>Eircode</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeEircode}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>Interest</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeInterest}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; vertical-align: top;'>Message Details</td>
                        <td style='padding: 10px; border: 1px solid #ddd;'>{$safeMessage}</td>
                    </tr>
                </table>
";

        if (!empty($data['conversation_log']) && is_array($data['conversation_log'])) {
            $body .= "<h3 style='margin-top: 25px; color: #333;'>Chat History</h3>
            <div style='background: #f9f9f9; padding: 15px; border-radius: 5px; border: 1px solid #ddd;'>";
            foreach ($data['conversation_log'] as $msg) {
                $sender = ($msg['sender'] === 'bot') ? '<strong style="color: #ec5e2a;">Bot:</strong>' : '<strong style="color: #2563eb;">User:</strong>';
                $text = htmlspecialchars((string) $msg['message'], ENT_QUOTES, 'UTF-8');
                $body .= "<div style='margin-bottom: 8px; font-size: 14px;'>{$sender} {$text}</div>";
            }
            $body .= "</div>";
        }

        $body .= "
                <div style='margin-top: 20px; font-size: 12px; color: #888; border-top: 1px solid #eee; padding-top: 10px;'>
                    Sent from LVP Renewables Chatbot
                </div>
            </div>
        </body>
        </html>
        ";
        
        $success = true;
        foreach ($recipients as $to) {
            if (!$this->sendMail($to, $subject, $body)) {
                $success = false;
            }
        }
        return $success;
    }
}
?>
