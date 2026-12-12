<?php
ob_start();
require_once 'config.php';
checkLogin();

// Simple Page Router
$page = (string)($_GET['page'] ?? '');
if ($page === '') {
    $page = first_allowed_page_for_current_user();
}

$allowed_pages = array_keys(allowed_pages_by_permission());
if (!in_array($page, $allowed_pages, true) || !page_allowed_for_current_user($page)) {
    $fallback = first_allowed_page_for_current_user();
    if ($page !== $fallback) {
        header("Location: index.php?page=" . urlencode($fallback));
        exit;
    }
    require_permission(allowed_pages_by_permission()[$fallback] ?? 'dashboard.view');
}

// Handle inquiries quick actions before any HTML output (safe redirects).
if ($page === 'inquiries' && has_permission('inquiries.view')) {
    $tab = (($_GET['tab'] ?? 'contact') === 'product') ? 'product' : 'contact';
    $table = ($tab === 'product') ? 'product_queries' : 'contact_inquiries';

    if (isset($_GET['mark_read'])) {
        $id = (int)$_GET['mark_read'];
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE {$table} SET is_read = 1 WHERE id = ?");
            $stmt->execute([$id]);
            ActivityLogger::log(
                'inquiry_mark_read',
                'Inquiries',
                "Marked {$tab} inquiry #{$id} as read",
                $id,
                strtoupper($tab) . " inquiry #{$id}"
            );
        }
        header("Location: index.php?page=inquiries&tab=" . urlencode($tab));
        exit;
    }

    if (isset($_GET['mark_all_read'])) {
        $affected = (int)$pdo->exec("UPDATE {$table} SET is_read = 1 WHERE is_read = 0");
        ActivityLogger::log(
            'inquiry_mark_all_read',
            'Inquiries',
            "Marked {$affected} {$tab} inquiries as read",
            0,
            strtoupper($tab) . ' inquiries'
        );
        header("Location: index.php?page=inquiries&tab=" . urlencode($tab));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LVP Admin Panel</title>
    <meta name="robots" content="noindex, nofollow">
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Bootstrap CSS (load local first so admin UI works without CDN) -->
    <link href="css/bootstrap.min.css?v=<?= urlencode((string)@filemtime(__DIR__ . '/css/bootstrap.min.css')) ?>" rel="stylesheet">

    <!-- Quill Editor (for Blog, local-first) -->
    <link href="css/quill.snow.css?v=<?= urlencode((string)@filemtime(__DIR__ . '/css/quill.snow.css')) ?>" rel="stylesheet">
    <script src="js/quill.min.js?v=<?= urlencode((string)@filemtime(__DIR__ . '/js/quill.min.js')) ?>"></script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="css/admin-style.css?v=<?= time() ?>">
</head>
<body>

    <div class="app-container">
        <!-- Sidebar -->
        <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <?php include 'includes/header.php'; ?>

            <!-- Page Content -->
            <div class="content-wrapper">
                <?php
                $file = "pages/{$page}.php";
                if (file_exists($file)) {
                    include $file;
                } else {
                    echo "<div class='card'><div class='card-header'>Page Not Found</div><div class='card-body' style='padding:20px'>The page '{$page}' is under construction.</div></div>";
                }
                ?>
            </div>
        </main>
    </div>

    <!-- Scripts -->
    <script src="js/bootstrap.bundle.min.js?v=<?= urlencode((string)@filemtime(__DIR__ . '/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="js/chart.min.js?v=<?= urlencode((string)@filemtime(__DIR__ . '/js/chart.min.js')) ?>"></script>
    <script>
        // Dark Mode Logic
        const darkModeToggle = document.getElementById('darkModeToggle');
        if (darkModeToggle) {
            // Check stored preference
            if (localStorage.getItem('theme') === 'dark') {
                document.body.classList.add('dark-mode');
                darkModeToggle.innerHTML = '<i class="fa-solid fa-sun"></i>';
            }
            
            darkModeToggle.addEventListener('click', () => {
                document.body.classList.toggle('dark-mode');
                if (document.body.classList.contains('dark-mode')) {
                    localStorage.setItem('theme', 'dark');
                    darkModeToggle.innerHTML = '<i class="fa-solid fa-sun"></i>';
                } else {
                    localStorage.setItem('theme', 'light');
                    darkModeToggle.innerHTML = '<i class="fa-solid fa-moon"></i>';
                }
            });
        }

        // Keep sidebar scroll position after page navigation.
        (function keepSidebarScrollPosition() {
            const sidebarMenu = document.querySelector('.sidebar-menu');
            if (!sidebarMenu) {
                return;
            }

            const storageKey = 'admin_sidebar_scroll_top';
            const savedScrollTop = sessionStorage.getItem(storageKey);
            if (savedScrollTop !== null) {
                sidebarMenu.scrollTop = parseInt(savedScrollTop, 10) || 0;
            }

            sidebarMenu.addEventListener('scroll', () => {
                sessionStorage.setItem(storageKey, String(sidebarMenu.scrollTop));
            });

            // Save immediately on menu-link click so fast navigations keep position.
            document.querySelectorAll('.sidebar .menu-link').forEach((menuLink) => {
                menuLink.addEventListener('click', () => {
                    sessionStorage.setItem(storageKey, String(sidebarMenu.scrollTop));
                });
            });
        })();

        // Common Admin Scripts entrypoint.
    </script>
</body>
</html>

