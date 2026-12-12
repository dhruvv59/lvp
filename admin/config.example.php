<?php
global $dbgT; $dbgT = microtime(true); function dbgL($l) { global $dbgT; error_log('DBG '.$l.': '.(microtime(true)-$dbgT)); $dbgT = microtime(true); }


date_default_timezone_set('Europe/Dublin');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

// Capture UTM parameters & Referrer in Session for lead source tracking
if (session_status() === PHP_SESSION_ACTIVE) {
    if (empty($_SESSION['initial_referrer']) && !empty($_SERVER['HTTP_REFERER'])) {
        $refHost = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
        $currHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if ($refHost && strtolower($refHost) !== strtolower($currHost)) {
            $_SESSION['initial_referrer'] = substr(trim($_SERVER['HTTP_REFERER']), 0, 255);
        }
    }
    if (empty($_SESSION['initial_landing_page'])) {
        $rawUri = trim($_SERVER['REQUEST_URI'] ?? '/');
        // Skip background/API requests — global-scripts.php, track.php, submit-form.php, admin, API calls
        $isBackgroundRequest = (
            strpos($rawUri, '/global-scripts') !== false ||
            strpos($rawUri, '/track.php') !== false ||
            strpos($rawUri, '/submit-form') !== false ||
            strpos($rawUri, '/admin/') !== false ||
            strpos($rawUri, '/api/') !== false
        );
        if (!$isBackgroundRequest) {
            $_SESSION['initial_landing_page'] = substr($rawUri, 0, 255);
        }
    }
    foreach (['utm_source', 'utm_campaign', 'utm_medium'] as $param) {
        if (!empty($_GET[$param])) {
            $_SESSION[$param] = substr(trim((string)$_GET[$param]), 0, 120);
        }
    }
}

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$normalizedHost = strtolower(trim(explode(':', $host)[0] ?? 'localhost'));
$hostHasLocalSuffix = preg_match('/(\.local|\.test)$/', $normalizedHost) === 1;
$isLocalHost = in_array($normalizedHost, ['localhost', '127.0.0.1', '::1'], true)
    || $hostHasLocalSuffix;

if (!defined('IS_LOCAL')) {
    define('IS_LOCAL', $isLocalHost);
}

if (IS_LOCAL) {
    define('DB_HOST', '127.0.0.1');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'lvpsolar');
} else {
    define('DB_HOST', '127.0.0.1');
    define('DB_USER', 'YOUR_PROD_DB_USER_OR_NAME');
    define('DB_PASS', 'YOUR_PROD_DB_PASSWORD');
    define('DB_NAME', 'YOUR_PROD_DB_USER_OR_NAME');
}

define('TENANT_ID', 'YOUR_AZURE_TENANT_ID');
define('CLIENT_ID', 'YOUR_AZURE_CLIENT_ID');
define('CLIENT_SECRET', 'YOUR_AZURE_CLIENT_SECRET');
define('FROM_EMAIL', 'info@lvprenewables.ie');
define('FROM_NAME', 'LVP Admin');

if (IS_LOCAL) {
    define('SITE_URL', '/mb/');
    define('SEND_EMAIL_ON_LOCAL', false);
    define('SEND_OTP_ON_LOCAL', true);
} else {
    define('SITE_URL', '/');
    define('SEND_OTP_ON_LOCAL', true);
}
define('BASE_URL', SITE_URL . 'admin/');
define('CLOUDINARY_CLOUD_NAME', 'YOUR_CLOUDINARY_CLOUD_NAME');
define('CLOUDINARY_API_KEY', 'YOUR_CLOUDINARY_API_KEY');
define('CLOUDINARY_API_SECRET', 'YOUR_CLOUDINARY_API_SECRET');
define('CLOUDINARY_UPLOAD_FOLDER', 'LVP');

define('ADMIN_IDLE_TIMEOUT_SECONDS', 1800);
define('ADMIN_ABSOLUTE_TIMEOUT_SECONDS', 43200);
define('ADMIN_REMEMBER_COOKIE_NAME', 'admin_remember');

require_once __DIR__ . '/config-enterpryze.php';


try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database Connection Failed: " . $e->getMessage());
}

require_once __DIR__ . '/classes/ActivityLogger.php';
require_once __DIR__ . '/includes/cloudinary-helper.php';
ActivityLogger::init($pdo);


function ensureAdminSecuritySchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_roles (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        role_slug VARCHAR(64) NOT NULL UNIQUE,
        role_name VARCHAR(120) NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_permissions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        permission_code VARCHAR(100) NOT NULL UNIQUE,
        description VARCHAR(255) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_role_permissions (
        role_id INT UNSIGNED NOT NULL,
        permission_id INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (role_id, permission_id),
        CONSTRAINT fk_admin_role_permissions_role FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE CASCADE,
        CONSTRAINT fk_admin_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES admin_permissions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $hasRoleId = $pdo->query("SHOW COLUMNS FROM admins LIKE 'role_id'")->fetch();
    if (!$hasRoleId) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN role_id INT UNSIGNED DEFAULT NULL");
        $pdo->exec("ALTER TABLE admins ADD INDEX idx_admin_role_id (role_id)");
    }

    $hasIsActive = $pdo->query("SHOW COLUMNS FROM admins LIKE 'is_active'")->fetch();
    if (!$hasIsActive) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
    }

    $pdo->prepare("INSERT IGNORE INTO admin_roles (role_slug, role_name, is_active) VALUES (?, ?, 1)")
        ->execute(['super_admin', 'Super Admin']);
    $pdo->prepare("INSERT IGNORE INTO admin_roles (role_slug, role_name, is_active) VALUES (?, ?, 1)")
        ->execute(['blog_marketing', 'Blog Marketing']);

    $permissions = [
        ['dashboard.view', 'View admin dashboard'],
        ['blog.view', 'View blog posts list'],
        ['blog.create', 'Create blog posts'],
        ['blog.edit', 'Edit blog posts'],
        ['blog.publish', 'Publish/unpublish blog posts'],
        ['blog.delete', 'Delete blog posts'],
        ['blog.performance.view', 'View blog performance dashboard'],
        ['categories.view', 'View categories'],
        ['categories.manage', 'Create/update/delete categories'],
        ['media.view', 'View media library'],
        ['media.delete', 'Delete media items'],
        ['leads.view', 'View quote requests'],
        ['inquiries.view', 'View inquiries'],
        ['leads_delivery.view', 'View delivery dashboard'],
        ['settings.manage', 'Manage settings'],
        ['scripts.manage', 'Manage global scripts'],
        ['seo_audit.view', 'View seo audit'],
        ['system.logs.view', 'View system logs'],
        ['testimonials.manage', 'Manage testimonials'],
        ['visitor_analytics.view', 'View visitor analytics'],
        ['admins.manage', 'Manage admin users and roles'],
        ['marketing.audit.view', 'View marketing blog upload activity'],
    ];
    $permInsert = $pdo->prepare("INSERT IGNORE INTO admin_permissions (permission_code, description) VALUES (?, ?)");
    foreach ($permissions as $permRow) {
        $permInsert->execute($permRow);
    }

    $superRoleIdStmt = $pdo->prepare("SELECT id FROM admin_roles WHERE role_slug = ? LIMIT 1");
    $superRoleIdStmt->execute(['super_admin']);
    $superRoleId = (int)($superRoleIdStmt->fetchColumn() ?: 0);

    $blogRoleIdStmt = $pdo->prepare("SELECT id FROM admin_roles WHERE role_slug = ? LIMIT 1");
    $blogRoleIdStmt->execute(['blog_marketing']);
    $blogRoleId = (int)($blogRoleIdStmt->fetchColumn() ?: 0);

    if ($superRoleId > 0) {
        $pdo->exec("INSERT IGNORE INTO admin_role_permissions (role_id, permission_id)
            SELECT {$superRoleId}, p.id FROM admin_permissions p");
    }

    if ($blogRoleId > 0) {
        $allowedBlogPerms = [
            'blog.view',
            'blog.create',
            'blog.edit',
            'blog.publish',
            'blog.delete',
            'blog.performance.view',
            'categories.view',
            'categories.manage',
            'media.view',
            'media.delete',
            'seo_audit.view',
        ];
        $mapInsert = $pdo->prepare("INSERT IGNORE INTO admin_role_permissions (role_id, permission_id)
            SELECT ?, id FROM admin_permissions WHERE permission_code = ?");
        foreach ($allowedBlogPerms as $permCode) {
            $mapInsert->execute([$blogRoleId, $permCode]);
        }
        $quotedPerms = array_map([$pdo, 'quote'], $allowedBlogPerms);
        $pdo->exec("DELETE rp FROM admin_role_permissions rp
            INNER JOIN admin_permissions p ON p.id = rp.permission_id
            WHERE rp.role_id = {$blogRoleId}
              AND p.permission_code NOT IN (" . implode(',', $quotedPerms) . ")");
    }

    if ($superRoleId > 0) {
        $pdo->prepare("UPDATE admins SET role_id = ? WHERE role_id IS NULL")->execute([$superRoleId]);
    }

    $ready = true;
}

/**
 * CRM / dashboard schema: quote_requests extensions, lead_notes, dashboard defaults in site_settings.
 * Safe to run on every request (static guard + idempotent ALTERs).
 */
function ensureAdminDashboardSchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $columnFragments = [
        'lead_source' => "ADD COLUMN lead_source VARCHAR(64) NOT NULL DEFAULT 'website_form'",
        'assigned_admin_id' => 'ADD COLUMN assigned_admin_id INT UNSIGNED NULL',
        'follow_up_at' => 'ADD COLUMN follow_up_at DATETIME NULL',
        'last_contacted_at' => 'ADD COLUMN last_contacted_at DATETIME NULL',
        'last_status_at' => 'ADD COLUMN last_status_at DATETIME NULL',
        'priority' => 'ADD COLUMN priority TINYINT NOT NULL DEFAULT 0',
        'callback_at' => 'ADD COLUMN callback_at DATETIME NULL',
        'utm_source' => 'ADD COLUMN utm_source VARCHAR(120) DEFAULT NULL',
        'utm_campaign' => 'ADD COLUMN utm_campaign VARCHAR(120) DEFAULT NULL',
        'enrichment_json' => 'ADD COLUMN enrichment_json LONGTEXT DEFAULT NULL',
        'lead_category' => 'ADD COLUMN lead_category VARCHAR(64) DEFAULT NULL',
    ];
    foreach ($columnFragments as $col => $fragment) {
        try {
            $has = $pdo->query("SHOW COLUMNS FROM quote_requests LIKE " . $pdo->quote($col))->fetch();
            if (!$has) {
                $pdo->exec("ALTER TABLE quote_requests {$fragment}");
            }
        } catch (Throwable $e) {
            error_log('quote_requests schema: ' . $col . ' — ' . $e->getMessage());
        }
    }

    try {
        $pdo->exec("UPDATE quote_requests SET last_status_at = created_at WHERE last_status_at IS NULL");
    } catch (Throwable $e) {
        // ignore if column missing on very old DB
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_notes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quote_request_id INT NOT NULL,
            admin_id INT UNSIGNED NOT NULL,
            note TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_lead (quote_request_id),
            INDEX idx_admin (admin_id),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('lead_notes table: ' . $e->getMessage());
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_merge_audit (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            admin_id INT UNSIGNED NOT NULL,
            kept_quote_request_id INT NOT NULL,
            merged_quote_request_id INT NOT NULL,
            snapshot_json LONGTEXT DEFAULT NULL,
            INDEX idx_created (created_at),
            INDEX idx_kept (kept_quote_request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('lead_merge_audit table: ' . $e->getMessage());
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
            setting_value LONGTEXT DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $defaults = [
            ['dashboard_target_leads_week', '40'],
            ['dashboard_sla_warn_hours', '24'],
            ['dashboard_sla_crit_hours', '48'],
            ['dashboard_anomaly_visit_pct', '200'],
            ['dashboard_target_conversion_pct', '35'],
            ['dashboard_digest_secret', bin2hex(random_bytes(16))],
            ['dashboard_anomaly_lead_pct', '200'],
            ['mirror_contact_to_quotes', '0'],
            ['utm_campaign_costs_json', '{}'],
        ];
        $ins = $pdo->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
        foreach ($defaults as $row) {
            $ins->execute($row);
        }
    } catch (Throwable $e) {
        error_log('dashboard site_settings seed: ' . $e->getMessage());
    }

    $ready = true;
}

function get_site_setting(PDO $pdo, string $key, string $default = ''): string
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $v = $stmt->fetchColumn();
        if ($v !== false && $v !== null && (string)$v !== '') {
            return (string)$v;
        }
    } catch (Throwable $e) {
    }
    return $default;
}

/**
 * Ensure inquiry unread-state columns exist globally (not page-local).
 */
function ensureInquiryReadSchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $targets = [
        'contact_inquiries' => 'ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0',
        'product_queries' => 'ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0',
    ];
    foreach ($targets as $table => $fragment) {
        try {
            $tableExists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
            if (!$tableExists) {
                continue;
            }
            $has = $pdo->query("SHOW COLUMNS FROM {$table} LIKE 'is_read'")->fetch();
            if (!$has) {
                $pdo->exec("ALTER TABLE {$table} {$fragment}");
            }
        } catch (Throwable $e) {
            error_log("inquiries schema {$table}.is_read: " . $e->getMessage());
        }
    }

    $ready = true;
}

