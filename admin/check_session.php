<?php
// disable caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once 'config.php';
checkLogin();
require_permission('system.logs.view');

// Prepare Status Report
$status = [
    'session_active' => false,
    'session_user' => 'None',
    'cookie_found' => false,
    'cookie_token' => 'None',
    'security_check' => 'Pending'
];

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    $status['session_active'] = true;
    $status['session_user'] = $_SESSION['admin_name'] . ' (ID: ' . $_SESSION['admin_id'] . ')';
    $status['last_activity'] = isset($_SESSION['last_activity']) ? date('H:i:s', $_SESSION['last_activity']) : 'N/A';
}

if (isset($_COOKIE[ADMIN_REMEMBER_COOKIE_NAME])) {
    $status['cookie_found'] = true;
    $status['cookie_token'] = substr($_COOKIE[ADMIN_REMEMBER_COOKIE_NAME], 0, 10) . '... (Masked)';
}

// Token Verification Test
if ($status['cookie_found']) {
    $stmt = $pdo->prepare("SELECT id FROM admins WHERE remember_token = ?");
    $stmt->execute([$_COOKIE[ADMIN_REMEMBER_COOKIE_NAME]]);
    if ($stmt->fetch()) {
        $status['security_check'] = '✅ VALID (Cookie matches DB)';
    } else {
        $status['security_check'] = '❌ INVALID (Cookie/Token Mismatch)';
    }
} else {
    $status['security_check'] = 'ℹ️ No persistent cookie set';
}

echo "<h2>🕵️ Session & Cookie Inspector</h2>";
echo "<pre style='background:#f4f4f4; padding:15px; border-radius:10px; font-size:14px;'>";
print_r($status);
echo "</pre>";

echo "<br><a href='index.php'>Go to Dashboard</a>";
?>

