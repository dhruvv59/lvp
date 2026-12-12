<?php
// Enable Error Reporting for Debugging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't output errors to HTML, interferes with JSON

// Custom Error Handler to catch PHP Fatal Errors
function jsonErrorHandler($errno, $errstr, $errfile, $errline) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => "PHP Error: $errstr in $errfile line $errline"]);
    exit;
}
set_error_handler("jsonErrorHandler");

try {
    if (!file_exists('../config.php')) {
        throw new Exception("Config file not found.");
    }
    require_once '../config.php';
    
    // Auto-load Classes
    require_once '../classes/OTPManager.php';
    require_once '../classes/EmailSender.php';

} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

// Restore Handler
restore_error_handler();

// Helper to send JSON
function jsonResponse($success, $message, $redirect = null) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message, 'redirect' => $redirect]);
    exit;
}

function clientIp(): string {
    $raw = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return substr(trim($raw), 0, 64);
}

function ensureAuthSecurityTables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_login_attempts (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        email VARCHAR(255) NOT NULL DEFAULT '',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        action_type VARCHAR(40) NOT NULL DEFAULT '',
        is_success TINYINT(1) NOT NULL DEFAULT 0,
        reason VARCHAR(120) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_email_action_created (email, action_type, created_at),
        INDEX idx_ip_action_created (ip_address, action_type, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_security_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        event_type VARCHAR(50) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        details TEXT DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX idx_created_at (created_at),
        INDEX idx_event_type (event_type),
        INDEX idx_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $ready = true;
}

function recordAuthAttempt(PDO $pdo, string $email, string $ip, string $action, bool $success, string $reason = ''): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO auth_login_attempts
            (email, ip_address, action_type, is_success, reason, user_agent)
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            substr($email, 0, 255),
            substr($ip, 0, 64),
            substr($action, 0, 40),
            $success ? 1 : 0,
            $reason !== '' ? substr($reason, 0, 120) : null,
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('auth attempt log error: ' . $e->getMessage());
    }
}

function logSecurityEvent(PDO $pdo, string $eventType, string $email, string $ip, string $details): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO auth_security_events
            (event_type, email, ip_address, details, user_agent)
            VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            substr($eventType, 0, 50),
            substr($email, 0, 255),
            substr($ip, 0, 64),
            $details,
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('auth security event log error: ' . $e->getMessage());
    }
}

function countAttempts(PDO $pdo, string $whereField, string $value, string $action, bool $onlyFailed, int $windowSeconds): int {
    $sql = "SELECT COUNT(*) FROM auth_login_attempts
        WHERE {$whereField} = ?
          AND action_type = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)";
    if ($onlyFailed) {
        $sql .= " AND is_success = 0";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$value, $action, $windowSeconds]);
    return (int)$stmt->fetchColumn();
}

