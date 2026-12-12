<?php
/**
 * Enterpryze API Service - Prospect & Lead Integration
 * 
 * When client provides API guide, update:
 * - admin/config-enterpryze.php (endpoints, auth structure)
 * - authenticate() method (request/response format)
 * - createLead() method (payload structure per API docs)
 */

class EnterpryzeService {
    private $apiUsername;
    private $apiPassword;
    private $authEndpoint;
    private $prospectEndpoint;
    private $surferAuth;
    private $surferOrgId;
    private $logDir;
    private $lastError;
    private $lastHttpCode;

    public function __construct() {
        $this->apiUsername = defined('ENTERPRYZE_API_USERNAME') ? ENTERPRYZE_API_USERNAME : '';
        $this->apiPassword = defined('ENTERPRYZE_API_PASSWORD') ? ENTERPRYZE_API_PASSWORD : '';
        $this->authEndpoint = defined('ENTERPRYZE_AUTH_ENDPOINT') ? ENTERPRYZE_AUTH_ENDPOINT : '';
        $this->prospectEndpoint = defined('ENTERPRYZE_LEADS_URL') ? ENTERPRYZE_LEADS_URL : '';
        $this->surferAuth = defined('ENTERPRYZE_SURFER_AUTH') ? ENTERPRYZE_SURFER_AUTH : '';
        $this->surferOrgId = defined('ENTERPRYZE_SURFER_ORG_ID') ? ENTERPRYZE_SURFER_ORG_ID : '';
        $this->logDir = __DIR__ . '/../logs';
        $this->lastError = '';
        $this->lastHttpCode = 0;
        if (!is_dir($this->logDir)) {
            mkdir($this->logDir, 0777, true);
        }
    }

    public function getLastError(): string {
        return $this->lastError;
    }

    public function getLastHttpCode(): int {
        return $this->lastHttpCode;
    }

    /**
     * Check if Enterpryze integration is enabled and configured
     */
    public function isConfigured(): bool {
        if (!defined('ENTERPRYZE_ENABLED') || !ENTERPRYZE_ENABLED) {
            return false;
        }
        return !empty($this->apiUsername) && !empty($this->apiPassword);
    }

