<?php
/**
 * Database Schema Status Checker
 * Visual confirmation of the Lead Tracking columns
 */
require_once __DIR__ . '/config.php';
checkLogin(); // 🔒 Ensure only logged-in admins can view

$tables = ['quote_requests', 'contact_inquiries', 'product_queries'];
$requiredColumns = ['utm_source', 'utm_campaign', 'utm_medium', 'referrer', 'landing_page'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Status Helper</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            color: #1e293b;
            padding: 40px 20px;
            margin: 0;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 650px;
            background: white;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.04);
            border: 1px solid #e2e8f0;
        }
        h2 {
            margin-top: 0;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
        }
        h2 i { color: #10b981; }
        .subtitle {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 25px;
        }
        .table-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e2e8f0;
        }
        .table-title {
            font-weight: 700;
            font-size: 1.05rem;
            color: #0f172a;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .table-title i { color: #ea580c; }
        .column-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .column-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            background: white;
            border-radius: 8px;
            border: 1px solid #edf2f7;
            font-size: 0.9rem;
        }
        .column-name {
            font-family: monospace;
            font-weight: 600;
            color: #334155;
        }
        .badge {
            font-size: 0.78rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .badge-success { background: #dcfce7; color: #15803d; }
        .badge-danger { background: #fee2e2; color: #b91c1c; }
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #64748b;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            margin-top: 10px;
            transition: color 0.2s;
        }
        .btn-back:hover { color: #0f172a; }
    </style>
</head>
<body>
    <div class="container">
        <h2><i class="fa-solid fa-circle-check"></i> Database Schema Verification</h2>
        <div class="subtitle">Real-time validation of lead source tracking columns inside <strong><?= htmlspecialchars(DB_NAME) ?></strong></div>
        
        <?php foreach ($tables as $table): ?>
            <div class="table-card">
                <div class="table-title">
                    <i class="fa-solid fa-table"></i> Table: <?= htmlspecialchars($table) ?>
                </div>
                <div class="column-list">
                    <?php 
                    foreach ($requiredColumns as $col): 
                        $exists = false;
                        try {
                            $pdo->query("SELECT `{$col}` FROM `{$table}` LIMIT 1");
                            $exists = true;
                        } catch (Exception $e) {
                            $exists = false;
                        }
                    ?>
                        <div class="column-item">
                            <span class="column-name"><?= htmlspecialchars($col) ?></span>
                            <?php if ($exists): ?>
                                <span class="badge badge-success"><i class="fa-solid fa-check"></i> Verified Exists</span>
                            <?php else: ?>
                                <span class="badge badge-danger"><i class="fa-solid fa-xmark"></i> Missing</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div style="text-align: center;">
            <a href="index.php?page=lead-sources" class="btn-back">
                <i class="fa-solid fa-arrow-left"></i> Back to Lead Sources Dashboard
            </a>
        </div>
    </div>
</body>
</html>
