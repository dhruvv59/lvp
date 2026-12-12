<?php
/**
 * ActivityLogger — Central Admin Activity Tracking
 * Logs every important admin action to `admin_activity_log` table
 */
class ActivityLogger {

    private static PDO $pdo;
    private static bool $tableReady = false;

    public static function init(PDO $db): void {
        self::$pdo = $db;
        self::ensureTable();
    }

    private static function ensureTable(): void {
        if (self::$tableReady) return;
        try {
            self::$pdo->exec("CREATE TABLE IF NOT EXISTS admin_activity_log (
                id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                admin_id    INT          DEFAULT NULL,
                admin_name  VARCHAR(255) NOT NULL DEFAULT 'System',
                action      VARCHAR(100) NOT NULL,
                module      VARCHAR(60)  NOT NULL DEFAULT 'General',
                description TEXT         DEFAULT NULL,
                item_id     INT          DEFAULT NULL,
                item_label  VARCHAR(255) DEFAULT NULL,
                ip_address  VARCHAR(64)  DEFAULT NULL,
                logged_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_logged_at (logged_at),
                INDEX idx_action    (action),
                INDEX idx_module    (module),
                INDEX idx_admin_id  (admin_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $colCheck = self::$pdo->query("SHOW COLUMNS FROM admin_activity_log LIKE 'admin_id'");
            if (!$colCheck || !$colCheck->fetch()) {
                self::$pdo->exec("ALTER TABLE admin_activity_log ADD COLUMN admin_id INT DEFAULT NULL");
                self::$pdo->exec("ALTER TABLE admin_activity_log ADD INDEX idx_admin_id (admin_id)");
            }
            self::$tableReady = true;
        } catch (Throwable $e) {
            error_log('ActivityLogger table error: ' . $e->getMessage());
        }
    }

    /**
     * Log a single admin activity
     *
     * @param string      $action      e.g. 'blog_created', 'lead_status_changed'
     * @param string      $module      e.g. 'Blog', 'Leads', 'Settings'
     * @param string      $description Human-readable description
     * @param int|null    $itemId      DB row id of affected record
     * @param string|null $itemLabel   Title / name of affected record
     */
    public static function log(
        string $action,
        string $module,
        string $description,
        ?int   $itemId    = null,
        ?string $itemLabel = null
    ): void {
        if (!isset(self::$pdo)) return;
        self::ensureTable();

        $adminId = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;
        $adminName = $_SESSION['admin_name'] ?? 'System';
        $ip        = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';

        try {
            self::$pdo->prepare("
                INSERT INTO admin_activity_log
                    (admin_id, admin_name, action, module, description, item_id, item_label, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$adminId, $adminName, $action, $module, $description, $itemId, $itemLabel, $ip]);
        } catch (Throwable $e) {
            error_log('ActivityLogger::log error: ' . $e->getMessage());
        }
    }

    /**
     * Get recent activity entries for dashboard
     */
    public static function getRecent(int $limit = 10): array {
        if (!isset(self::$pdo)) return [];
        self::ensureTable();
        try {
            return self::$pdo->query(
                "SELECT * FROM admin_activity_log ORDER BY logged_at DESC LIMIT $limit"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}
