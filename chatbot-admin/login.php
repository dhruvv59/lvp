<?php
require_once __DIR__ . '/config.php';
require_once dirname(__DIR__) . '/admin/classes/EmailSender.php';

$error = '';
$success = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// If already logged in, redirect
if (!empty($_SESSION['cb_admin_logged_in'])) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!cbVerifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'send_otp') {
            $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
            
            if (!$email) {
                $error = 'Please enter a valid email address.';
            } elseif (cbIsLockedOut($email, $ip)) {
                $error = 'Account temporarily locked due to multiple failed attempts. Please try again later.';
            } else {
                // Brute force check passed
                $stmt = $cbPdo->prepare("SELECT id, status, type FROM chatbot_admin_users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                
                // Always simulate success to prevent user enumeration
                $success = 'If an account exists with that email, a 6-digit code has been sent.';
                $_SESSION['pending_otp_email'] = $email;
                
                // Strict Admin Role Validation
                $allowedRoles = ['admin', 'superadmin'];
                if ($user && $user['status'] === 'active' && in_array($user['type'], $allowedRoles, true)) {
                    // Valid user -> Generate OTP
                    try {
                        $otp = (string)random_int(100000, 999999);
                        $hash = password_hash($otp, PASSWORD_BCRYPT);
                        
                        // FIX: Use PHP's date() instead of MySQL NOW() to avoid timezone mismatch
                        $expiresAt = date('Y-m-d H:i:s', time() + (5 * 60)); // 5 minutes from now
                        
                        $cbPdo->prepare("UPDATE chatbot_admin_users SET otp_hash = ?, otp_expires_at = ?, failed_otp_attempts = 0 WHERE id = ?")
                              ->execute([$hash, $expiresAt, $user['id']]);
                        
                        $emailSender = new EmailSender();
                        $emailSender->sendOTP($email, $otp);
                        
                        cbClearAttempts($email, $ip); // clear IP blocks on successful OTP send
                    } catch (Exception $e) {
                        $error = 'Failed to generate secure OTP.';
                    }
                } else {
                    // Invalid user -> record failed attempt silently
                    cbRecordFailedAttempt($email, $ip);
                }
            }
        } elseif ($action === 'verify_otp') {
            $email = $_SESSION['pending_otp_email'] ?? '';
            $otp = trim($_POST['otp'] ?? '');
            
            if (!$email || !$otp || strlen($otp) !== 6) {
                $error = 'Invalid OTP code format.';
            } elseif (cbIsLockedOut($email, $ip)) {
                $error = 'Account temporarily locked due to multiple failed attempts. Please try again later.';
            } else {
                // Require strict role check during verification
                $stmt = $cbPdo->prepare("SELECT * FROM chatbot_admin_users WHERE email = ? AND status = 'active' AND type IN ('admin', 'superadmin') LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                
                if (!$user) {
                    cbRecordFailedAttempt($email, $ip);
                    $error = 'Invalid credentials.';
                } else {
                    // Check OTP attempts
                    $attempts = (int)$user['failed_otp_attempts'];
                    if ($attempts >= 3) {
                        // Max attempts reached, destroy pending session
                        unset($_SESSION['pending_otp_email']);
                        $cbPdo->prepare("UPDATE chatbot_admin_users SET otp_hash = NULL WHERE id = ?")->execute([$user['id']]);
                        $error = 'Too many failed OTP attempts. Please request a new code.';
                    } else {
                        // Check expiry
                        $expires = strtotime($user['otp_expires_at']);
                        if (time() > $expires) {
                            $error = 'OTP has expired. Please request a new one.';
                        } else {
                            // Verify Hash
                            if (password_verify($otp, $user['otp_hash'])) {
                                // Success
                                $cbPdo->prepare("UPDATE chatbot_admin_users SET otp_hash = NULL, otp_expires_at = NULL, failed_otp_attempts = 0, last_login = NOW() WHERE id = ?")
                                      ->execute([$user['id']]);
                                
                                cbClearAttempts($email, $ip);
                                unset($_SESSION['pending_otp_email']);
                                
                                session_regenerate_id(true); // Prevent session fixation
                                cbRefreshSession($user);
                                
                                header("Location: index.php");
                                exit;
                            } else {
                                // Failed OTP
                                $attempts++;
                                $cbPdo->prepare("UPDATE chatbot_admin_users SET failed_otp_attempts = ? WHERE id = ?")->execute([$attempts, $user['id']]);
                                cbRecordFailedAttempt($email, $ip);
                                $error = 'Invalid credentials.';
                                $success = 'If an account exists with that email, a 6-digit code has been sent.'; // keep form in OTP mode
                            }
                        }
                    }
                }
            }
        }
    }
}

