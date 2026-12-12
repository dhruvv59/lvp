<?php
date_default_timezone_set('Europe/Dublin');

// ─── Security Headers & SEO ────────────────────────────────────────────────────────
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data: https:;");
header("X-Robots-Tag: noindex, nofollow, noarchive, nosnippet");

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
if ($isHttps) {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
}

// ─── Session ────────────────────────────────────────────────────────────────
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

// ─── Environment Detection ───────────────────────────────────────────────────
$host           = $_SERVER['HTTP_HOST'] ?? 'localhost';
$normalizedHost = strtolower(trim(explode(':', $host)[0] ?? 'localhost'));
$isLocalHost    = in_array($normalizedHost, ['localhost', '127.0.0.1', '::1'], true)
    || preg_match('/(\\.local|\\.test)$/', $normalizedHost) === 1;

if (!defined('CB_IS_LOCAL')) define('CB_IS_LOCAL', $isLocalHost);

// ─── Microsoft Graph Email Config ───────────────────────────────────────────
if (!defined('TENANT_ID')) define('TENANT_ID', 'YOUR_AZURE_TENANT_ID');
if (!defined('CLIENT_ID')) define('CLIENT_ID', 'YOUR_AZURE_CLIENT_ID');
if (!defined('CLIENT_SECRET')) define('CLIENT_SECRET', 'YOUR_AZURE_CLIENT_SECRET');
if (!defined('FROM_EMAIL')) define('FROM_EMAIL', 'info@lvprenewables.ie');
if (!defined('SEND_OTP_ON_LOCAL')) define('SEND_OTP_ON_LOCAL', true);

// ─── Database Config ─────────────────────────────────────────────────────────
if (CB_IS_LOCAL) {
    define('CB_DB_HOST', 'localhost');
    define('CB_DB_USER', 'root');
    define('CB_DB_PASS', '');
    define('CB_DB_NAME', 'lvpsolar');
    define('CB_SITE_URL', '/mb/');
} else {
    define('CB_DB_HOST', 'localhost');
    define('CB_DB_USER', 'YOUR_PROD_DB_USER_OR_NAME');
    define('CB_DB_PASS', 'YOUR_PROD_DB_PASSWORD');
    define('CB_DB_NAME', 'YOUR_PROD_DB_USER_OR_NAME');
    define('CB_SITE_URL', '/');
}

define('CB_BASE_URL', CB_SITE_URL . 'chatbot-admin/');
define('CB_IDLE_TIMEOUT', 3600);

// ─── Database Connection ──────────────────────────────────────────────────────
try {
    $cbPdo = new PDO(
        "mysql:host=" . CB_DB_HOST . ";dbname=" . CB_DB_NAME . ";charset=utf8mb4",
        CB_DB_USER, CB_DB_PASS
    );
    $cbPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cbPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("DB Connection Failed: " . $e->getMessage());
}

