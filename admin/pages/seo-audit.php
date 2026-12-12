<?php
// SEO Audit Logic
$posts = [];
$issues_count = 0;

try {
    $sql = "SELECT id, title, slug, meta_title, meta_description, focus_keyword, status 
            FROM blog_posts ORDER BY created_at DESC";
    $stmt = $pdo->query($sql);
    $all_posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($all_posts as $post) {
        $issues = [];
        
        // Metadata checking rules
        if (empty($post['meta_title'])) {
            $issues[] = "Missing Meta Title";
        } elseif (strlen($post['meta_title']) < 30 || strlen($post['meta_title']) > 60) {
            $issues[] = "Meta Title should be 30-60 chars (Currently: ".strlen($post['meta_title']).")";
        }

        if (empty($post['meta_description'])) {
            $issues[] = "Missing Meta Description";
        } elseif (strlen($post['meta_description']) < 120 || strlen($post['meta_description']) > 160) {
            $issues[] = "Meta Description should be 120-160 chars (Currently: ".strlen($post['meta_description']).")";
        }

        if (empty($post['focus_keyword'])) {
            $issues[] = "Missing Focus Keyword";
        }

        // Only add posts with issues to the list
        if (!empty($issues)) {
            $post['issues'] = $issues;
            $posts[] = $post;
            $issues_count += count($issues);
        }
    }
} catch (Exception $e) {
    echo "Error loading SEO data.";
}

// Stats
$total_posts = count($all_posts) ?? 0;
$posts_with_issues = count($posts);
$healthy_posts = $total_posts - $posts_with_issues;
$health_score = $total_posts > 0 ? round(($healthy_posts / $total_posts) * 100) : 0;
?>

<div class="row g-4 mb-4">
    <!-- Health Score -->
    <div class="col-md-4">
        <div class="stat-card modern-card <?= $health_score > 79 ? 'bg-light-mint' : ($health_score > 49 ? 'bg-light-orange' : 'bg-light-purple') ?>">
            <div class="stat-text">
                <h2><?= $health_score ?>%</h2>
                <p>Website SEO Health</p>
                <div class="progress mt-2" style="height: 6px; background: rgba(0,0,0,0.1);">
                    <div class="progress-bar <?= $health_score > 79 ? 'bg-success' : ($health_score > 49 ? 'bg-warning' : 'bg-danger') ?>" role="progressbar" style="width: <?= $health_score ?>%;" aria-valuenow="<?= $health_score ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
            </div>
            <div class="stat-icon-circled <?= $health_score > 79 ? '' : 'orange' ?>">
                <i class="fa-solid fa-heart-pulse"></i>
            </div>
        </div>
    </div>
    <!-- Posts Checked -->
    <div class="col-md-4">
        <div class="stat-card modern-card bg-white">
            <div class="stat-text">
                <h2><?= $total_posts ?></h2>
                <p>Total Posts Scanned</p>
            </div>
            <div class="stat-icon-circled blue"><i class="fa-solid fa-list-check"></i></div>
        </div>
    </div>
    <!-- Issues Found -->
    <div class="col-md-4">
        <div class="stat-card modern-card bg-white">
            <div class="stat-text">
                <h2 class="text-danger"><?= $issues_count ?></h2>
                <p>SEO Issues Found</p>
            </div>
            <div class="stat-icon-circled" style="color:#ef4444;"><i class="fa-solid fa-triangle-exclamation"></i></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
    <div class="card-header bg-white border-0 pt-4 pb-3">
        <h4 class="fw-bold m-0"><i class="fa-solid fa-bug text-danger me-2"></i> Action Required (<?= $posts_with_issues ?> Posts)</h4>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 35%;">Post Title</th>
                    <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 10%;">Status</th>
                    <th class="py-3 px-4 text-secondary small text-uppercase fw-bold" style="width: 45%;">SEO Issues Detected</th>
                    <th class="py-3 px-4 text-secondary small text-uppercase fw-bold text-end" style="width: 10%;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($posts) > 0): ?>
                    <?php foreach ($posts as $post): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($post['title']) ?></div>
                                <a href="../<?= htmlspecialchars($post['slug']) ?>" target="_blank" class="small text-primary text-decoration-none">/<?= htmlspecialchars($post['slug']) ?> <i class="fa-solid fa-arrow-up-right-from-square ms-1" style="font-size: 0.7rem;"></i></a>
                            </td>
                            <td class="px-4 py-3">
                                <span class="badge rounded-pill fw-bold <?= $post['status'] == 'Published' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> px-3">
                                    <?= $post['status'] ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <ul class="m-0 ps-3" style="color: #ef4444; font-size: 0.85rem; font-weight: 500;">
                                    <?php foreach ($post['issues'] as $issue): ?>
                                        <li class="mb-1"><?= $issue ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <a href="index.php?page=blog-edit&id=<?= $post['id'] ?>" class="btn btn-sm btn-primary fw-semibold shadow-sm px-3"><i class="fa-solid fa-wand-magic-sparkles me-2"></i> Fix SEO</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan='4' class='text-center py-5 text-success fw-bold'><i class="fa-solid fa-check-circle fa-2x mb-3 d-block"></i> Great job! No SEO issues found in your posts.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
