<?php
/**
 * Global Script Injector
 * This script is automatically prepended to all HTML and PHP files via .htaccess.
 * It uses output buffering to dynamically inject Global Script Manager scripts
 * directly into the page source before sending it to the browser.
 */

// Only run on standard GET requests
if (php_sapi_name() === 'cli' || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    // We still want to include the auto-tracker for POST requests if it needs to run,
    // but auto-tracker itself skips POST requests.
    @include_once __DIR__ . '/auto-tracker.php';
    return;
}

// Skip admin, API, and AJAX requests
$uri = $_SERVER['REQUEST_URI'] ?? '';
if (
    strpos($uri, '/admin') !== false ||
    strpos($uri, 'submit-form') !== false ||
    strpos($uri, '/track.php') !== false ||
    strpos($uri, 'api/') !== false ||
    strpos($uri, 'sitemap') !== false ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
) {
    @include_once __DIR__ . '/auto-tracker.php';
    return;
}

// Ensure the configuration and Script Manager are loaded
@require_once __DIR__ . '/admin/config.php';
@require_once __DIR__ . '/admin/includes/global-script-manager.php';
@require_once __DIR__ . '/admin/includes/global-script-generator.php';

// Include the auto-tracker safely by buffering its output
ob_start();
@include_once __DIR__ . '/auto-tracker.php';
$GLOBALS['autoTrackerScript'] = ob_get_clean();

if (!function_exists('lvp_global_script_injector')) {
    function lvp_global_script_injector($buffer) {
        // Only inject into HTML pages
        if (stripos($buffer, '<head>') === false || stripos($buffer, '</body>') === false) {
            return $buffer;
        }

        try {
            global $pdo;
            
            // Check if PDO connection exists and is valid
            if (!isset($pdo) || !($pdo instanceof PDO)) {
                error_log("GSM Injector: PDO connection not available");
                return $buffer;
            }
            
            $requestedPath = $_SERVER['REQUEST_URI'] ?? '/';
            $currentPath = normalizeScriptPath($requestedPath);
            $siteBasePath = normalizeScriptPath((string)(defined('SITE_URL') ? SITE_URL : '/'));

            // Adjust for subdirectory installation if necessary
            if ($siteBasePath !== '/' && $siteBasePath !== '' && $siteBasePath !== false) {
                if ($currentPath === $siteBasePath) {
                    $currentPath = '/';
                } elseif (strpos($currentPath, $siteBasePath . '/') === 0) {
                    $trimmedPath = substr($currentPath, strlen($siteBasePath));
                    $currentPath = $trimmedPath === '' ? '/' : $trimmedPath;
                }
            }

            // Determine if it's a blog post
            $isBlogPost = false;
            $slug = ltrim($currentPath, '/');
            if ($slug !== '' && strpos($slug, '/') === false && $slug !== 'blog' && isset($pdo)) {
                $stmt = $pdo->prepare("SELECT 1 FROM blog_posts WHERE status = 'Published' AND slug = ? LIMIT 1");
                if ($stmt && $stmt->execute([$slug])) {
                    $isBlogPost = (bool)$stmt->fetchColumn();
                }
            }

            // Generate the scripts file if it doesn't exist
            if (!file_exists(getGlobalScriptsGeneratedFilePath()) && isset($pdo)) {
                regenerateGlobalScriptsGeneratedFile($pdo);
            }

            // Fetch active scripts for this path
            $scripts = getActiveGlobalScriptsFromGenerated($currentPath, [
                'is_blog_post' => $isBlogPost,
            ]);

            $headerInjection = '';
            $footerInjection = '';

            // Build Header Scripts HTML
            if (!empty($scripts['header'])) {
                foreach ($scripts['header'] as $script) {
                    $scriptId = (int)($script['id'] ?? 0);
                    $scriptCode = (string)($script['code'] ?? '');
                    if ($scriptCode === '') continue;
                    
                    if ($scriptId > 0) {
                        $headerInjection .= '<meta name="gsm-rendered-header-' . $scriptId . '" content="1" data-gsm-marker="1">' . "\n";
                    }
                    $headerInjection .= $scriptCode . "\n";
                }
            }

            // Build Footer Scripts HTML
            if (!empty($scripts['footer'])) {
                foreach ($scripts['footer'] as $script) {
                    $scriptId = (int)($script['id'] ?? 0);
                    $scriptCode = (string)($script['code'] ?? '');
                    if ($scriptCode === '') continue;
                    
                    if ($scriptId > 0) {
                        $footerInjection .= '<meta name="gsm-rendered-footer-' . $scriptId . '" content="1" data-gsm-marker="1">' . "\n";
                    }
                    $footerInjection .= $scriptCode . "\n";
                }
            }

            // Inject Header Scripts just before </head>
            if ($headerInjection !== '') {
                $buffer = str_ireplace('</head>', "\n<!-- GSM Header Injection -->\n" . $headerInjection . '</head>', $buffer);
            }

            // Combine Footer Scripts and Auto Tracker
            $finalFooterInjection = $footerInjection;
            if (!empty($GLOBALS['autoTrackerScript'])) {
                $finalFooterInjection .= "\n<!-- Auto Tracker Injection -->\n" . $GLOBALS['autoTrackerScript'] . "\n";
            }

            // Inject Footer Scripts just before </body>
            if ($finalFooterInjection !== '') {
                $buffer = str_ireplace('</body>', "\n<!-- GSM Footer Injection -->\n" . $finalFooterInjection . "</body>", $buffer);
            }

        } catch (Throwable $e) {
            // Silently fail if something goes wrong so we don't break the site
            error_log("GSM Injector Error: " . $e->getMessage());
        }

        return $buffer;
    }
}

// Start output buffering with our injection callback
ob_start('lvp_global_script_injector');
