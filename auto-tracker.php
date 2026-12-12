<?php
/**
 * Auto-Tracker: Async Version
 * ============================
 * ✅ FIX #1: No longer makes a blocking cURL call to ip-api.com on every page load.
 *
 * Instead, this file outputs a tiny <script> tag that fires a background fetch()
 * to track.php AFTER the page has fully loaded. The visitor sees the page instantly.
 *
 * Injected via .htaccess auto_prepend_file on live server (not localhost).
 */

// Skip admin panel, API, tracking endpoint itself, and form submissions
$uri = $_SERVER['REQUEST_URI'] ?? '';
if (
    strpos($uri, '/admin')       !== false ||
    strpos($uri, 'submit-form')  !== false ||
    strpos($uri, '/track.php')   !== false ||
    strpos($uri, 'api/')         !== false ||
    strpos($uri, 'sitemap')      !== false ||
    defined('NO_AUTO_TRACK')
) {
    return; // Do nothing
}

// Skip AJAX requests — they don't need tracking
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    return;
}

// Skip POST requests (form submissions)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    return;
}

// Mark so we don't double-inject
define('NO_AUTO_TRACK', true);

// Determine base path for the fetch call
$siteBase = '/';
if (!defined('DB_HOST')) {
    @require_once __DIR__ . '/admin/config.php';
}
if (defined('SITE_URL')) {
    $siteBase = rtrim(SITE_URL, '/') . '/';
}

$trackUrl = $siteBase . 'track.php';
?>
<script>
// LVP Async Visitor Tracker — fires after page is fully loaded (no blocking)
(function () {
    if (window._lvpTracked) return;
    window._lvpTracked = true;
    window.addEventListener('load', function () {
        try {
            fetch('<?= htmlspecialchars($trackUrl, ENT_QUOTES) ?>', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: ''
            }).catch(function () { /* silent fail — tracking is non-critical */ });
        } catch (e) { /* silent fail */ }
    });
}());
</script>