/**
 * Ensure login history can be linked to admin IDs (rename-safe last login).
 */
function ensureAdminLoginHistorySchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    try {
        $tableExists = $pdo->query("SHOW TABLES LIKE 'admin_login_history'")->fetchColumn();
        if ($tableExists) {
            $hasAdminId = $pdo->query("SHOW COLUMNS FROM admin_login_history LIKE 'admin_id'")->fetch();
            if (!$hasAdminId) {
                $pdo->exec("ALTER TABLE admin_login_history ADD COLUMN admin_id INT UNSIGNED NULL AFTER id");
                try {
                    $pdo->exec("ALTER TABLE admin_login_history ADD INDEX idx_admin_id_login_time (admin_id, login_time)");
                } catch (Throwable $e) {
                    // Index creation may fail on older schemas; ignore safely.
                }
            }
        }
    } catch (Throwable $e) {
        error_log('admin_login_history schema bootstrap: ' . $e->getMessage());
    }

    $ready = true;
}

function ensureLeadTrackingSchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $tables = ['quote_requests', 'contact_inquiries', 'product_queries'];
    $columns = [
        'utm_source'   => "VARCHAR(120) DEFAULT NULL",
        'utm_campaign' => "VARCHAR(120) DEFAULT NULL",
        'utm_medium'   => "VARCHAR(120) DEFAULT NULL",
        'referrer'     => "VARCHAR(255) DEFAULT NULL",
        'landing_page' => "VARCHAR(255) DEFAULT NULL",
    ];

    foreach ($tables as $table) {
        try {
            $tableExists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
            if (!$tableExists) {
                continue;
            }
        } catch (Throwable $e) {
            continue;
        }

        foreach ($columns as $col => $definition) {
            try {
                $pdo->query("SELECT `{$col}` FROM `{$table}` LIMIT 1");
            } catch (Throwable $e) {
                try {
                    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$definition}");
                } catch (Throwable $ex) {
                    error_log("Failed to add column {$col} to {$table}: " . $ex->getMessage());
                }
            }
        }
    }

    $ready = true;
}

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$isAdminExecutionContext = strpos($scriptName, '/admin/') !== false;


