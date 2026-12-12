<?php
require_once __DIR__ . '/config.php';
if (!empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_id'])) {
    header("Location: index.php?page=" . urlencode(first_allowed_page_for_current_user()));
    exit;
}
$loginCsrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Login - LVP Admin</title>
    <meta name="robots" content="noindex, nofollow">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root {
            --primary-color: #ec5e2a; 
            --primary-hover: #d94e1e;
            --bg-color: #f3f4f6;
            --card-bg: #ffffff;
            --text-main: #1f2937;
            --text-muted: #6b7280;
            --border-radius: 16px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-card {
            background: var(--card-bg);
            width: 100%;
            max-width: 420px;
            padding: 3rem 2.5rem;
            border-radius: var(--border-radius);
            box-shadow: 0 10px 40px rgba(0,0,0,0.08);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .brand-logo {
            height: 60px;
            margin-bottom: 2rem;
        }

        h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 0.5rem;
        }

        p.subtitle {
            font-size: 0.95rem;
            color: var(--text-muted);
            margin-bottom: 2rem;
        }

        .form-group {
            text-align: left;
            margin-bottom: 1.5rem;
        }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-main);
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }

        .form-control {
            width: 100%;
            padding: 1rem 1rem 1rem 2.8rem; /* Space for icon */
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 1rem;
            font-family: inherit;
            transition: all 0.2s;
            outline: none;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(236, 94, 42, 0.1);
        }

        /* OTP Specific Input Style */
        .otp-input {
            text-align: center;
            letter-spacing: 0.5em;
            font-size: 1.25rem;
            font-weight: 600;
            padding-left: 1rem !important; /* Reset padding */
        }

        .btn-submit {
            width: 100%;
            padding: 1rem;
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
        }

        .btn-submit:hover {
            background: var(--primary-hover);
        }

        .btn-submit:active {
            transform: scale(0.98);
        }

        .btn-submit:disabled {
            background: #cbd5e1;
            cursor: not-allowed;
        }

        .step-container {
            display: none;
            animation: fadeIn 0.4s ease-out;
        }

        .step-container.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .back-link {
            margin-top: 1.5rem;
            display: inline-block;
            color: var(--text-muted);
            font-size: 0.9rem;
            cursor: pointer;
            text-decoration: none;
        }
        .back-link:hover { color: var(--primary-color); }

        #alert-box {
            margin-top: 1rem;
            font-size: 0.9rem;
            font-weight: 500;
            min-height: 20px;
        }
    </style>
