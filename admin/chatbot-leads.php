<?php
require_once 'config.php';
checkLogin(); // Ensure only admins can access

// Ensure table exists so admin page doesn't throw error before first submission
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_leads (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        path_taken VARCHAR(100) NOT NULL DEFAULT '',
        name VARCHAR(255) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        phone VARCHAR(100) NOT NULL DEFAULT '',
        eircode VARCHAR(50) DEFAULT NULL,
        street VARCHAR(500) DEFAULT NULL,
        interest VARCHAR(255) DEFAULT NULL,
        power_usage VARCHAR(100) DEFAULT NULL,
        timeline VARCHAR(100) DEFAULT NULL,
        referral_source VARCHAR(255) DEFAULT NULL,
        message TEXT DEFAULT NULL,
        db_status VARCHAR(20) DEFAULT 'pending',
        email_status VARCHAR(20) DEFAULT 'skipped',
        api_status VARCHAR(20) DEFAULT 'skipped',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    // Ignore error if table exists
}

// Fetch leads
try {
    $stmt = $pdo->query("SELECT * FROM chatbot_leads ORDER BY created_at DESC");
    $leads = $stmt->fetchAll();
} catch (Throwable $e) {
    $leads = [];
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chatbot Leads Tracking</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Outfit', sans-serif; background-color: #f8f9fa; padding: 20px; }
        .card { box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: none; border-radius: 10px; }
        .table th { background: #f8fafc; color: #64748b; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #e2e8f0; }
        .table td { vertical-align: middle; font-size: 0.95rem; color: #1e293b; border-bottom: 1px solid #e2e8f0; padding: 15px 12px; }
        .badge-path { font-weight: 500; font-size: 0.95rem; }
        .badge-status-success { background: #d1fae5; color: #047857; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; display: inline-block; margin: 2px; }
        .badge-status-failed { background: #fee2e2; color: #b91c1c; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; display: inline-block; margin: 2px; }
        .badge-status-skipped { background: #f1f5f9; color: #475569; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; display: inline-block; margin: 2px; }
        .status-dot { height: 10px; width: 10px; border-radius: 50%; display: inline-block; margin-right: 6px; }
        .status-dot.green { background-color: #10b981; }
        .status-dot.red { background-color: #ef4444; }
        .status-dot.yellow { background-color: #f59e0b; }
        .badge-event { background: #e2e8f0; color: #334155; padding: 4px 12px; border-radius: 12px; font-size: 0.8rem; font-weight: 500; display: inline-block; }
    </style>
</head>
<body>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0"><i class="fa-solid fa-robot text-primary me-2"></i> Chatbot Leads Tracking</h2>
        <a href="index.php" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Back to Dashboard</a>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger">Error loading leads: <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>FORM / USER</th>
                            <th>EVENT</th>
                            <th>DELIVERY STEPS</th>
                            <th>OVERALL</th>
                            <th>REASON / ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($leads)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">No chatbot leads found yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($leads as $lead): 
                                $dbStat = $lead['db_status'];
                                $emStat = $lead['email_status'];
                                $apiStat = $lead['api_status'];
                                
                                $allFailed = ($dbStat === 'failed' && $emStat === 'failed' && in_array($apiStat, ['failed', 'skipped']));
                                $allSuccess = ($dbStat === 'success' && $emStat === 'success' && $apiStat === 'success');
                                
                                if ($allSuccess) {
                                    $overall = 'green';
                                } elseif ($allFailed) {
                                    $overall = 'red';
                                } else {
                                    $overall = 'yellow';
                                }
                            ?>
                            <tr>
                                <td>
                                    <div class="badge-path mb-1"><?= htmlspecialchars($lead['path_taken'] ?: 'Unknown') ?></div>
                                    <div class="small text-muted">
                                        <?= htmlspecialchars($lead['name']) ?> | <?= htmlspecialchars($lead['email']) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge-event">attempt</span>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap" style="max-width: 250px;">
                                        <span class="badge-status-<?= $dbStat ?>">DB: <?= $dbStat ?></span>
                                        <span class="badge-status-<?= $emStat ?>">Email: <?= $emStat ?></span>
                                        <span class="badge-status-<?= $apiStat ?>">API: <?= $apiStat ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <span class="status-dot <?= $overall ?>"></span>
                                        <span class="fw-medium text-capitalize" style="font-size: 0.95rem;"><?= $overall ?></span>
                                    </div>
                                </td>
                                <td>
                                    <?php if($overall !== 'green'): ?>
                                        <div class="small text-danger mb-1">- Check Logs -</div>
                                    <?php else: ?>
                                        <div class="small text-muted mb-1">-</div>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#msgModal<?= $lead['id'] ?>">View Message</button>
                                </td>
                            </tr>

                            <!-- Message Modal -->
                            <div class="modal fade" id="msgModal<?= $lead['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header border-bottom-0">
                                            <h5 class="modal-title">Chatbot Details #<?= $lead['id'] ?></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <h6>Referral Source:</h6>
                                            <p class="text-muted"><?= htmlspecialchars($lead['referral_source'] ?: 'Not provided') ?></p>
                                            <h6>User Message / Enquiry:</h6>
                                            <div class="p-3 bg-light rounded border">
                                                <?= nl2br(htmlspecialchars($lead['message'] ?: 'No message provided')) ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="js/bootstrap.bundle.min.js"></script>
</body>
</html>