if (session_status() === PHP_SESSION_ACTIVE) {
    if (empty($_SESSION['admin_schemas_ensured']) && $isAdminExecutionContext) {
        try {
            //ensureAdminSecuritySchema($pdo);
            $_SESSION['admin_schemas_ensured'] = true;
        } catch (Throwable $e) {
            error_log('RBAC bootstrap error: ' . $e->getMessage());
        }
    }

    if (empty($_SESSION['global_schemas_ensured'])) {
        try {
            //ensureAdminDashboardSchema($pdo);
            //ensureInquiryReadSchema($pdo);
            //ensureAdminLoginHistorySchema($pdo);
            //ensureLeadTrackingSchema($pdo);
            $_SESSION['global_schemas_ensured'] = true;
        } catch (Throwable $e) {
            error_log('Global schema bootstrap error: ' . $e->getMessage());
        }
    }
} else {
    if ($isAdminExecutionContext) {
        try {
            //ensureAdminSecuritySchema($pdo);
        } catch (Throwable $e) {
            error_log('RBAC bootstrap error: ' . $e->getMessage());
        }
    }
    try {
        //ensureAdminDashboardSchema($pdo);
        //ensureInquiryReadSchema($pdo);
        //ensureAdminLoginHistorySchema($pdo);
        //ensureLeadTrackingSchema($pdo);
    } catch (Throwable $e) {
        error_log('Global schema bootstrap error: ' . $e->getMessage());
    }
}



