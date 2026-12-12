<?php
$active_tab = $_GET['tab'] ?? 'contact';

// Unread counts for badges
try {
    $unreadContact = $pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE is_read = 0")->fetchColumn();
    $unreadProduct = $pdo->query("SELECT COUNT(*) FROM product_queries WHERE is_read = 0")->fetchColumn();
} catch (Throwable $e) {
    $unreadContact = $unreadProduct = 0;
}
?>

<!-- Tab Nav -->
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
    <ul class="nav nav-tabs" role="tablist" style="border:none; gap:8px;">
        <li class="nav-item">
            <a class="nav-link <?= $active_tab === 'contact' ? 'active' : '' ?>"
               href="index.php?page=inquiries&tab=contact"
               style="border-radius:8px; font-weight:600; display:flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-envelope"></i> Contact Inquiries
                <?php if ($unreadContact > 0): ?>
                        <span style="background:#ef4444; color:white; border-radius:999px; font-size:0.7rem; padding:1px 8px; font-weight:700;"><?= $unreadContact ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab === 'product' ? 'active' : '' ?>"
               href="index.php?page=inquiries&tab=product"
               style="border-radius:8px; font-weight:600; display:flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-cart-shopping"></i> Product Queries
                <?php if ($unreadProduct > 0): ?>
                        <span style="background:#ef4444; color:white; border-radius:999px; font-size:0.7rem; padding:1px 8px; font-weight:700;"><?= $unreadProduct ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>
    <!-- Mark All Read -->
    <a href="index.php?page=inquiries&tab=<?= $active_tab ?>&mark_all_read=1"
       style="font-size:0.85rem; color:#10b981; font-weight:600; text-decoration:none; display:flex; align-items:center; gap:5px;">
        <i class="fa-solid fa-check-double"></i> Mark All as Read
    </a>
</div>