    /**
     * Authenticate and get surferAuth + surferOrganisationId
     * UPDATE this method when client provides exact auth request/response format
     * 
     * @return array|null ['surferAuth' => ..., 'surferOrganisationId' => ...] or null on failure
     */
    public function authenticate(): ?array {
        // If client provided values directly, use them
        if (!empty($this->surferAuth) && !empty($this->surferOrgId)) {
            return [
                'surferAuth' => $this->surferAuth,
                'surferOrganisationId' => $this->surferOrgId
            ];
        }

        // Auth via API - try username/email + password
        $payload = [
            'username' => $this->apiUsername,
            'password' => $this->apiPassword,
            'email' => $this->apiUsername
        ];

        // Per client (Jaydip): api.enterpryze.com is the correct root for auth
        // powerapps.mb-host.com is ONLY for private Leads API, NOT for auth
        $endpoints = [
            'https://api.enterpryze.com/public/v1/authenticate'  // Official Enterpryze auth
        ];

        foreach ($endpoints as $url) {
            $ch = curl_init();
            // JSON body only - no Basic Auth (some APIs reject when both sent)
            $headers = [
                'Content-Type: application/json',
                'Accept: application/json'
            ];
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 15
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                $this->log("Enterpryze Auth Failed", "HTTP $httpCode @ $url", $response);
                continue;
            }

            $data = json_decode($response, true);
            if (!$data) {
                $this->log("Enterpryze Auth", "Invalid JSON @ $url", $response);
                continue;
            }

            $surferAuth = $data['surferAuth'] ?? $data['token'] ?? $data['access_token'] ?? $data['authToken'] ?? null;
            $surferOrgId = $data['surferOrganisationId'] ?? $data['organisationId'] ?? $data['orgId'] ?? $data['organizationId'] ?? $data['organisationCode'] ?? null;

            if (!empty($surferAuth) && !empty($surferOrgId)) {
                $this->log("Enterpryze Auth", "Success @ $url", "surferAuth + surferOrganisationId obtained");
                return [
                    'surferAuth' => (string) $surferAuth,
                    'surferOrganisationId' => (string) $surferOrgId
                ];
            }
            $this->log("Enterpryze Auth", "Missing surferAuth/surferOrgId @ $url", $response);
        }
        return null;
    }

    /**
     * Create Prospect/Lead in Enterpryze - Payload per PDF (Prospect+Lead Example)
     * 
     * @param array $leadData Keys: first_name, last_name, email, phone, eircode, property_type, interest, bill_estimate, message
     * @return bool Success
     */
    public function createLead(array $leadData): bool {
        $this->lastError = '';
        $this->lastHttpCode = 0;

        if (!$this->isConfigured()) {
            $this->lastError = 'Enterpryze integration not configured';
            return false;
        }

        $validationErrors = $this->validateLeadData($leadData);
        if (!empty($validationErrors)) {
            $this->lastError = 'Payload validation failed: ' . implode(', ', $validationErrors);
            $this->log("Enterpryze createLead Failed", "Local validation failed", $this->lastError);
            return false;
        }

        $auth = $this->authenticate();
        if (!$auth) {
            $this->log("Enterpryze createLead", "Authentication failed - unable to obtain surferAuth/surferOrganisationId", "");
            $this->lastError = 'Authentication failed (surferAuth/surferOrganisationId missing from auth server)';
            return false;
        }

        return $this->callLeadsApiWithRetry($leadData, $auth);
    }

    /**
     * Make the actual Leads API POST call
     */
    private function callLeadsApiWithRetry(array $leadData, array $auth): bool {
        $maxAttempts = 3;
        $retryDelayMs = [250, 700];
        $lastFailureMessage = '';

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $result = $this->callLeadsApi($leadData, $auth);
            if ($result['success']) {
                return true;
            }

            $lastFailureMessage = (string) ($result['error'] ?? 'Unknown API failure');
            $isRetryable = (bool) ($result['retryable'] ?? false);
            if (!$isRetryable || $attempt === $maxAttempts) {
                break;
            }

            $waitMs = $retryDelayMs[$attempt - 1] ?? 1200;
            usleep($waitMs * 1000);
        }

        $this->lastError = $lastFailureMessage;
        return false;
    }

    private function callLeadsApi(array $leadData, array $auth): array {
        $rawFirstName = trim($leadData['first_name'] ?? '');
        $rawLastName = trim($leadData['last_name'] ?? '');
        if ($rawFirstName === '' && $rawLastName !== '') {
            $rawFirstName = $rawLastName;
            $rawLastName = '.';
        } elseif ($rawLastName === '' && $rawFirstName !== '') {
            $parts = preg_split('/\s+/', $rawFirstName, 2);
            if (count($parts) > 1) {
                $rawFirstName = $parts[0];
                $rawLastName = $parts[1];
            } else {
                $rawLastName = '.';
            }
        }
        
        $firstName = mb_substr($rawFirstName ?: 'Customer', 0, 50);
        $lastName = mb_substr($rawLastName ?: '.', 0, 50);
        $rawFullName = trim($firstName . ' ' . ($lastName !== '.' ? $lastName : ''));
        $fullName = mb_substr($rawFullName ?: 'Customer', 0, 50);
        $email = mb_substr(trim($leadData['email'] ?? ''), 0, 100);
        
        $rawPhone = trim((string) ($leadData['phone'] ?? $leadData['mobile'] ?? ''));
        $phoneDigits = preg_replace('/\D+/', '', $rawPhone);
        $interest = $leadData['interest'] ?? '';
        $message = trim($leadData['message'] ?? '');

        // Sanitize and normalize phone (Max 20 chars for Enterpryze / SAP B1)
        if (strlen($phoneDigits) >= 7) {
            $phonePrefix = str_starts_with($rawPhone, '+') ? '+' : '';
            $phone = mb_substr($phonePrefix . $phoneDigits, 0, 20);
        } else {
            // Fallback placeholder for valid email leads where phone was not captured
            $phone = '0800000000';
            $message = "[NOTE: Customer did not provide phone number in chat. Contact via email: " . $email . "]\n\n" . $message;
        }

        if (mb_strlen($rawPhone) > 20 && strpos($rawPhone, '(') !== false) {
            $message = "Customer Phone Note: " . $rawPhone . "\n\n" . $message;
        }

        $street = trim((string) ($leadData['street'] ?? $leadData['address'] ?? ''));
        $eircode = trim((string) ($leadData['eircode'] ?? ''));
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
        $eircode = mb_substr($eircode, 0, 20);

        // Smart fix: If user pasted a long message into the name field, append the full text to the message/comments
        if (mb_strlen($rawFullName) > 50) {
            $message = "User's Full Input in Name Field: \n" . $rawFullName . "\n\n" . $message;
        }

        // cardCode: Mandatory + unique. Second-based values caused intermittent duplicates.
        $cardCode = $this->generateCardCode();

        // leadName: Enquiry subject (max 100 chars)
        $leadName = trim(substr($interest . ' - ' . ($leadData['property_type'] ?? ''), 0, 100));
        if ($leadName === '') {
            $leadName = 'Website Lead';
        }

        // totalValue:
        // 1) Prefer explicit default from config (testing: 9800)
        // 2) Fallback: parse from bill_estimate (e.g. "100-200" -> 150)
        $billEst = $leadData['bill_estimate'] ?? '';

        $configuredTotal = 0.0;
        if (defined('ENTERPRYZE_DEFAULT_TOTAL_VALUE')) {
            $configuredTotal = (float) constant('ENTERPRYZE_DEFAULT_TOTAL_VALUE');
        }

        if ($configuredTotal > 0) {
            $totalValue = (int) round($configuredTotal);
        } else {
            $totalValue = 0;
            if (preg_match('/(\d+)-(\d+)/', $billEst, $m)) {
                $totalValue = (int) (($m[1] + $m[2]) / 2);
            } elseif (preg_match('/(\d+)\+/', $billEst, $m)) {
                $totalValue = (int) $m[1];
            }
            // API validation: value must be > 0
            if ($totalValue <= 0) {
                $totalValue = 1;
            }
        }

        $payload = [
            'cardCode' => $cardCode,
            'name' => $fullName,
            'work' => $phone,
            'email' => $email,
            'leadName' => $leadName,
            'comments' => "Property: " . ($leadData['property_type'] ?? '') . "\nBill: " . $billEst . "\n\n" . $message,
            'totalValue' => $totalValue,
            'expectedCloseDate' => date('Y-m-d', strtotime('+30 days')),
            'contacts' => [
                [
                    'type' => 'person',
                    'name' => $fullName,
                    'active' => true,
                    'work' => $phone,
                    'mobile' => $phone,
                    'email' => $email,
                    'firstName' => $firstName,
                    'surname' => $lastName,
                    'isDefault' => true
                ]
            ]
        ];

        $addressParts = $this->extractAddressParts($street);

        // Add address payload with explicit Bill-To/Ship-To naming.
        if ($street !== '' || $eircode !== '') {
            // Only use valid Eircode for zipCode (max 20 chars); never put street address in zipCode
            $zipCode = ($eircode !== '') ? mb_substr($eircode, 0, 20) : '';
            $payload['addresses'] = [
                [
                    'address' => 'Bill-To',
                    'addressType' => 'B',
                    'streetNumber' => $addressParts['streetNumber'],
                    'street' => $addressParts['street'],
                    'city' => $addressParts['city'],
                    'county' => '',
                    'zipCode' => $zipCode,
                    'countryCode' => 'IE'
                ],
                [
                    'address' => mb_substr($fullName, 0, 50),
                    'addressType' => 'S',
                    'streetNumber' => mb_substr($addressParts['streetNumber'], 0, 50),
                    'street' => mb_substr($addressParts['street'], 0, 100),
                    'city' => mb_substr($addressParts['city'], 0, 50),
                    'county' => '',
                    'zipCode' => $zipCode,
                    'countryCode' => 'IE'
                ]
            ];
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json'
        ];
        if (!empty($auth['surferAuth']) && !empty($auth['surferOrganisationId'])) {
            $headers[] = 'surferAuth: ' . $auth['surferAuth'];
            $headers[] = 'surferOrganisationId: ' . $auth['surferOrganisationId'];
        }
        if (!empty($auth['extraHeaders'])) {
            $headers = array_merge($headers, $auth['extraHeaders']);
        }

        $ch = curl_init();
        $payloadJson = json_encode($payload);

        $opts = [
            CURLOPT_URL => $this->prospectEndpoint,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payloadJson,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_USERAGENT => 'LVP-Renewables/1.0 (+website lead sync)',
        ];

        // Some hosts enforce TLS1.2+; setting explicitly helps on older stacks.
        if (defined('CURL_SSLVERSION_TLSv1_2')) {
            $opts[CURLOPT_SSLVERSION] = CURL_SSLVERSION_TLSv1_2;
        }

        // SSL verification control (recommended ON for production).
        // Default behavior:
        // - if IS_LOCAL=true and ENTERPRYZE_SSL_VERIFY is not explicitly false/true: disable verification to avoid CA issues on Windows/XAMPP
        // - otherwise: verify
        $isLocal = (defined('IS_LOCAL') && IS_LOCAL);
        $sslVerify = defined('ENTERPRYZE_SSL_VERIFY') ? (bool) constant('ENTERPRYZE_SSL_VERIFY') : !$isLocal;
        if (!$sslVerify) {
            $opts[CURLOPT_SSL_VERIFYPEER] = false;
            $opts[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        // Optional explicit CA bundle path
        $caPath = defined('ENTERPRYZE_CA_BUNDLE_PATH') ? (string) ENTERPRYZE_CA_BUNDLE_PATH : '';
        if (!empty($caPath)) {
            $opts[CURLOPT_CAINFO] = $caPath;
        }

        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $curlErrNo = curl_errno($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        // Transport-level error (DNS/SSL/timeout/firewall). curl often reports HTTP 0 in this case.
        if ($response === false || $curlErrNo !== 0 || $httpCode === 0) {
            $detail = "URL: {$finalUrl}\n"
                . "cURL errno: {$curlErrNo}\n"
                . "cURL error: {$curlErr}\n"
                . "HTTP: {$httpCode}\n"
                . "SSL verify: " . ($sslVerify ? 'on' : 'off') . "\n"
                . "Payload bytes: " . strlen($payloadJson);
            $this->lastHttpCode = 0;
            $this->lastError = "Transport error: cURL {$curlErrNo} {$curlErr}";
            $this->log("Enterpryze createLead Failed", "Transport error", $detail);
            return [
                'success' => false,
                'retryable' => true,
                'httpCode' => 0,
                'error' => $this->lastError
            ];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            $this->lastHttpCode = $httpCode;
            $this->lastError = '';
            $this->log("Enterpryze createLead", "Success", "HTTP $httpCode - " . substr((string)$response, 0, 200));
            return [
                'success' => true,
                'retryable' => false,
                'httpCode' => $httpCode,
                'error' => ''
            ];
        }

        $cleanError = $this->extractErrorFromResponse((string) $response);
        $this->lastHttpCode = $httpCode;
        $this->lastError = "HTTP {$httpCode}: {$cleanError}";
        $this->log("Enterpryze createLead Failed", "HTTP $httpCode", (string)$response);
        return [
            'success' => false,
            'retryable' => $httpCode >= 500 || $httpCode === 429,
            'httpCode' => $httpCode,
            'error' => $this->lastError
        ];
    }

    private function validateLeadData(array $leadData): array {
        $errors = [];
        $email = trim((string) ($leadData['email'] ?? ''));
        $firstName = trim((string) ($leadData['first_name'] ?? ''));
        $lastName = trim((string) ($leadData['last_name'] ?? ''));
        $phone = preg_replace('/\D+/', '', (string) ($leadData['phone'] ?? ''));
        $interest = trim((string) ($leadData['interest'] ?? ''));

        if ($firstName === '' && $lastName === '') {
            $errors[] = 'first_name/last_name missing';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'invalid email';
        }
        // If phone is missing or < 7 digits, allow fallback if valid email is present
        if ($phone === '' || strlen($phone) < 7) {
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'invalid phone';
            }
        }
        if ($interest === '') {
            $errors[] = 'interest missing';
        }
        return $errors;
    }

    /**
     * Best-effort address parsing:
     * - "Unit 5, Jervis St, Dublin 1" => streetNumber=Unit 5, street=Jervis St, city=Dublin 1
     * - If we cannot confidently parse, preserve existing behavior.
     */
    private function extractAddressParts(string $street): array {
        $street = trim($street);
        $parts = [
            'streetNumber' => '',
            'street' => $street,
            'city' => ''
        ];

        if ($street === '') {
            return $parts;
        }

        $segments = array_values(array_filter(array_map('trim', explode(',', $street)), static function ($value) {
            return $value !== '';
        }));

        if (count($segments) >= 3) {
            $parts['streetNumber'] = $segments[0];
            $parts['street'] = $segments[1];
            $parts['city'] = implode(', ', array_slice($segments, 2));
            return $parts;
        }

        if (count($segments) === 2) {
            $parts['street'] = $segments[0];
            $parts['city'] = $segments[1];
        }

        return $parts;
    }

    private function generateCardCode(): string {
        $timePart = date('His');
        $randPart = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        return 'WEB' . $timePart . $randPart;
    }

    private function log(string $event, string $message, string $detail): void {
        $line = "[" . date('Y-m-d H:i:s') . "] [$event] $message\n";
        if (!empty($detail)) {
            $clean = $this->extractErrorFromResponse($detail);
            $line .= "Detail: " . $clean . "\n";
        }
        file_put_contents($this->logDir . '/enterpryze.log', $line . "\n", FILE_APPEND);
    }

    /** Extract meaningful error from API response (avoid dumping full HTML) */
    private function extractErrorFromResponse(string $response): string {
        $response = trim($response);
        if (preg_match('/<pre[^>]*>(.*?)<\/pre>/is', $response, $m)) {
            return trim(strip_tags($m[1]));
        }
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $response, $m)) {
            return trim(strip_tags($m[1]));
        }
        if (strpos($response, '<?xml') === 0 || preg_match('/<[a-z]/i', $response)) {
            return 'XML/HTML error response';
        }
        return substr($response, 0, 200);
    }
}