function admin_permissions_map(): array
{
    static $map = null;
    if (is_array($map)) {
        return $map;
    }
    $map = [];
    if (empty($_SESSION['admin_id'])) {
        return $map;
    }
    global $pdo;
    $stmt = $pdo->prepare("SELECT p.permission_code
        FROM admins a
        JOIN admin_roles r ON r.id = a.role_id
        JOIN admin_role_permissions rp ON rp.role_id = r.id
        JOIN admin_permissions p ON p.id = rp.permission_id
        WHERE a.id = ? AND a.is_active = 1 AND r.is_active = 1");
    $stmt->execute([(int)$_SESSION['admin_id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $permissionCode) {
        $map[(string)$permissionCode] = true;
    }
    return $map;
}

function get_admin_role_slug(): string
{
    if (!empty($_SESSION['admin_role_slug']) && is_string($_SESSION['admin_role_slug'])) {
        return $_SESSION['admin_role_slug'];
    }
    if (empty($_SESSION['admin_id'])) {
        return '';
    }
    global $pdo;
    $stmt = $pdo->prepare("SELECT r.role_slug
        FROM admins a
        LEFT JOIN admin_roles r ON r.id = a.role_id
        WHERE a.id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['admin_id']]);
    $slug = (string)($stmt->fetchColumn() ?: '');
    $_SESSION['admin_role_slug'] = $slug;
    return $slug;
}

function get_admin_role_name(): string
{
    if (!empty($_SESSION['admin_role_name']) && is_string($_SESSION['admin_role_name'])) {
        return $_SESSION['admin_role_name'];
    }
    if (empty($_SESSION['admin_id'])) {
        return 'Administrator';
    }
    global $pdo;
    $stmt = $pdo->prepare("SELECT r.role_name
        FROM admins a
        LEFT JOIN admin_roles r ON r.id = a.role_id
        WHERE a.id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['admin_id']]);
    $name = (string)($stmt->fetchColumn() ?: 'Administrator');
    $_SESSION['admin_role_name'] = $name;
    return $name;
}

function is_super_admin(): bool
{
    return get_admin_role_slug() === 'super_admin';
}

function has_permission(string $permission): bool
{
    if (is_super_admin()) {
        return true;
    }
    $map = admin_permissions_map();
    return !empty($map[$permission]);
}

function log_unauthorized_access(string $permission, string $context = ''): void
{
    $desc = "Denied permission '{$permission}'";
    if ($context !== '') {
        $desc .= " in {$context}";
    }
    ActivityLogger::log('permission_denied', 'Security', $desc);
}

function require_permission(string $permission, bool $isApi = false): void
{
    if (has_permission($permission)) {
        return;
    }
    log_unauthorized_access($permission, $isApi ? 'API' : 'Page');
    http_response_code(403);
    if ($isApi) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Access denied']);
    } else {
        echo "<div style='padding:24px;font-family:Arial,sans-serif;'>
            <h3 style='margin:0 0 8px;'>Access Denied</h3>
            <p style='margin:0;'>You do not have permission to access this area.</p>
            <p style='margin:14px 0 0;'><a href='index.php'>Go back</a></p>
        </div>";
    }
    exit;
}

function allowed_pages_by_permission(): array
{
    return [
        'dashboard' => 'dashboard.view',
        'notifications' => 'dashboard.view',
        'leads' => 'leads.view',
        'lead-duplicates' => 'leads.view',
        'failed-leads' => 'leads.view',
        'leads-dashboard' => 'leads_delivery.view',
        'leads-report'    => 'leads_delivery.view',
        'lead-sources'    => 'leads_delivery.view',
        'inquiries' => 'inquiries.view',
        'blog' => 'blog.view',
        'blog-edit' => 'blog.edit',
        'blog-performance' => 'blog.performance.view',
        'categories' => 'categories.view',
        'media' => 'media.view',
        'seo-audit' => 'seo_audit.view',
        'scripts' => 'scripts.manage',
        'settings' => 'settings.manage',
        'ai-settings' => 'settings.manage',
        'admin-users' => 'admins.manage',
        'marketing-uploads' => 'marketing.audit.view',
        'testimonials' => 'testimonials.manage',
        'visitor-analytics' => 'visitor_analytics.view',
        'login-history' => 'system.logs.view',
        'activity-log' => 'system.logs.view',
        'enterpryze-logs' => 'system.logs.view',
        'auth-security' => 'system.logs.view',
    ];
}

function page_allowed_for_current_user(string $page): bool
{
    $map = allowed_pages_by_permission();
    if (!isset($map[$page])) {
        return false;
    }
    return has_permission($map[$page]);
}

