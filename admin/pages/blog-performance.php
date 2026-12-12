<?php
require_permission('blog.performance.view');

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS blog_search_metrics (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        metric_date DATE NOT NULL,
        impressions INT NOT NULL DEFAULT 0,
        clicks INT NOT NULL DEFAULT 0,
        ctr DECIMAL(6,2) NOT NULL DEFAULT 0.00,
        avg_position DECIMAL(8,2) DEFAULT NULL,
        source VARCHAR(50) NOT NULL DEFAULT 'manual',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_post_date_source (post_id, metric_date, source),
        KEY idx_metric_date (metric_date),
        KEY idx_post_id (post_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {
    // Keep page usable even if table creation fails.
}

$topPosts = [];
$trendLabels = [];
$trendViews = [];
$trendClicks = [];
$kpis = [
    'published_posts' => 0,
    'indexed_signals' => 0,
    'not_indexed_yet' => 0,
    'noindex_published' => 0,
    'impressions_30d' => 0,
    'clicks_30d' => 0,
    'ctr_30d' => 0,
];
$latestImport = null;

try {
    $kpis['published_posts'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published'")->fetchColumn();
    $kpis['noindex_published'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published' AND robots_index = 0")->fetchColumn();

    $candidateIndexed = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'Published' AND robots_index = 1")->fetchColumn();
    $kpis['indexed_signals'] = (int)$pdo->query("SELECT COUNT(DISTINCT m.post_id)
        FROM blog_search_metrics m
        JOIN blog_posts b ON b.id = m.post_id
        WHERE b.status = 'Published' AND b.robots_index = 1 AND m.impressions > 0")->fetchColumn();
    $kpis['not_indexed_yet'] = max(0, $candidateIndexed - $kpis['indexed_signals']);

    $sumMetrics = $pdo->query("SELECT
            COALESCE(SUM(impressions), 0) AS total_impressions,
            COALESCE(SUM(clicks), 0) AS total_clicks
        FROM blog_search_metrics
        WHERE metric_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")
        ->fetch(PDO::FETCH_ASSOC);
    if ($sumMetrics) {
        $kpis['impressions_30d'] = (int)$sumMetrics['total_impressions'];
        $kpis['clicks_30d'] = (int)$sumMetrics['total_clicks'];
        $kpis['ctr_30d'] = $kpis['impressions_30d'] > 0
            ? round(($kpis['clicks_30d'] / $kpis['impressions_30d']) * 100, 2)
            : 0;
    }

    $latestImport = $pdo->query("SELECT MAX(metric_date) FROM blog_search_metrics")->fetchColumn();

    $topStmt = $pdo->query("SELECT
            b.id, b.title, b.slug, b.status, b.robots_index,
            COUNT(v.id) AS total_views,
            COALESCE(SUM(m.impressions), 0) AS impressions,
            COALESCE(SUM(m.clicks), 0) AS clicks
        FROM blog_posts b
        LEFT JOIN blog_views v ON v.blog_id = b.id
        LEFT JOIN blog_search_metrics m ON m.post_id = b.id
        GROUP BY b.id, b.title, b.slug, b.status, b.robots_index
        ORDER BY total_views DESC, clicks DESC
        LIMIT 10");
    $topPosts = $topStmt->fetchAll(PDO::FETCH_ASSOC);

    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $trendLabels[] = date('M d', strtotime($date));

        $viewStmt = $pdo->prepare("SELECT COUNT(*) FROM blog_views WHERE DATE(viewed_at) = ?");
        $viewStmt->execute([$date]);
        $trendViews[] = (int)$viewStmt->fetchColumn();

        $clickStmt = $pdo->prepare("SELECT COALESCE(SUM(clicks), 0) FROM blog_search_metrics WHERE metric_date = ?");
        $clickStmt->execute([$date]);
        $trendClicks[] = (int)$clickStmt->fetchColumn();
    }
} catch (Throwable $e) {
    $topPosts = [];
}
?>

<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="small text-muted">Published Posts</div>
                <div class="h3 fw-bold mb-0"><?= number_format($kpis['published_posts']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="small text-muted">Indexed Signals</div>
                <div class="h3 fw-bold mb-0 text-success"><?= number_format($kpis['indexed_signals']) ?></div>
                <div class="small text-muted mt-1">Published + has impressions</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="small text-muted">Not Indexed Yet</div>
                <div class="h3 fw-bold mb-0 text-warning"><?= number_format($kpis['not_indexed_yet']) ?></div>
                <div class="small text-muted mt-1">Published + indexable but no impressions</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="small text-muted">NoIndex Published</div>
                <div class="h3 fw-bold mb-0 text-danger"><?= number_format($kpis['noindex_published']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-4 pb-0">
                <h5 class="fw-bold mb-0">Views & Imported Click Trend (30 Days)</h5>
            </div>
            <div class="card-body">
                <canvas id="blogPerformanceTrend" style="height: 320px; width: 100%;"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-4 pb-0">
                <h5 class="fw-bold mb-0">Imported Metrics</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Last Import Date</span><strong><?= $latestImport ? htmlspecialchars($latestImport) : 'Not imported' ?></strong></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Impressions (30d)</span><strong><?= number_format($kpis['impressions_30d']) ?></strong></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Clicks (30d)</span><strong><?= number_format($kpis['clicks_30d']) ?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Average CTR (30d)</span><strong><?= number_format($kpis['ctr_30d'], 2) ?>%</strong></div>
                <div class="alert alert-info mt-3 mb-0 py-2 small">
                    Import Google Search Console data into <code>blog_search_metrics</code> to populate CTR and indexing signals.
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-transparent border-0 pt-4 pb-0">
        <h5 class="fw-bold mb-0">Top Posts</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Post</th>
                        <th>Views</th>
                        <th>Impressions</th>
                        <th>Clicks</th>
                        <th>CTR</th>
                        <th>Index Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($topPosts)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No data available yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($topPosts as $row): ?>
                            <?php
                            $impressions = (int)$row['impressions'];
                            $clicks = (int)$row['clicks'];
                            $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0;
                            $indexStatus = ((int)$row['robots_index'] === 0)
                                ? 'NoIndex'
                                : ($impressions > 0 ? 'Indexed Signal' : 'Pending');
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string)$row['title']) ?></div>
                                    <div class="small text-muted">/<?= htmlspecialchars((string)$row['slug']) ?></div>
                                </td>
                                <td><?= number_format((int)$row['total_views']) ?></td>
                                <td><?= number_format($impressions) ?></td>
                                <td><?= number_format($clicks) ?></td>
                                <td><?= number_format($ctr, 2) ?>%</td>
                                <td>
                                    <span class="badge <?= $indexStatus === 'Indexed Signal' ? 'bg-success' : ($indexStatus === 'NoIndex' ? 'bg-danger' : 'bg-secondary') ?>">
                                        <?= htmlspecialchars($indexStatus) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(() => {
    const labels = <?= json_encode($trendLabels) ?>;
    const views = <?= json_encode($trendViews) ?>;
    const clicks = <?= json_encode($trendClicks) ?>;
    const canvas = document.getElementById('blogPerformanceTrend');
    if (!canvas || typeof Chart === 'undefined') return;
    const ctx = canvas.getContext('2d');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Blog Views',
                    data: views,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.12)',
                    tension: 0.35,
                    fill: true,
                    pointRadius: 0
                },
                {
                    label: 'Imported Clicks',
                    data: clicks,
                    borderColor: '#059669',
                    backgroundColor: 'rgba(5, 150, 105, 0.1)',
                    tension: 0.35,
                    fill: true,
                    pointRadius: 0
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 }
                }
            }
        }
    });
})();
</script>