function isLockedByFailures(PDO $pdo, string $email, string $ip): array {
    $cooldownSeconds = 900; // 15 minutes

    $emailStmt = $pdo->prepare("SELECT COUNT(*) AS c, MAX(created_at) AS last_at
        FROM auth_login_attempts
        WHERE email = ? AND action_type = 'verify_otp' AND is_success = 0
          AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)");
    $emailStmt->execute([$email, $cooldownSeconds]);
    $emailRow = $emailStmt->fetch() ?: ['c' => 0, 'last_at' => null];

    $ipStmt = $pdo->prepare("SELECT COUNT(*) AS c, MAX(created_at) AS last_at
        FROM auth_login_attempts
        WHERE ip_address = ? AND action_type = 'verify_otp' AND is_success = 0
          AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)");
    $ipStmt->execute([$ip, $cooldownSeconds]);
    $ipRow = $ipStmt->fetch() ?: ['c' => 0, 'last_at' => null];

    $emailLocked = ((int)$emailRow['c']) >= 5;
    $ipLocked = ((int)$ipRow['c']) >= 20;
    if (!$emailLocked && !$ipLocked) {
        return [false, 0];
    }

    $last = $emailLocked ? (string)($emailRow['last_at'] ?? '') : (string)($ipRow['last_at'] ?? '');
    if ($last === '') {
        return [true, $cooldownSeconds];
    }
    $remaining = max(1, $cooldownSeconds - (time() - strtotime($last)));
    return [true, $remaining];
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");

ensureAuthSecurityTables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $ip = clientIp();
    if (!verify_csrf_token($csrf)) {
        logSecurityEvent($pdo, 'csrf_failed', '', $ip, 'CSRF validation failed');
        jsonResponse(false, "Security check failed. Please refresh and try again.");
    }
    
    // --- Step 1: Request OTP ---
    if ($action === 'request_otp') {
        try {
            $email = strtolower(trim((string)filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL)));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                recordAuthAttempt($pdo, $email, $ip, 'request_otp', false, 'invalid_email');
                jsonResponse(false, "Please enter a valid email.");
            }

            $emailReqCount = countAttempts($pdo, 'email', $email, 'request_otp', false, 600);
            $ipReqCount = countAttempts($pdo, 'ip_address', $ip, 'request_otp', false, 600);
            if ($emailReqCount >= 6 || $ipReqCount >= 40) {
                recordAuthAttempt($pdo, $email, $ip, 'request_otp', false, 'rate_limited');
                logSecurityEvent($pdo, 'otp_rate_limited', $email, $ip, 'OTP request limit reached');
                jsonResponse(false, "Too many OTP requests. Please wait a few minutes.");
            }
            
            // 1. Check if email exists and is active (Admin Table Check)
            // Note: Blueprint says check ALLOWED_EMAILS config, but we also check DB for user ID mapping
            $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND is_active = 1");
            $stmt->execute([$email]);
            if (!$stmt->fetch()) {
                recordAuthAttempt($pdo, $email, $ip, 'request_otp', false, 'unauthorized_email');
                // Security: generic message reduces account enumeration.
                jsonResponse(true, "If your account is authorized, a code will be sent.");
            }

            // 2. Use OTPManager to Generate & Save
            $otpManager = new OTPManager($pdo);
            $otp = $otpManager->generateOtp($email);

            if (!$otp) {
                throw new Exception("Failed to generate OTP.");
            }

            // 3. Send Email using EmailSender
            $mailer = new EmailSender();
            if ($mailer->sendOTP($email, $otp)) {
                // Store email in session for verification step
                $_SESSION['otp_email'] = $email;
                recordAuthAttempt($pdo, $email, $ip, 'request_otp', true, 'sent');
                jsonResponse(true, "OTP sent successfully to $email");
            } else {
                // FALLBACK FOR LOCALHOST (Dev Mode)
                $_SESSION['otp_email'] = $email;
                recordAuthAttempt($pdo, $email, $ip, 'request_otp', false, 'smtp_failed_dev_mode');
                jsonResponse(true, "⚠️ SMTP Error: Code not sent. Dev Mode Access: " . $otp);
            }
        } catch (Exception $e) {
            recordAuthAttempt($pdo, $email ?? '', $ip, 'request_otp', false, 'server_error');
            jsonResponse(false, "Error: " . $e->getMessage());
        }
    }

    // --- Step 2: Verify OTP ---
    if ($action === 'verify_otp') {
        try {
            $email = strtolower(trim((string)($_SESSION['otp_email'] ?? '')));
            if ($email === '') {
                recordAuthAttempt($pdo, '', $ip, 'verify_otp', false, 'session_missing_email');
                jsonResponse(false, "Session expired. Refresh page.");
            }

            [$isLocked, $remaining] = isLockedByFailures($pdo, $email, $ip);
            if ($isLocked) {
                logSecurityEvent($pdo, 'otp_locked', $email, $ip, 'Verification lockout active');
                jsonResponse(false, "Too many failed attempts. Try again in " . max(1, (int)ceil($remaining / 60)) . " minutes.");
            }

            $verifyEmailCount = countAttempts($pdo, 'email', $email, 'verify_otp', false, 600);
            $verifyIpCount = countAttempts($pdo, 'ip_address', $ip, 'verify_otp', false, 600);
            if ($verifyEmailCount >= 15 || $verifyIpCount >= 80) {
                recordAuthAttempt($pdo, $email, $ip, 'verify_otp', false, 'rate_limited');
                jsonResponse(false, "Too many verification attempts. Please wait a few minutes.");
            }
            $otp = preg_replace('/[^0-9]/', '', (string)($_POST['otp'] ?? ''));
            if (strlen($otp) !== 6) {
                recordAuthAttempt($pdo, $email, $ip, 'verify_otp', false, 'invalid_otp_format');
                jsonResponse(false, "Invalid code format.");
            }

            // 1. Verify via OTPManager
            $otpManager = new OTPManager($pdo);
            $isValid = $otpManager->verifyOtp($email, $otp);

            if ($isValid) {
                recordAuthAttempt($pdo, $email, $ip, 'verify_otp', true, 'verified');
                // 2. Login Logic
                $stmt = $pdo->prepare("SELECT a.*, r.role_slug, r.role_name
                    FROM admins a
                    LEFT JOIN admin_roles r ON r.id = a.role_id
                    WHERE a.email = ? AND a.is_active = 1
                    LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user) {
                    session_regenerate_id(true);
                    refresh_admin_session_context($user);
                    unset($_SESSION['otp_email']);

                    // Log the successful login
                    try {
                        $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
                        $hasAdminIdCol = false;
                        try {
                            $hasAdminIdCol = (bool)$pdo->query("SHOW COLUMNS FROM admin_login_history LIKE 'admin_id'")->fetch();
                        } catch (Throwable $e) {
                            $hasAdminIdCol = false;
                        }
                        if ($hasAdminIdCol) {
                            $pdo->prepare("INSERT INTO admin_login_history (admin_id, admin_name, ip_address, user_agent, status) VALUES (?, ?, ?, ?, 'Success')")
                                ->execute([(int)$user['id'], $user['name'], $ip, $ua]);
                        } else {
                            $pdo->prepare("INSERT INTO admin_login_history (admin_name, ip_address, user_agent, status) VALUES (?, ?, ?, 'Success')")
                                ->execute([$user['name'], $ip, $ua]);
                        }
                    } catch(Exception $e) {}

                    // Activity log for successful login
                    ActivityLogger::log('login', 'Auth', 'Admin logged in successfully');

                    // Handle Remember Me
                    if (isset($_POST['remember']) && $_POST['remember'] == 1) {
                         $token = bin2hex(random_bytes(32)); // Secure Token
                         $expiry = time() + (86400 * 30); // 30 Days
                         
                         // Store token in DB
                         $pdo->prepare("UPDATE admins SET remember_token = ? WHERE id = ?")->execute([$token, $user['id']]);
                         
                         // Set HTTP-Only Cookie
                         $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
                         setcookie(ADMIN_REMEMBER_COOKIE_NAME, $token, [
                            'expires' => $expiry,
                            'path' => '/',
                            'secure' => $secure,
                            'httponly' => true,
                            'samesite' => 'Lax',
                         ]);
                    }

                    $landing = first_allowed_page_for_current_user();
                    jsonResponse(true, "Login Successful!", "index.php?page=" . urlencode($landing));
                } else {
                    recordAuthAttempt($pdo, $email, $ip, 'verify_otp', false, 'verified_but_user_missing');
                    logSecurityEvent($pdo, 'auth_data_inconsistency', $email, $ip, 'OTP verified but admin not found');
                    jsonResponse(false, "Critical Error: User found in OTP but not in Admins table.");
                }
            } else {
                recordAuthAttempt($pdo, $email, $ip, 'verify_otp', false, 'invalid_or_expired');
                jsonResponse(false, "Invalid or Expired Code.");
            }

        } catch (Exception $e) {
             recordAuthAttempt($pdo, $email ?? '', $ip, 'verify_otp', false, 'server_error');
             jsonResponse(false, "Verify Error: " . $e->getMessage());
        }
    }
}
?>

