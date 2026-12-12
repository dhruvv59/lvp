<?php
require_once 'config.php';

echo "<h2>Database Fixer</h2>";

try {
    // 1. Check if 'otp' column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM admins LIKE 'otp'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN otp VARCHAR(6) NULL DEFAULT NULL");
        echo "✅ Added column 'otp'<br>";
    } else {
        echo "ℹ️ Column 'otp' already exists<br>";
    }

    // 2. Check if 'otp_expiry' column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM admins LIKE 'otp_expiry'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN otp_expiry DATETIME NULL DEFAULT NULL");
        echo "✅ Added column 'otp_expiry'<br>";
    } else {
        echo "ℹ️ Column 'otp_expiry' already exists<br>";
    }

    // 3. Check if 'is_active' column exists (This is the one causing your error)
    $stmt = $pdo->query("SHOW COLUMNS FROM admins LIKE 'is_active'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) DEFAULT 1");
        echo "✅ Added column 'is_active'<br>";
    } else {
        echo "ℹ️ Column 'is_active' already exists<br>";
    }

    echo "<br><strong>🎉 Database Fixed! You can now <a href='login.php'>Login Here</a>.</strong>";

} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>