$timeout = !empty($_GET['timeout']);
$showOtpForm = !empty($_SESSION['pending_otp_email']) && $success !== '';
if ($error !== '' && !empty($_SESSION['pending_otp_email'])) {
    $showOtpForm = true; // Keep showing OTP form if there was an error verifying it
}
// If user clicked "Start Over"
if (isset($_GET['reset'])) {
    unset($_SESSION['pending_otp_email']);
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chatbot Admin — LVP Renewables</title>
    <meta name="robots" content="noindex, nofollow">
    <!-- Security Headers -->
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data: https:;">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --teal: #ec5e2a;
            --teal-dark: #d9501d;
            --teal-light: #ffedd5;
            --navy: #1e2a3a;
            --navy2: #243447;
            --orange: #f59e0b;
            --bg: #f0f7f6;
            --white: #ffffff;
            --text: #1f2937;
            --muted: #6b7280;
            --border: #e5e7eb;
            --error: #ef4444;
            --error-bg: #fef2f2;
            --success-bg: #f0fdf4;
            --success: #10b981;
            --radius: 12px;
            --shadow: 0 20px 60px rgba(0,0,0,0.12);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        /* Animated background blobs */
        body::before {
            content: '';
            position: fixed;
            width: 600px; height: 600px;
            background: radial-gradient(circle, rgba(236,94,42,0.15) 0%, transparent 70%);
            top: -200px; left: -200px;
            border-radius: 50%;
            animation: blob1 8s ease-in-out infinite alternate;
        }
        body::after {
            content: '';
            position: fixed;
            width: 500px; height: 500px;
            background: radial-gradient(circle, rgba(245,158,11,0.1) 0%, transparent 70%);
            bottom: -150px; right: -150px;
            border-radius: 50%;
            animation: blob2 10s ease-in-out infinite alternate;
        }
        @keyframes blob1 { from { transform: translate(0,0) scale(1); } to { transform: translate(60px,40px) scale(1.1); } }
        @keyframes blob2 { from { transform: translate(0,0) scale(1); } to { transform: translate(-40px,-60px) scale(1.15); } }

        .login-wrapper {
            display: flex;
            width: 900px;
            max-width: 95vw;
            background: var(--white);
            border-radius: 24px;
            box-shadow: var(--shadow);
            overflow: hidden;
            position: relative;
            z-index: 1;
            animation: slideUp 0.5s ease both;
        }
        @keyframes slideUp { from { opacity:0; transform:translateY(30px); } to { opacity:1; transform:translateY(0); } }

        /* Left panel */
        .login-brand {
            flex: 1;
            background: linear-gradient(145deg, var(--navy) 0%, var(--navy2) 50%, #1a3a5c 100%);
            padding: 48px 40px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        .login-brand::before {
            content: '';
            position: absolute;
            width: 300px; height: 300px;
            background: rgba(236,94,42,0.1);
            border-radius: 50%;
            top: -80px; right: -80px;
        }
        .login-brand::after {
            content: '';
            position: absolute;
            width: 200px; height: 200px;
            background: rgba(245,158,11,0.08);
            border-radius: 50%;
            bottom: -60px; left: -60px;
        }
        .brand-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            z-index: 1;
        }
        .brand-icon {
            width: 48px; height: 48px;
            background: var(--teal);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: white;
            box-shadow: 0 4px 15px rgba(236,94,42,0.4);
        }
        .brand-name { color: white; font-size: 1.3rem; font-weight: 700; line-height: 1.2; }
        .brand-name span { color: var(--teal); }
        .brand-tagline { color: rgba(255,255,255,0.5); font-size: 0.75rem; font-weight: 400; }

        .brand-features {
            list-style: none;
            position: relative;
            z-index: 1;
        }
        .brand-features li {
            display: flex;
            align-items: center;
            gap: 12px;
            color: rgba(255,255,255,0.8);
            font-size: 0.875rem;
            padding: 10px 0;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        .brand-features li:last-child { border: none; }
        .brand-features li i {
            width: 32px; height: 32px;
            background: rgba(236,94,42,0.15);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--teal);
            font-size: 14px;
            flex-shrink: 0;
        }

        .brand-footer {
            color: rgba(255,255,255,0.3);
            font-size: 0.75rem;
            position: relative;
            z-index: 1;
        }

        /* Right panel */
        .login-form-panel {
            width: 420px;
            flex-shrink: 0;
            padding: 48px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading { margin-bottom: 32px; }
        .form-heading h1 {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--text);
            margin-bottom: 6px;
        }
        .form-heading p { color: var(--muted); font-size: 0.9rem; }

        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.875rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 500;
            line-height: 1.4;
        }
        .alert-error { background: var(--error-bg); color: var(--error); border: 1px solid #fecaca; }
        .alert-warning { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .alert-success { background: var(--success-bg); color: #065f46; border: 1px solid #a7f3d0; }

        .form-group { margin-bottom: 20px; }
        .form-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 8px;
        }
        .input-wrap {
            position: relative;
        }
        .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
            font-size: 14px;
            pointer-events: none;
        }
        .form-input {
            width: 100%;
            padding: 12px 14px 12px 40px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-family: 'Inter', sans-serif;
            font-size: 0.9rem;
            color: var(--text);
            background: #fafafa;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
            outline: none;
        }
        .form-input:focus {
            border-color: var(--teal);
            background: white;
            box-shadow: 0 0 0 3px rgba(236,94,42,0.12);
        }
        
        .otp-input {
            padding-left: 14px;
            text-align: center;
            font-size: 1.5rem;
            letter-spacing: 0.5rem;
            font-weight: 700;
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--teal);
            color: white;
            border: none;
            border-radius: 10px;
            font-family: 'Inter', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s, box-shadow 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(236,94,42,0.3);
        }
        .btn-login:hover { background: var(--teal-dark); box-shadow: 0 6px 20px rgba(236,94,42,0.4); }
        .btn-login:active { transform: scale(0.98); }
        .btn-login .spinner { display: none; width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.4); border-top-color: white; border-radius: 50%; animation: spin 0.6s linear infinite; }
        .btn-login.loading .spinner { display: block; }
        .btn-login.loading .btn-text { display: none; }
        @keyframes spin { to { transform: rotate(360deg); } }

        .login-divider {
            text-align: center;
            color: var(--muted);
            font-size: 0.8rem;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid var(--border);
        }
        
        .start-over {
            text-align: center;
            margin-top: 15px;
        }
        .start-over a {
            color: var(--muted);
            font-size: 0.85rem;
            text-decoration: none;
        }
        .start-over a:hover {
            color: var(--teal);
            text-decoration: underline;
        }

        @media (max-width: 720px) {
            .login-brand { display: none; }
            .login-form-panel { width: 100%; }
        }
    </style>