function first_allowed_page_for_current_user(): string
{
    $priority = ['dashboard', 'blog', 'categories', 'media'];
    foreach ($priority as $candidate) {
        if (page_allowed_for_current_user($candidate)) {
            return $candidate;
        }
    }
    return 'dashboard';
}

function refresh_admin_session_context(array $user): void
{
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id'] = (int)$user['id'];
    $_SESSION['admin_name'] = (string)($user['name'] ?? 'Admin');
    $_SESSION['admin_role_slug'] = (string)($user['role_slug'] ?? '');
    $_SESSION['admin_role_name'] = (string)($user['role_name'] ?? 'Administrator');
    $_SESSION['admin_login_time'] = $_SESSION['admin_login_time'] ?? time();
    $_SESSION['last_activity'] = time();
}

function clear_admin_session(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    setcookie(ADMIN_REMEMBER_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * True when the request is from fetch/XHR (admin dashboard metrics, heartbeat, etc.).
 * Used so we return JSON instead of an HTML redirect that breaks response.json().
 */
function lvp_admin_is_xhr_request(): bool
{
    return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function checkLogin(): void
{
    global $pdo;

    if (!empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_id'])) {
        $now = time();
        $lastActivity = (int)($_SESSION['last_activity'] ?? $now);
        $loginTime = (int)($_SESSION['admin_login_time'] ?? $now);
        if (($now - $lastActivity) > ADMIN_IDLE_TIMEOUT_SECONDS || ($now - $loginTime) > ADMIN_ABSOLUTE_TIMEOUT_SECONDS) {
            clear_admin_session();
            if (lvp_admin_is_xhr_request()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'session_timeout']);
                exit;
            }
            header("Location: login.php?timeout=1");
            exit;
        }
        $_SESSION['last_activity'] = $now;
        return;
    }

    $token = (string)($_COOKIE[ADMIN_REMEMBER_COOKIE_NAME] ?? '');
    if ($token !== '') {
        $stmt = $pdo->prepare("SELECT a.*, r.role_slug, r.role_name
            FROM admins a
            LEFT JOIN admin_roles r ON r.id = a.role_id
            WHERE a.remember_token = ? AND a.is_active = 1
            LIMIT 1");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        if ($user) {
            session_regenerate_id(true);
            refresh_admin_session_context($user);
            return;
        }
    }

    if (lvp_admin_is_xhr_request()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'auth_required']);
        exit;
    }

    header("Location: login.php");
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_token_from_post(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (verify_csrf_token(is_string($token) ? $token : '')) {
        return;
    }
    ActivityLogger::log('csrf_failed', 'Security', 'Rejected invalid CSRF token');
    http_response_code(403);
    $isApiRequest = strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false;
    if ($isApiRequest) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    } else {
        echo "Invalid CSRF token.";
    }
    exit;
}

