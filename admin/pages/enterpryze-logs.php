<?php
$logFile = __DIR__ . '/../logs/enterpryze.log';

function enterpryze_format_log_display(string $raw): string {
    $lines = explode("\n", $raw);
    $out = [];
    $inDetail = false;
    $detailBuffer = '';
    foreach ($lines as $line) {
        if ($inDetail) {
            $detailBuffer .= $line . "\n";
            if (preg_match('/<\/html>|<\/body>/i', $detailBuffer)) {
                $err = '';
                if (preg_match('/<pre[^>]*>(.*?)<\/pre>/is', $detailBuffer, $m)) {
                    $err = trim(strip_tags($m[1]));
                } elseif (preg_match('/<title[^>]*>(.*?)<\/title>/is', $detailBuffer, $m)) {
                    $err = trim(strip_tags($m[1]));
                }
                $out[] = '  → ' . ($err ?: 'API error response');
                $inDetail = false;
                $detailBuffer = '';
            }
            continue;
        }
        if (strpos($line, 'Detail:') === 0) {
            $rest = trim(substr($line, 7));
            if (preg_match('/<\!?DOCTYPE|<html|<pre>/i', $rest)) {
                $inDetail = true;
                $detailBuffer = $rest . "\n";
                continue;
            }
            $out[] = '  → ' . htmlspecialchars($rest);
            continue;
        }
        $out[] = htmlspecialchars($line);
    }
    if ($inDetail && $detailBuffer) {
        $err = '';
        if (preg_match('/<pre[^>]*>(.*?)<\/pre>/is', $detailBuffer, $m)) {
            $err = trim(strip_tags($m[1]));
        }
        $out[] = '  → ' . ($err ?: 'API error response');
    }
    return implode("\n", $out);
}

// Handle Clear Logs - removes old entries so only new logs show
if (isset($_GET['clear_logs']) && $_GET['clear_logs'] === '1') {
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    $header = "# Enterpryze API integration log\n# Cleared on " . date('Y-m-d H:i:s') . "\n# New entries appear when quote form is submitted or Run Test is used.\n\n";
    file_put_contents($logFile, $header);
    header('Location: index.php?page=enterpryze-logs&cleared=1');
    exit;
}

// Handle Run Test - triggers Enterpryze API call (will fail until client provides auth endpoint)
if (isset($_GET['run_test']) && $_GET['run_test'] === '1') {
    require_once __DIR__ . '/../classes/EnterpryzeService.php';
    $svc = new EnterpryzeService();
    $svc->createLead([
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'phone' => '+353 87 123 4567',
        'eircode' => 'D02 XY45',
        'property_type' => 'Detached House',
        'interest' => 'Solar PV',
        'bill_estimate' => '100-200',
        'message' => 'Test run from Admin Logs page'
    ]);
    header('Location: index.php?page=enterpryze-logs&tested=1');
    exit;
}

$logContent = '';
$fileExists = file_exists($logFile);

if ($fileExists && is_readable($logFile)) {
    $raw = file_get_contents($logFile);
    $logContent = enterpryze_format_log_display($raw);
}
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h3 class="card-title">Enterpryze API Logs</h3>
            <p class="card-subtitle mb-0">View integration activity. Logs update when quote form is submitted.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=enterpryze-logs&run_test=1" class="btn btn-sm btn-warning" title="Trigger a test API call to generate log entries">
                <i class="fa-solid fa-vial"></i> Run Test
            </a>
            <a href="index.php?page=enterpryze-logs" class="btn btn-sm btn-outline-secondary" title="Refresh">
                <i class="fa-solid fa-rotate-right"></i> Refresh
            </a>
            <?php if ($fileExists): ?>
            <a href="index.php?page=enterpryze-logs&clear_logs=1" class="btn btn-sm btn-outline-danger" title="Clear old logs - only new entries will show"
               onclick="return confirm('Clear all log entries? New logs will appear when you submit a quote or run a test.');">
                <i class="fa-solid fa-trash"></i> Clear Logs
            </a>
            <?php endif; ?>
            <?php if ($fileExists && !empty(trim($logContent))): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('log-content').innerText); alert('Copied to clipboard');">
                <i class="fa-solid fa-copy"></i> Copy
            </button>
            <?php endif; ?>
        </div>
    </div>
    <?php if (isset($_GET['tested'])): ?>
    <div class="alert alert-info mx-4 mt-3 mb-0">Test run completed. Check log entries below.</div>
    <?php endif; ?>
    <?php if (isset($_GET['cleared'])): ?>
    <div class="alert alert-success mx-4 mt-3 mb-0">Logs cleared. New entries will appear when you submit a quote or run a test.</div>
    <?php endif; ?>
    <div class="card-body p-0">
        <pre id="log-content" class="mb-0 p-4" style="background:#1e293b; color:#e2e8f0; font-family: 'Consolas','Monaco',monospace; font-size: 13px; max-height: 500px; overflow-y: auto; border-radius: 0 0 8px 8px; white-space: pre-wrap; word-break: break-all;"><?php
if ($fileExists) {
    echo $logContent ?: '(Log file is empty. Submit a quote from the website to generate entries.)';
} else {
    echo '(Log file not found. It will be created when the first Enterpryze sync runs.)';
}
?></pre>
    </div>
</div>