<?php if ($active_tab === 'contact'): ?>
    <div class="card" style="overflow:hidden;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <h3 class="card-title">Contact Form Submissions</h3>
            <span style="font-size:0.85rem; color:var(--text-secondary);">
                <?= $unreadContact ?> unread
            </span>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:5%;"></th>
                        <th>Date</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Subject</th>
                        <th>Message</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    try {
                        $stmt = $pdo->query("SELECT * FROM contact_inquiries ORDER BY is_read ASC, created_at DESC");
                        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        if (count($rows) > 0) {
                            foreach ($rows as $row) {
                                $isUnread = !$row['is_read'];
                                $rowStyle = $isUnread ? 'background:#fffbeb; font-weight:600;' : '';
                                $msg = mb_strlen($row['message'] ?? '') > 70 ? mb_substr($row['message'], 0, 70) . '…' : ($row['message'] ?? '');
                                ?>
                                            <tr style="<?= $rowStyle ?>">
                                                <td>
                                                    <?php if ($isUnread): ?>
                                                            <span style="width:9px;height:9px;border-radius:50%;background:#ef4444;display:inline-block;" title="Unread"></span>
                                                    <?php else: ?>
                                                            <span style="width:9px;height:9px;border-radius:50%;background:#d1d5db;display:inline-block;" title="Read"></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="white-space:nowrap; font-size:0.82rem;">
                                                    <?= date('d M Y', strtotime($row['created_at'])) ?><br>
                                                    <span style="color:var(--text-secondary); font-size:0.75rem;"><?= date('g:i A', strtotime($row['created_at'])) ?></span>
                                                </td>
                                                <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                                <td style="font-size:0.85rem;">
                                                    <a href="mailto:<?= htmlspecialchars($row['email']) ?>" style="color:inherit; text-decoration:none;">
                                                        <?= htmlspecialchars($row['email']) ?>
                                                    </a>
                                                </td>
                                                <td style="font-size:0.85rem;">
                                                    <a href="tel:<?= htmlspecialchars($row['phone']) ?>" style="color:inherit; text-decoration:none;">
                                                        <?= htmlspecialchars($row['phone']) ?>
                                                    </a>
                                                </td>
                                                <td style="font-size:0.85rem;"><?= htmlspecialchars($row['subject']) ?></td>
                                                <td style="font-size:0.85rem; color:var(--text-secondary); max-width:200px;"><?= htmlspecialchars($msg) ?></td>
                                                <td>
                                                    <?php if ($isUnread): ?>
                                                            <a href="index.php?page=inquiries&tab=contact&mark_read=<?= $row['id'] ?>"
                                                               style="font-size:0.8rem; color:#10b981; white-space:nowrap; text-decoration:none; font-weight:600;">
                                                                <i class="fa-solid fa-check"></i> Mark Read
                                                            </a>
                                                    <?php else: ?>
                                                            <span style="font-size:0.78rem; color:#94a3b8;">✓ Read</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php
                            }
                        } else {
                            echo "<tr><td colspan='8' class='text-center text-muted' style='padding:40px;'>No contact inquiries yet.</td></tr>";
                        }
                    } catch (PDOException $e) {
                        echo "<tr><td colspan='8' class='text-center text-danger'>Error: " . htmlspecialchars($e->getMessage()) . "</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>

    <div class="card" style="overflow:hidden;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <h3 class="card-title">Product Page Inquiries</h3>
            <span style="font-size:0.85rem; color:var(--text-secondary);"><?= $unreadProduct ?> unread</span>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:5%;"></th>
                        <th>Date</th>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Address</th>
                        <th>Referral</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    try {
                        $stmt = $pdo->query("SELECT * FROM product_queries ORDER BY is_read ASC, created_at DESC");
                        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        if (count($rows) > 0) {
                            foreach ($rows as $row) {
                                $isUnread = !$row['is_read'];
                                $rowStyle = $isUnread ? 'background:#fffbeb; font-weight:600;' : '';
                                ?>
                                            <tr style="<?= $rowStyle ?>">
                                                <td>
                                                    <?php if ($isUnread): ?>
                                                            <span style="width:9px;height:9px;border-radius:50%;background:#ef4444;display:inline-block;" title="Unread"></span>
                                                    <?php else: ?>
                                                            <span style="width:9px;height:9px;border-radius:50%;background:#d1d5db;display:inline-block;" title="Read"></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="white-space:nowrap; font-size:0.82rem;">
                                                    <?= date('d M Y', strtotime($row['created_at'])) ?><br>
                                                    <span style="color:var(--text-secondary); font-size:0.75rem;"><?= date('g:i A', strtotime($row['created_at'])) ?></span>
                                                </td>
                                                <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                                <td style="font-size:0.85rem;">
                                                    <a href="tel:<?= htmlspecialchars($row['phone']) ?>" style="color:inherit; text-decoration:none;">
                                                        <?= htmlspecialchars($row['phone']) ?>
                                                    </a>
                                                </td>
                                                <td style="font-size:0.85rem;"><?= htmlspecialchars($row['address'] ?? '—') ?></td>
                                                <td style="font-size:0.85rem;"><?= htmlspecialchars($row['referral'] ?? '—') ?></td>
                                                <td>
                                                    <?php if ($isUnread): ?>
                                                            <a href="index.php?page=inquiries&tab=product&mark_read=<?= $row['id'] ?>"
                                                               style="font-size:0.8rem; color:#10b981; white-space:nowrap; text-decoration:none; font-weight:600;">
                                                                <i class="fa-solid fa-check"></i> Mark Read
                                                            </a>
                                                    <?php else: ?>
                                                            <span style="font-size:0.78rem; color:#94a3b8;">✓ Read</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php
                            }
                        } else {
                            echo "<tr><td colspan='7' class='text-center text-muted' style='padding:40px;'>No product queries yet.</td></tr>";
                        }
                    } catch (PDOException $e) {
                        echo "<tr><td colspan='7' class='text-center text-danger'>Error: " . htmlspecialchars($e->getMessage()) . "</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