function ensureNotificationTables(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        notification_key VARCHAR(120) NOT NULL UNIQUE,
        category VARCHAR(40) NOT NULL DEFAULT 'general',
        severity ENUM('info','warning','critical') NOT NULL DEFAULT 'info',
        title VARCHAR(180) NOT NULL DEFAULT '',
        message VARCHAR(500) NOT NULL DEFAULT '',
        target_url VARCHAR(255) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_weight INT NOT NULL DEFAULT 100,
        source_value VARCHAR(120) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_active_weight (is_active, sort_weight, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_notification_reads (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        notification_id BIGINT UNSIGNED NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 1,
        is_acknowledged TINYINT(1) NOT NULL DEFAULT 0,
        read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        acknowledged_at DATETIME DEFAULT NULL,
        UNIQUE KEY uniq_admin_notification (admin_id, notification_id),
        INDEX idx_admin_read (admin_id, is_read, is_acknowledged),
        INDEX idx_notification (notification_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_notification_snoozes (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        notification_id BIGINT UNSIGNED NOT NULL,
        snooze_until DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_snooze (admin_id, notification_id),
        INDEX idx_snooze_until (snooze_until)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $ready = true;
}

function upsertSystemNotification(PDO $pdo, array $item): void
{
    $stmt = $pdo->prepare("INSERT INTO admin_notifications
        (notification_key, category, severity, title, message, target_url, is_active, sort_weight, source_value)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            category = VALUES(category),
            severity = VALUES(severity),
            title = VALUES(title),
            message = VALUES(message),
            target_url = VALUES(target_url),
            is_active = VALUES(is_active),
            sort_weight = VALUES(sort_weight),
            source_value = VALUES(source_value),
            updated_at = CURRENT_TIMESTAMP");
    $stmt->execute([
        (string)$item['key'],
        (string)$item['category'],
        (string)$item['severity'],
        (string)$item['title'],
        (string)$item['message'],
        $item['target_url'] !== '' ? (string)$item['target_url'] : null,
        !empty($item['is_active']) ? 1 : 0,
        (int)$item['sort_weight'],
        isset($item['source_value']) ? (string)$item['source_value'] : null,
    ]);
}

function sync_admin_notifications(): void
{
    global $pdo;
    static $synced = false;
    if ($synced) {
        return;
    }

    ensureNotificationTables($pdo);
    //ensureInquiryReadSchema($pdo);

    $newLeads = 0;
    $unreadInquiries = 0;
    $securityEvents = 0;

    try {
        $newLeads = (int)$pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status = 'New'")->fetchColumn();
    } catch (Throwable $e) {}
    try {
        $unreadContact = (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE is_read = 0")->fetchColumn();
        $unreadProduct = (int)$pdo->query("SELECT COUNT(*) FROM product_queries WHERE is_read = 0")->fetchColumn();
        $unreadInquiries = $unreadContact + $unreadProduct;
    } catch (Throwable $e) {}
    try {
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
        $securityEvents = (int)$pdo->query("SELECT COUNT(*) FROM auth_security_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    } catch (Throwable $e) {}

    upsertSystemNotification($pdo, [
        'key' => 'new_leads',
        'category' => 'lead',
        'severity' => $newLeads > 0 ? 'warning' : 'info',
        'title' => 'Quote Requests',
        'message' => $newLeads > 0 ? "{$newLeads} new quote request(s) pending." : 'No new quote requests pending.',
        'target_url' => 'index.php?page=leads',
        'is_active' => $newLeads > 0,
        'sort_weight' => 10,
        'source_value' => (string)$newLeads,
    ]);
    upsertSystemNotification($pdo, [
        'key' => 'unread_inquiries',
        'category' => 'inquiry',
        'severity' => $unreadInquiries > 0 ? 'warning' : 'info',
        'title' => 'Contact Inquiries',
        'message' => $unreadInquiries > 0 ? "{$unreadInquiries} unread inquiry message(s)." : 'All inquiries are read.',
        'target_url' => 'index.php?page=inquiries',
        'is_active' => $unreadInquiries > 0,
        'sort_weight' => 20,
        'source_value' => (string)$unreadInquiries,
    ]);
    upsertSystemNotification($pdo, [
        'key' => 'security_events_24h',
        'category' => 'security',
        'severity' => $securityEvents > 0 ? 'critical' : 'info',
        'title' => 'Auth Security',
        'message' => $securityEvents > 0 ? "{$securityEvents} security event(s) in last 24 hours." : 'No auth security events in last 24 hours.',
        'target_url' => 'index.php?page=auth-security',
        'is_active' => $securityEvents > 0,
        'sort_weight' => 5,
        'source_value' => (string)$securityEvents,
    ]);

    $synced = true;
}

function admin_unread_notification_count(int $adminId): int
{
    global $pdo;
    if ($adminId <= 0) {
        return 0;
    }
    ensureNotificationTables($pdo);
    //sync_admin_notifications();

    $stmt = $pdo->prepare("SELECT COUNT(*)
        FROM admin_notifications n
        LEFT JOIN admin_notification_reads r
          ON r.notification_id = n.id AND r.admin_id = ?
        LEFT JOIN admin_notification_snoozes s
          ON s.notification_id = n.id AND s.admin_id = ? AND s.snooze_until > NOW()
        WHERE n.is_active = 1
          AND s.id IS NULL
          AND (r.id IS NULL OR r.is_read = 0)");
    $stmt->execute([$adminId, $adminId]);
    return (int)$stmt->fetchColumn();
}

/**
 * If critical notifications stay unread long, log one security event per hour (no email dependency).
 */
function maybe_escalate_critical_notifications(PDO $pdo, int $adminId): void
{
    if ($adminId <= 0) {
        return;
    }
    ensureNotificationTables($pdo);
    try {
        $pdo->query("SELECT 1 FROM auth_security_events LIMIT 1");
    } catch (Throwable $e) {
        return;
    }

    $stmt = $pdo->prepare("SELECT n.id, n.updated_at
        FROM admin_notifications n
        LEFT JOIN admin_notification_reads r ON r.notification_id = n.id AND r.admin_id = ?
        LEFT JOIN admin_notification_snoozes s ON s.notification_id = n.id AND s.admin_id = ? AND s.snooze_until > NOW()
        WHERE n.is_active = 1 AND n.severity = 'critical'
          AND s.id IS NULL
          AND (r.id IS NULL OR r.is_read = 0 OR r.is_acknowledged = 0)
          AND n.updated_at <= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        LIMIT 5");
    $stmt->execute([$adminId, $adminId]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return;
    }

    $last = get_site_setting($pdo, 'notif_escalation_last_ts', '0');
    if ((time() - (int)$last) < 3600) {
        return;
    }

    try {
        $ins = $pdo->prepare("INSERT INTO auth_security_events (event_type, email, ip_address, details) VALUES (?, ?, ?, ?)");
        $ins->execute([
            'notification_escalation',
            '',
            (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'Critical admin notifications unread >30m (ids: ' . implode(',', array_column($rows, 'id')) . ')',
        ]);
        $ts = (string)time();
        $upd = $pdo->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'notif_escalation_last_ts'");
        $upd->execute([$ts]);
        if ($upd->rowCount() === 0) {
            $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('notif_escalation_last_ts', ?)")->execute([$ts]);
        }
    } catch (Throwable $e) {
        error_log('notification escalation: ' . $e->getMessage());
    }
}

function lvp_phone_has_min_digits(?string $phone): bool
{
    if ($phone === null || trim($phone) === '') {
        return false;
    }
    $digits = preg_replace('/\D+/', '', $phone);
    return strlen($digits) >= 7;
}

/**
 * Rules-based enrichment (no external API). Updates enrichment_json + lead_category.
 */
function lvp_apply_lead_enrichment_for_id(PDO $pdo, int $quoteRequestId): void
{
    if ($quoteRequestId <= 0) {
        return;
    }
    try {
        $st = $pdo->prepare('SELECT interest, eircode, street, message FROM quote_requests WHERE id = ? LIMIT 1');
        $st->execute([$quoteRequestId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $txt = strtolower(trim((string)($row['interest'] ?? '') . ' ' . (string)($row['message'] ?? '')));
        $cat = 'General';
        if (str_contains($txt, 'heat pump') || str_contains($txt, 'heatpump')) {
            $cat = 'Heat pump';
        } elseif (str_contains($txt, 'battery')) {
            $cat = 'Battery storage';
        } elseif (str_contains($txt, 'solar') || str_contains($txt, 'pv') || str_contains($txt, 'photovoltaic')) {
            $cat = 'Solar PV';
        }
        $eir = strtoupper(preg_replace('/\s+/', '', (string)($row['eircode'] ?? '')));
        $region = '';
        if ($eir !== '' && preg_match('/^[ACDEFHKNPRTVWXY][0-9]{2}/', $eir)) {
            $region = 'IE (Eircode format)';
        }
        $hints = [
            'rules_engine' => 'v1',
            'suggested_category' => $cat,
        ];
        if ($region !== '') {
            $hints['inferred_region'] = $region;
        }
        $pdo->prepare('UPDATE quote_requests SET enrichment_json = ?, lead_category = ? WHERE id = ?')->execute([
            json_encode($hints, JSON_UNESCAPED_UNICODE),
            $cat,
            $quoteRequestId,
        ]);
    } catch (Throwable $e) {
        error_log('lead enrichment: ' . $e->getMessage());
    }
}

function disposable_email_domain_list(): array
{
    return ['mailinator.com', 'tempmail.com', 'guerrillamail.com', 'yopmail.com', '10minutemail.com', 'trashmail.com'];
}

function is_disposable_email(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || strpos($email, '@') === false) {
        return false;
    }
    $domain = substr($email, strrpos($email, '@') + 1);
    return in_array($domain, disposable_email_domain_list(), true);
}

if (!defined('SKIP_SCHEDULED_PUBLISH_CHECK')) {
    
    try {
        require_once __DIR__ . '/includes/blog-editor-helper.php';
        processScheduledPosts($pdo);
    } catch (Throwable $e) {
        // Keep app flow stable even if queue processing fails.
    }
}

