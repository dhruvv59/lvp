<?php
// Header include — used by index.php
$user = cbCurrentUser();
$pageTitle = [
    'inbox'    => 'Enquiries',
    'pipeline' => 'Pipeline',
    'tasks'    => 'Tasks',
    'reports'  => 'Reports',
    'bots'     => 'Bots Manager',
    'settings' => 'Settings',
][$page ?? 'inbox'] ?? 'Dashboard';

$initials = strtoupper(substr($user['name'], 0, 1));
?>
<header class="cb-header">
    <span class="cb-header-title"><?= htmlspecialchars($pageTitle) ?></span>

    <div class="cb-search-wrap" style="margin-left: 20px;">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" class="cb-search" placeholder="Search enquiries..." id="globalSearch">
    </div>

    <div class="cb-header-actions">
        <div class="cb-notification-wrap">
            <div class="cb-icon-btn" title="Notifications" id="cbBellBtn">
                <i class="fa-solid fa-bell"></i>
                <span class="cb-badge" id="cbNotifBadge" style="display:none;">0</span>
            </div>
            
            <div class="cb-notif-dropdown" id="cbNotifDropdown">
                <div class="cb-notif-header">
                    <span>Notifications</span>
                    <button class="cb-mark-read" id="cbMarkReadBtn">Mark all as read</button>
                </div>
                <div class="cb-notif-list" id="cbNotifList">
                    <div class="cb-notif-empty">No new notifications</div>
                </div>
            </div>
        </div>

        <div class="cb-user-chip" onclick="window.location.href='index.php?page=settings'">
            <div class="cb-user-avatar"><?= htmlspecialchars($initials) ?></div>
            <span class="cb-user-name"><?= htmlspecialchars($user['name']) ?></span>
        </div>
    </div>
</header>
