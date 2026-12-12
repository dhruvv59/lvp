<header class="top-header">
    <?php
    $headerAdminId = (int)($_SESSION['admin_id'] ?? 0);
    $headerUnreadNotifications = 0;
    try {
        $headerUnreadNotifications = admin_unread_notification_count($headerAdminId);
    } catch (Throwable $e) {
        $headerUnreadNotifications = 0;
    }
    ?>
    <div class="header-left">
        <h2 class="page-title">
            <?php
            $page = $_GET['page'] ?? 'dashboard';
            $titles = [
                'dashboard'      => 'Dashboard Overview',
                'notifications'  => 'Notifications',
                'leads'          => 'Quote Requests',
                'leads-dashboard'=> 'Leads Delivery',
                'inquiries'      => 'Contact Inquiries',
                'blog'           => 'Blog Management',
                'blog-edit'      => 'Blog Editor',
                'categories'     => 'Categories',
                'testimonials'   => 'Customer Reviews',
                'scripts'        => 'Global Script Manager',
                'media'          => 'Media Library',
                'seo-audit'      => 'SEO Audit & Score',
                'blog-performance' => 'Blog Performance Dashboard',
                'visitor-analytics' => 'Visitor Analytics',
                'login-history'  => 'Admin Login History',
                'activity-log'   => 'Admin Activity Log',
                'auth-security'  => 'Auth Security Dashboard',
                'admin-users'    => 'Admin Users & Roles',
                'marketing-uploads' => 'Marketing Upload Activity',
            ];
            echo $titles[$page] ?? 'Dashboard';
            ?>
        </h2>
    </div>

    <div class="header-right user-profile">
        <div class="dropdown me-2">
            <button type="button" class="btn btn-light border-0 rounded-circle d-flex align-items-center justify-content-center position-relative" style="width: 40px; height: 40px; color: var(--text-secondary); background: transparent;" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" id="adminNotifBell" title="Notifications">
                <i class="fa-solid fa-bell"></i>
                <span id="adminNotifBadge" class="<?= $headerUnreadNotifications > 0 ? '' : 'd-none' ?>" style="position:absolute; top:2px; right:0; min-width:18px; height:18px; border-radius:999px; background:#ef4444; color:#fff; font-size:0.7rem; font-weight:700; display:flex; align-items:center; justify-content:center; padding:0 5px;"><?= (int)min(99, $headerUnreadNotifications) ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0" style="width:min(360px, 92vw); max-height:420px;">
                <div class="px-3 py-2 border-bottom small fw-bold text-secondary d-flex justify-content-between align-items-center">
                    <span>Notifications</span>
                    <a href="index.php?page=notifications" class="small">Full page</a>
                </div>
                <div id="adminNotifPanelBody" class="small" style="max-height:340px; overflow-y:auto;">
                    <div class="p-3 text-muted text-center">Open to load…</div>
                </div>
            </div>
        </div>
        <script>
        (function () {
            const bell = document.getElementById('adminNotifBell');
            const body = document.getElementById('adminNotifPanelBody');
            const badge = document.getElementById('adminNotifBadge');
            if (!bell || !body) return;

            function setBadge(n) {
                if (!badge) return;
                if (n > 0) {
                    badge.textContent = n > 99 ? '99+' : String(n);
                    badge.classList.remove('d-none');
                } else {
                    badge.classList.add('d-none');
                }
            }

            function escapeHtml(s) {
                return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            }

            let notifCsrf = '';

            function render(data) {
                if (!data || !data.ok) {
                    body.innerHTML = '<div class="p-3 text-danger">Could not load.</div>';
                    return;
                }
                notifCsrf = data.csrf || notifCsrf;
                setBadge(data.unread || 0);
                const items = data.items || [];
                if (!items.length) {
                    body.innerHTML = '<div class="p-3 text-muted text-center">No active notifications.</div>';
                    return;
                }
                body.innerHTML = items.map(function (it) {
                    const sev = it.severity || 'info';
                    const cls = sev === 'critical' ? 'danger' : (sev === 'warning' ? 'warning' : 'info');
                    const readBtn = it.is_read ? '' : '<button type="button" class="btn btn-link btn-sm p-0 me-2 notif-read" data-id="'+it.id+'">Read</button>';
                    const snzBtn = '<button type="button" class="btn btn-link btn-sm p-0 me-2 notif-snooze" data-id="'+it.id+'">Snooze 1h</button>';
                    const link = it.target_url ? '<a href="'+escapeHtml(it.target_url)+'" class="btn btn-link btn-sm p-0">Open</a>' : '';
                    return '<div class="border-bottom px-3 py-2 notif-item">' +
                        '<div class="d-flex justify-content-between"><span class="badge text-bg-'+cls+'">'+escapeHtml(sev)+'</span><span class="text-muted" style="font-size:0.7rem;">'+escapeHtml(it.updated_at||'')+'</span></div>' +
                        '<div class="fw-semibold mt-1">'+escapeHtml(it.title||'')+'</div>' +
                        '<div class="text-muted" style="font-size:0.8rem;">'+escapeHtml(it.message||'')+'</div>' +
                        '<div class="mt-1">'+readBtn+snzBtn+link+'</div></div>';
                }).join('');

                body.querySelectorAll('.notif-read').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const id = btn.getAttribute('data-id');
                        const fd = new FormData();
                        fd.append('csrf_token', notifCsrf);
                        fd.append('action', 'mark_read');
                        fd.append('notification_id', id);
                        fetch('api/notification-action.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function () { loadPanel(); });
                    });
                });
                body.querySelectorAll('.notif-snooze').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const id = btn.getAttribute('data-id');
                        const fd = new FormData();
                        fd.append('csrf_token', notifCsrf);
                        fd.append('action', 'snooze');
                        fd.append('notification_id', id);
                        fd.append('minutes', '60');
                        fetch('api/notification-action.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function () { loadPanel(); });
                    });
                });
            }

            function loadPanel() {
                fetch('api/notifications-panel.php', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(render)
                    .catch(function () { body.innerHTML = '<div class="p-3 text-danger">Network error.</div>'; });
            }

            bell.addEventListener('show.bs.dropdown', function () {
                loadPanel();
            });

            setInterval(loadPanel, 120000);
        })();
        </script>
        <button id="darkModeToggle" class="btn btn-light border-0 me-3 rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; color: var(--text-secondary); background: transparent;">
            <i class="fa-solid fa-moon"></i>
        </button>
        <div style="text-align: right;">
            <div style="font-weight: 600; font-size: 0.9rem;"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></div>
            <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars(get_admin_role_name()) ?></div>
        </div>
        <div class="user-avatar">
            <?= strtoupper(substr($_SESSION['admin_name'] ?? 'A', 0, 1)) ?>
        </div>
    </div>
</header>