// ─── Schema Migrations ────────────────────────────────────────────────────────
function cbEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;

    // chatbot_admin_users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_admin_users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        type VARCHAR(20) DEFAULT 'admin',
        status VARCHAR(20) DEFAULT 'active',
        remember_token VARCHAR(100) DEFAULT NULL,
        last_login DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Seed default admin if table is empty
    $count = (int)$pdo->query("SELECT COUNT(*) FROM chatbot_admin_users")->fetchColumn();
    if ($count === 0) {
        $hash = password_hash('CHANGE_ME_DEFAULT_PASSWORD', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO chatbot_admin_users (name, email, password_hash, type, status) VALUES (?, ?, ?, ?, ?)")
            ->execute(['Admin', 'ahirdhruv5050@gmail.com', $hash, 'admin', 'active']);
    }

    // Extend users table for OTP
    try {
        $pdo->exec("ALTER TABLE chatbot_admin_users ADD COLUMN otp_hash VARCHAR(255) DEFAULT NULL");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE chatbot_admin_users ADD COLUMN otp_expires_at DATETIME DEFAULT NULL");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE chatbot_admin_users ADD COLUMN failed_otp_attempts INT DEFAULT 0");
    } catch (PDOException $e) {}

    // Auto-convert any existing 'member' to 'admin' as requested by user
    try {
        $pdo->exec("UPDATE chatbot_admin_users SET type = 'admin' WHERE type = 'member'");
    } catch (PDOException $e) {}

    // Track login attempts for brute-force protection
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_login_attempts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        email VARCHAR(255) NOT NULL,
        attempts INT DEFAULT 1,
        last_attempt DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        locked_until DATETIME DEFAULT NULL,
        INDEX idx_ip_email (ip_address, email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Extend chatbot_leads table
    $cols = [
        'street'               => "ADD COLUMN street VARCHAR(500) DEFAULT NULL",
        'eircode'              => "ADD COLUMN eircode VARCHAR(50) DEFAULT NULL",
        'db_status'            => "ADD COLUMN db_status VARCHAR(20) DEFAULT 'pending'",
        'email_status'         => "ADD COLUMN email_status VARCHAR(20) DEFAULT 'skipped'",
        'api_status'           => "ADD COLUMN api_status VARCHAR(20) DEFAULT 'skipped'",
        'status'               => "ADD COLUMN status VARCHAR(20) DEFAULT 'open' COMMENT 'open|closed'",
        'stage'                => "ADD COLUMN stage VARCHAR(50) DEFAULT 'New Enquiries'",
        'assigned_to'          => "ADD COLUMN assigned_to VARCHAR(100) DEFAULT NULL",
        'deal_value'           => "ADD COLUMN deal_value DECIMAL(10,2) DEFAULT 0.00",
        'estimated_close_date' => "ADD COLUMN estimated_close_date DATE DEFAULT NULL",
        'company_name'         => "ADD COLUMN company_name VARCHAR(255) DEFAULT NULL",
        'enquiry_source'       => "ADD COLUMN enquiry_source VARCHAR(100) DEFAULT NULL",
        'is_read'              => "ADD COLUMN is_read TINYINT(1) DEFAULT 0",
        'is_starred'           => "ADD COLUMN is_starred TINYINT(1) DEFAULT 0",
        'pipeline_id'          => "ADD COLUMN pipeline_id INT DEFAULT 1",
        'conversation_log'     => "ADD COLUMN conversation_log LONGTEXT DEFAULT NULL COMMENT 'JSON array of chat steps'",
        'lost_reason'          => "ADD COLUMN lost_reason VARCHAR(255) DEFAULT NULL",
        'created_at'           => "ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP",
        'updated_at'           => "ADD COLUMN updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
    ];

    $tableExists = $pdo->query("SHOW TABLES LIKE 'chatbot_leads'")->fetchColumn();
    if ($tableExists) {
        foreach ($cols as $col => $fragment) {
            try {
                $has = $pdo->query("SHOW COLUMNS FROM chatbot_leads LIKE " . $pdo->quote($col))->fetch();
                if (!$has) $pdo->exec("ALTER TABLE chatbot_leads {$fragment}");
            } catch (Throwable $e) {
                error_log("chatbot_leads schema [{$col}]: " . $e->getMessage());
            }
        }
        // Set created_at from submitted_at for existing rows
        try {
            $pdo->exec("UPDATE chatbot_leads SET created_at = submitted_at WHERE created_at IS NULL AND submitted_at IS NOT NULL");
        } catch (Throwable $e) {}
    } else {
        // Create chatbot_leads from scratch if missing
        $pdo->exec("CREATE TABLE chatbot_leads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255),
            email VARCHAR(255),
            phone VARCHAR(50),
            message TEXT,
            street VARCHAR(500),
            eircode VARCHAR(50),
            interest VARCHAR(255),
            power_usage VARCHAR(100),
            timeline VARCHAR(100),
            referral_source VARCHAR(255),
            path_taken VARCHAR(100),
            db_status VARCHAR(20) DEFAULT 'pending',
            email_status VARCHAR(20) DEFAULT 'skipped',
            api_status VARCHAR(20) DEFAULT 'skipped',
            status VARCHAR(20) DEFAULT 'open',
            stage VARCHAR(50) DEFAULT 'New Enquiries',
            assigned_to VARCHAR(100) DEFAULT NULL,
            deal_value DECIMAL(10,2) DEFAULT 0.00,
            estimated_close_date DATE DEFAULT NULL,
            company_name VARCHAR(255) DEFAULT NULL,
            enquiry_source VARCHAR(100) DEFAULT NULL,
            is_read TINYINT(1) DEFAULT 0,
            is_starred TINYINT(1) DEFAULT 0,
            pipeline_id INT DEFAULT 1,
            conversation_log LONGTEXT DEFAULT NULL,
            lost_reason VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // lead notes
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lead_notes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NOT NULL,
        author_id INT UNSIGNED NOT NULL,
        author_name VARCHAR(255) DEFAULT 'Admin',
        note_text TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lead (lead_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // lead tasks
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lead_tasks (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id INT DEFAULT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        due_date DATETIME DEFAULT NULL,
        assigned_to_id INT UNSIGNED DEFAULT NULL,
        assigned_to_name VARCHAR(255) DEFAULT NULL,
        status VARCHAR(20) DEFAULT 'open',
        priority VARCHAR(20) DEFAULT 'normal',
        created_by INT UNSIGNED DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lead (lead_id),
        INDEX idx_status (status),
        INDEX idx_due (due_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // lead activity log
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lead_activity (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NOT NULL,
        action_type VARCHAR(100),
        description TEXT,
        performed_by VARCHAR(255) DEFAULT 'System',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lead (lead_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // reply templates
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_reply_templates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255),
        body TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // lost reasons
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lost_reasons (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Seed default lost reasons
    $lrCount = (int)$pdo->query("SELECT COUNT(*) FROM chatbot_lost_reasons")->fetchColumn();
    if ($lrCount === 0) {
        $reasons = ['Went with competitor', 'Became stale', 'No authority', 'Price too high', 'Wrong time', 'No reply'];
        $ins = $pdo->prepare("INSERT INTO chatbot_lost_reasons (name) VALUES (?)");
        foreach ($reasons as $r) $ins->execute([$r]);
    }

    // enquiry sources
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_enquiry_sources (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Seed default sources
    $esCount = (int)$pdo->query("SELECT COUNT(*) FROM chatbot_enquiry_sources")->fetchColumn();
    if ($esCount === 0) {
        $sources = ['Direct', 'Organic Search', 'Organic Social', 'Paid Search', 'Paid Social', 'Referral', 'Unknown'];
        $ins = $pdo->prepare("INSERT INTO chatbot_enquiry_sources (name) VALUES (?)");
        foreach ($sources as $s) $ins->execute([$s]);
    }

    // chatbot settings
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value LONGTEXT,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // products
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        price DECIMAL(10,2) DEFAULT 0.00,
        frequency VARCHAR(50) DEFAULT 'one-time',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // lead products
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lead_products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NOT NULL,
        product_id INT UNSIGNED NOT NULL,
        quantity INT DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lead (lead_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // extra info fields
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_extra_fields (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        field_name VARCHAR(255) NOT NULL,
        field_type VARCHAR(50) DEFAULT 'text',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // lead extra info values
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_lead_extra_info (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NOT NULL,
        field_id INT UNSIGNED NOT NULL,
        field_value TEXT,
        INDEX idx_lead (lead_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // file library
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_files (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        file_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        file_size INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $done = true;
}

cbEnsureSchema($cbPdo);

// ─── Auth Helpers ─────────────────────────────────────────────────────────────
function cbCheckLogin(): void
{
    if (!empty($_SESSION['cb_admin_logged_in']) && !empty($_SESSION['cb_admin_id'])) {
        // Enforce role authorization mid-session
        $type = $_SESSION['cb_admin_type'] ?? '';
        if (!in_array($type, ['admin', 'superadmin'], true)) {
            cbClearSession();
            header("Location: " . CB_BASE_URL . "login.php");
            exit;
        }

        $now = time();
        $last = (int)($_SESSION['cb_last_activity'] ?? $now);
        if (($now - $last) > CB_IDLE_TIMEOUT) {
            cbClearSession();
            header("Location: " . CB_BASE_URL . "login.php?timeout=1");
            exit;
        }
        $_SESSION['cb_last_activity'] = $now;
        return;
    }

    // Remember token
    global $cbPdo;
    $token = (string)($_COOKIE['cb_admin_remember'] ?? '');
    if ($token !== '') {
        $stmt = $cbPdo->prepare("SELECT * FROM chatbot_admin_users WHERE remember_token = ? AND status = 'active' AND type IN ('admin', 'superadmin') LIMIT 1");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        if ($user) {
            cbRefreshSession($user);
            return;
        }
    }

    if (cbIsXhr()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'auth_required']);
        exit;
    }
    header("Location: " . CB_BASE_URL . "login.php");
    exit;
}

function cbRefreshSession(array $user): void
{
    $_SESSION['cb_admin_logged_in'] = true;
    $_SESSION['cb_admin_id']        = (int)$user['id'];
    $_SESSION['cb_admin_name']      = (string)($user['name'] ?? 'Admin');
    $_SESSION['cb_admin_email']     = (string)($user['email'] ?? '');
    $_SESSION['cb_admin_type']      = (string)($user['type'] ?? 'admin');
    $_SESSION['cb_login_time']      = $_SESSION['cb_login_time'] ?? time();
    $_SESSION['cb_last_activity']   = time();
}

function cbClearSession(): void
{
    $keys = ['cb_admin_logged_in','cb_admin_id','cb_admin_name','cb_admin_email','cb_admin_type','cb_login_time','cb_last_activity','pending_otp_email'];
    foreach ($keys as $k) unset($_SESSION[$k]);
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('cb_admin_remember', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
    session_destroy();
}

// ─── Brute Force Helpers ──────────────────────────────────────────────────────
function cbIsLockedOut(string $email, string $ip): bool {
    global $cbPdo;
    $stmt = $cbPdo->prepare("SELECT locked_until FROM chatbot_login_attempts WHERE email = ? AND ip_address = ? AND locked_until > NOW()");
    $stmt->execute([$email, $ip]);
    return (bool)$stmt->fetch();
}

function cbRecordFailedAttempt(string $email, string $ip): void {
    global $cbPdo;
    $stmt = $cbPdo->prepare("SELECT attempts FROM chatbot_login_attempts WHERE email = ? AND ip_address = ?");
    $stmt->execute([$email, $ip]);
    $row = $stmt->fetch();
    if ($row) {
        $attempts = $row['attempts'] + 1;
        if ($attempts >= 5) {
            $cbPdo->prepare("UPDATE chatbot_login_attempts SET attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE email = ? AND ip_address = ?")
                  ->execute([$attempts, $email, $ip]);
        } else {
            $cbPdo->prepare("UPDATE chatbot_login_attempts SET attempts = ?, locked_until = NULL WHERE email = ? AND ip_address = ?")
                  ->execute([$attempts, $email, $ip]);
        }
    } else {
        $cbPdo->prepare("INSERT INTO chatbot_login_attempts (email, ip_address, attempts) VALUES (?, ?, 1)")
              ->execute([$email, $ip]);
    }
}

function cbClearAttempts(string $email, string $ip): void {
    global $cbPdo;
    $cbPdo->prepare("DELETE FROM chatbot_login_attempts WHERE email = ? AND ip_address = ?")->execute([$email, $ip]);
}

function cbIsXhr(): bool
{
    return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function cbCurrentUser(): array
{
    return [
        'id'    => (int)($_SESSION['cb_admin_id'] ?? 0),
        'name'  => (string)($_SESSION['cb_admin_name'] ?? 'Admin'),
        'email' => (string)($_SESSION['cb_admin_email'] ?? ''),
        'type'  => (string)($_SESSION['cb_admin_type'] ?? 'admin'),
    ];
}

function cbCsrfToken(): string
{
    if (empty($_SESSION['cb_csrf_token'])) {
        $_SESSION['cb_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cb_csrf_token'];
}

function cbVerifyCsrf(?string $token): bool
{
    if (empty($_SESSION['cb_csrf_token']) || !is_string($token) || $token === '') return false;
    return hash_equals($_SESSION['cb_csrf_token'], $token);
}

function cbLogActivity(PDO $pdo, int $leadId, string $type, string $desc, string $by = ''): void
{
    if ($by === '') $by = $_SESSION['cb_admin_name'] ?? 'System';
    try {
        $pdo->prepare("INSERT INTO chatbot_lead_activity (lead_id, action_type, description, performed_by) VALUES (?,?,?,?)")
            ->execute([$leadId, $type, $desc, $by]);
    } catch (Throwable $e) {}
}