</head>
<body>

    <div class="login-card">
        <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777529634/LVP/img-lvp_logo.png" alt="LVP Admin" class="brand-logo">

        <!-- STEP 1: Email -->
        <div id="step-1" class="step-container active">
            <h2>Welcome Back</h2>
            <p class="subtitle">Enter your admin email to receive a login code.</p>

            <form id="emailForm">
                <input type="hidden" id="login_csrf_token" value="<?= htmlspecialchars($loginCsrf) ?>">
                <div class="form-group">
                    <label>Email Address</label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-envelope"></i>
                        <input type="email" id="email" class="form-control" placeholder="name@lvprenewables.ie" required>
                    </div>
                </div>
                <button type="submit" class="btn-submit" id="btn-otp">Send Secure Code</button>
            </form>
        </div>

        <!-- STEP 2: OTP -->
        <div id="step-2" class="step-container">
            <h2>Verification</h2>
            <p class="subtitle">We sent a 6-digit code to <br><strong id="display-email" style="color:var(--primary-color)"></strong></p>

            <form id="otpForm">
                <div class="form-group">
                    <label>Enter 6-Digit Code</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-shield-halved"></i>
                        <input type="text" id="otp" class="form-control otp-input" placeholder="000000" maxlength="6" inputmode="numeric" required>
                    </div>
                </div>
                
                <!-- Remember Me Checkbox -->
                <div style="text-align: left; margin-bottom: 20px; display: flex; align-items: center; gap: 8px;">
                    <input type="checkbox" id="remember" style="width: 16px; height: 16px; cursor: pointer;">
                    <label for="remember" style="margin: 0; cursor: pointer; color: var(--text-muted); font-weight: 500;">Keep me logged in for 30 days</label>
                </div>

                <button type="submit" class="btn-submit" id="btn-verify">Verify & Login</button>
            </form>
            
            <a onclick="goBack()" class="back-link"><i class="fa-solid fa-arrow-left"></i> Change Email</a>
        </div>

        <div id="alert-box"></div>
    </div>

    <script>
        // API Endpoint
        const API_URL = 'api/auth.php';
        const alertBox = document.getElementById('alert-box');
        const step1 = document.getElementById('step-1');
        const step2 = document.getElementById('step-2');
        const emailForm = document.getElementById('emailForm');
        const otpForm = document.getElementById('otpForm');
        const emailInput = document.getElementById('email');
        const otpInput = document.getElementById('otp');
        const rememberInput = document.getElementById('remember');
        const loginCsrfInput = document.getElementById('login_csrf_token');
        const displayEmail = document.getElementById('display-email');
        const otpButton = document.getElementById('btn-otp');
        const verifyButton = document.getElementById('btn-verify');

        function showAlert(msg, type) {
            alertBox.textContent = msg || '';
            alertBox.style.color = type === 'error' ? '#ef4444' : '#10b981';
        }

        async function postAuth(payload, timeoutMs = 18000) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), timeoutMs);
            const body = new URLSearchParams(payload).toString();

            try {
                const response = await fetch(API_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                    body
                });
                clearTimeout(timer);

                const raw = await response.text();
                let data = null;
                try {
                    data = JSON.parse(raw);
                } catch (err) {
                    throw new Error('Unexpected server response.');
                }
                return data;
            } catch (err) {
                clearTimeout(timer);
                if (err.name === 'AbortError') {
                    throw new Error('Request timed out. Mail server is taking too long to respond. Please try again.');
                }
                throw err;
            }
        }

        // Handle Step 1: Send OTP
        emailForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const email = emailInput.value.trim();
            if (!email) {
                showAlert('Please enter your email address.', 'error');
                return;
            }

            otpButton.disabled = true;
            otpButton.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Sending...';
            showAlert('');

            try {
                const res = await postAuth({
                    action: 'request_otp',
                    email: email,
                    csrf_token: loginCsrfInput.value
                });
                otpButton.disabled = false;
                otpButton.textContent = 'Send Secure Code';

                if (res && res.success) {
                    displayEmail.textContent = email;
                    step1.classList.remove('active');
                    step2.classList.add('active');
                    otpInput.focus();
                    return;
                }
                showAlert((res && res.message) ? res.message : 'Unable to send OTP.', 'error');
            } catch (error) {
                otpButton.disabled = false;
                otpButton.textContent = 'Send Secure Code';
                showAlert(error.message || 'Server error. Please check connection.', 'error');
            }
        });

        // Handle Step 2: Verify OTP
        otpForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const otp = otpInput.value.trim();
            const remember = rememberInput.checked ? '1' : '0';
            if (!otp) {
                showAlert('Please enter the OTP code.', 'error');
                return;
            }

            verifyButton.disabled = true;
            verifyButton.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Verifying...';

            try {
                const res = await postAuth({
                    action: 'verify_otp',
                    otp: otp,
                    remember: remember,
                    csrf_token: loginCsrfInput.value
                });

                if (res && res.success) {
                    verifyButton.textContent = 'Success!';
                    showAlert(res.message || 'Login successful.', 'success');
                    window.location.href = res.redirect || 'index.php';
                    return;
                }

                verifyButton.disabled = false;
                verifyButton.textContent = 'Verify & Login';
                showAlert((res && res.message) ? res.message : 'Unable to verify OTP.', 'error');
            } catch (error) {
                verifyButton.disabled = false;
                verifyButton.textContent = 'Verify & Login';
                showAlert(error.message || 'Server error. Please check connection.', 'error');
            }
        });

        function goBack() {
            step2.classList.remove('active');
            step1.classList.add('active');
            showAlert('');
        }
    </script>
</body>
</html>