</head>
<body>
<div class="login-wrapper">
    <!-- Brand Panel -->
    <div class="login-brand">
        <div class="brand-logo" style="flex-direction: column; align-items: flex-start; gap: 24px;">
            <div style="background: white; padding: 12px 20px; border-radius: 12px; display: inline-block;">
                <img src="../assets/images/lvp_logo.png" alt="LVP Renewables" style="height: 48px; object-fit: contain;">
            </div>
        </div>

        <div class="brand-slogan" style="color: rgba(255,255,255,0.85); font-size: 1.2rem; font-weight: 300; line-height: 1.6; position: relative; z-index: 1;">
            Smart automation and seamless lead management for your LVP Renewables business.
        </div>

        <div class="brand-footer">© 2026 LVP Renewables.</div>
    </div>

    <!-- Form Panel -->
    <div class="login-form-panel">
        
        <?php if ($showOtpForm): ?>
            <!-- OTP Form -->
            <div class="form-heading">
                <h1>Enter Code</h1>
                <p>We've sent a 6-digit code to your email.</p>
            </div>

            <?php if ($success !== '' && $error === ''): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(cbCsrfToken()) ?>">
                <input type="hidden" name="action" value="verify_otp">

                <div class="form-group">
                    <label class="form-label" for="otp">6-Digit Code</label>
                    <div class="input-wrap">
                        <input type="text" name="otp" id="otp" class="form-input otp-input"
                               placeholder="------" maxlength="6" pattern="\d{6}" 
                               title="Please enter a 6-digit number" required autofocus autocomplete="one-time-code">
                    </div>
                </div>

                <button type="submit" class="btn-login" id="loginBtn">
                    <div class="spinner"></div>
                    <span class="btn-text"><i class="fa-solid fa-check"></i> Verify & Sign In</span>
                </button>
                
                <div class="start-over">
                    <a href="login.php?reset=1">Try a different email</a>
                </div>
            </form>
            
        <?php else: ?>
            <!-- Email Form -->
            <div class="form-heading">
                <h1>Welcome back 👋</h1>
                <p>Sign in to your secure account</p>
            </div>

            <?php if ($timeout): ?>
                <div class="alert alert-warning"><i class="fa-solid fa-clock"></i> Your session expired. Please log in again.</div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(cbCsrfToken()) ?>">
                <input type="hidden" name="action" value="send_otp">

                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <div class="input-wrap">
                        <span class="input-icon"><i class="fa-solid fa-envelope"></i></span>
                        <input type="email" name="email" id="email" class="form-input"
                               placeholder="Enter Your Mail"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                               required autofocus autocomplete="email">
                    </div>
                </div>

                <button type="submit" class="btn-login" id="loginBtn">
                    <div class="spinner"></div>
                    <span class="btn-text"><i class="fa-solid fa-paper-plane"></i> Send Login Code</span>
                </button>
            </form>
            
            <!-- <div class="login-divider">
                Passwordless secure authentication enabled.
            </div> -->
        <?php endif; ?>
        
    </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', function() {
    const btn = document.getElementById('loginBtn');
    btn.classList.add('loading');
    btn.disabled = true;
});
</script>
</body>
</html>
