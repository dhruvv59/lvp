<?php
/**
 * Enterpryze API Configuration
 * Based on: Enterpryze API Prospect+Lead Example (PDF)
 * LVP custom Leads API at powerapps.mb-host.com
 */

// Enable only on live; keep disabled on local by default.
if (!defined('ENTERPRYZE_ENABLED')) {
    $isLocal = defined('IS_LOCAL') ? (bool) IS_LOCAL : false;
    define('ENTERPRYZE_ENABLED', !$isLocal);
}

// Environment: 'test' or 'live'
if (!defined('ENTERPRYZE_ENV')) {
    define('ENTERPRYZE_ENV', ENTERPRYZE_ENABLED ? 'live' : 'test');
}

/**
 * SSL verification for Enterpryze Leads API (HTTPS).
 *
 * - On production: keep this TRUE (recommended).
 * - On local XAMPP/Windows: if you see "cURL errno 60 ... unable to get local issuer certificate",
 *   set this FALSE OR configure a CA bundle (preferred) via ENTERPRYZE_CA_BUNDLE_PATH / php.ini curl.cainfo.
 */
// Optional overrides (define in admin/config.php AFTER IS_LOCAL is set):
// - ENTERPRYZE_SSL_VERIFY (bool)
// - ENTERPRYZE_CA_BUNDLE_PATH (absolute path to cacert.pem)
if (!defined('ENTERPRYZE_CA_BUNDLE_PATH')) {
    define('ENTERPRYZE_CA_BUNDLE_PATH', '');
}

/**
 * Default Lead / Total Value for Enterpryze (testing).
 *
 * Richard: "Yes please to 9800 and margin of 35%. This is still in testing and not live yet.
 * I think the Lead value can be defaulted in the API".
 *
 * We send this number as totalValue for all web leads while in testing.
 * When live, adjust or remove as required.
 */
if (!defined('ENTERPRYZE_DEFAULT_TOTAL_VALUE')) {
    define('ENTERPRYZE_DEFAULT_TOTAL_VALUE', 9800);
}

// API Credentials (from client) - LVP Test
define('ENTERPRYZE_API_USERNAME', 'YOUR_ENTERPRYZE_API_USERNAME');
define('ENTERPRYZE_API_PASSWORD', 'YOUR_ENTERPRYZE_API_PASSWORD');


// LVP custom Leads API (from PDF)
define('ENTERPRYZE_LEADS_URL', 'https://powerapps.mb-host.com/EnterpryzeAPI/api/Leads');

// Auth - Per client: api.enterpryze.com is the correct root for authentication
define('ENTERPRYZE_AUTH_ENDPOINT', 'https://api.enterpryze.com/public/v1/authenticate');

// If client provides surferAuth & surferOrganisationId directly (skip auth call):
define('ENTERPRYZE_SURFER_AUTH', '');        // Leave empty to use authenticate()
define('ENTERPRYZE_SURFER_ORG_ID', '');      // Leave empty to use authenticate()

// EnquiryBot Zapier webhook token (set a long random value before enabling on live).
// Zapier should send this in either:
// - Header: X-Webhook-Token: <token>
// - Query:  ?token=<token>
if (!defined('ENQUIRYBOT_WEBHOOK_TOKEN')) {
    define('ENQUIRYBOT_WEBHOOK_TOKEN', 'YOUR_ENQUIRYBOT_WEBHOOK_TOKEN');
}
