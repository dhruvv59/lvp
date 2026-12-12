<?php
require_once 'config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 0. Create migrations tracking table (apde bov file thay - te thah java ajiye tracking mate)
    $pdo->exec("CREATE TABLE IF NOT EXISTS db_migrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        migration_name VARCHAR(255) NOT NULL,
        applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        notes VARCHAR(500) DEFAULT NULL,
        UNIQUE KEY migration_name (migration_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // 1. Create Categories Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS blog_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL UNIQUE,
        description TEXT,
        meta_title VARCHAR(255),
        meta_description VARCHAR(255),
        primary_keyword VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Table 'blog_categories' created.<br>";

    // 2. Create Views Table (for Stats)
    $pdo->exec("CREATE TABLE IF NOT EXISTS blog_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        ip_address VARCHAR(45),
        user_agent VARCHAR(255),
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (post_id)
    )");
    echo "Table 'blog_views' created.<br>";

    // 2.5 Create OTP Codes Table (Login System Fix)
    $pdo->exec("CREATE TABLE IF NOT EXISTS otp_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        otp_code VARCHAR(10) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Table 'otp_codes' created.<br>";

    // 3. Update 'blog_posts' Table Structure
    $stmt = $pdo->query("DESCRIBE blog_posts");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Helper to add column if missing
    function addColumn($pdo, $col, $def) {
        global $columns;
        if (!in_array($col, $columns)) {
            $pdo->exec("ALTER TABLE blog_posts ADD COLUMN $col $def");
            echo "Column '$col' added.<br>";
        }
    }

    // Add missing columns per "Senior SEO" Spec
    addColumn($pdo, 'slug', "VARCHAR(255) NOT NULL");
    addColumn($pdo, 'primary_keyword', "VARCHAR(255) DEFAULT NULL");
    addColumn($pdo, 'secondary_keywords', "TEXT DEFAULT NULL");
    addColumn($pdo, 'excerpt', "TEXT DEFAULT NULL");
    addColumn($pdo, 'category_id', "INT DEFAULT 0");
    addColumn($pdo, 'meta_title', "VARCHAR(255) DEFAULT NULL");
    addColumn($pdo, 'meta_description', "TEXT DEFAULT NULL");
    addColumn($pdo, 'image_alt_text', "VARCHAR(255) DEFAULT NULL"); // "image_alt" might exist, we check standard
    addColumn($pdo, 'internal_links', "INT DEFAULT 0");
    addColumn($pdo, 'external_links', "INT DEFAULT 0");
    addColumn($pdo, 'schema_json', "TEXT DEFAULT NULL");
    addColumn($pdo, 'seo_score', "INT DEFAULT 0");
    addColumn($pdo, 'robots_index', "TINYINT DEFAULT 1");
    // Ensure 'featured_image' exists (it likely does)
    addColumn($pdo, 'featured_image', "VARCHAR(255) DEFAULT NULL");
    
    // Note: status, created_at, updated_at usually exist.

    // 4. Create Reviews Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        avatar_initial VARCHAR(5) NOT NULL,
        avatar_color VARCHAR(50) DEFAULT 'bg-blue',
        review_date DATE NOT NULL,
        stars INT DEFAULT 5,
        review_text TEXT NOT NULL,
        source VARCHAR(50) DEFAULT 'Google',
        avatar_image VARCHAR(255) DEFAULT NULL,
        status ENUM('Published', 'Draft') DEFAULT 'Published',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Table 'reviews' created.<br>";

    // Add avatar_image column if it doesn't exist (for updates)
    $stmt = $pdo->query("DESCRIBE reviews");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('avatar_image', $columns)) {
        $pdo->exec("ALTER TABLE reviews ADD COLUMN avatar_image VARCHAR(255) DEFAULT NULL");
        echo "Column 'avatar_image' added to reviews.<br>";
    }

    echo "Database Schema Sync Complete.<br>";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>

