<?php
// Sidebar include — used by index.php
$page = $page ?? 'inbox';

// Unread count
$unreadCount = 0;
try {
    $unreadCount = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE is_read = 0 AND status = 'open'")->fetchColumn();
} catch (Throwable $e) {}

$navItems = [
    'inbox'    => ['icon' => 'fa-solid fa-inbox',           'tip' => 'Enquiries',  'badge' => $unreadCount],
    'pipeline' => ['icon' => 'fa-solid fa-layer-group',     'tip' => 'Pipeline',   'badge' => 0],
    'tasks'    => ['icon' => 'fa-solid fa-clipboard-check', 'tip' => 'Tasks',      'badge' => 0],
    'reports'  => ['icon' => 'fa-solid fa-chart-line',      'tip' => 'Reports',    'badge' => 0],
    'bots'     => ['icon' => 'fa-solid fa-robot',           'tip' => 'Bots',       'badge' => 0],
    'settings' => ['icon' => 'fa-solid fa-gear',            'tip' => 'Settings',   'badge' => 0],
];
?>
<aside class="cb-sidebar">
    <a href="index.php?page=inbox" class="cb-sidebar-logo" title="LVP Renewables Admin" style="background: white; padding: 5px;">
        <img src="../assets/images/lvp_logo.png" alt="LVP Logo" style="width: 100%; height: auto; border-radius: 6px; object-fit: contain;">
    </a>

    <nav class="cb-nav">
        <?php foreach ($navItems as $key => $item): ?>
        <a href="index.php?page=<?= $key ?>"
           class="cb-nav-item <?= $page === $key ? 'active' : '' ?>"
           data-tip="<?= htmlspecialchars($item['tip']) ?>">
            <i class="<?= $item['icon'] ?>"></i>
            <?php if ($item['badge'] > 0): ?>
            <span class="cb-badge" title="<?= $item['badge'] ?> unread"></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </nav>

    <div class="cb-sidebar-bottom">
        <a href="index.php?page=settings"
           class="cb-nav-item <?= $page === 'settings' ? 'active' : '' ?>"
           data-tip="Help">
            <i class="fa-solid fa-circle-info"></i>
        </a>
        <a href="logout.php" class="cb-nav-item" data-tip="Logout"
           style="color:rgba(239,68,68,0.6);"
           onclick="return confirm('Are you sure you want to logout?')">
            <i class="fa-solid fa-arrow-right-from-bracket"></i>
        </a>
    </div>
</aside>
