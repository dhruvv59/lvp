<?php
/**
 * track.php — Async Visitor Tracking Endpoint
 * ============================================
 * Called via JavaScript fetch() AFTER the page has fully loaded.
 * This means: the visitor sees the page immediately.
 * The IP geolocation API call happens in the background — ZERO impact on page speed.
 *
 * ✅ FIX #1: Removed blocking cURL from page load path
 * ✅ FIX #2: IP address last octet masked for GDPR compliance
 */

// No HTML output — this is a silent background endpoint
define('NO_AUTO_TRACK', true);

// Only allow POST requests from same origin
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Verify request is from same site (basic CSRF guard for public endpoint)
$origin  = $_SERVER['HTTP_ORIGIN']  ?? '';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$host    = $_SERVER['HTTP_HOST']    ?? '';

$allowedHosts = [$host, 'www.lvprenewables.ie', 'lvprenewables.ie', 'localhost'];
$originHost   = parse_url($origin,  PHP_URL_HOST) ?? '';
$refererHost  = parse_url($referer, PHP_URL_HOST) ?? '';

$isAllowedOrigin  = in_array($originHost,  $allowedHosts, true);
$isAllowedReferer = in_array($refererHost, $allowedHosts, true);
$isLocal          = in_array($host, ['localhost', '127.0.0.1'], true);

if (!$isLocal && !$isAllowedOrigin && !$isAllowedReferer) {
    http_response_code(403);
    exit;
}

// Load config & tracker silently
if (!defined('DB_HOST')) {
    @require_once __DIR__ . '/admin/config.php';
}

if (!defined('DB_HOST')) {
    http_response_code(500);
    exit;
}

// Load tracker class definition
@require_once __DIR__ . '/visitor-tracker.php';

// Manually trigger the tracking asynchronously!
if (class_exists('VisitorTracker')) {
    $tracker = new VisitorTracker();
    $tracker->track();
}

// Respond with empty 204 No Content — JS doesn't need any response
http_response_code(204);
exit;
