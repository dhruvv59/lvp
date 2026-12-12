<?php
require_once __DIR__ . '/config.php';
cbCheckLogin();

$page = trim((string)($_GET['page'] ?? 'inbox'));
$allowed = ['inbox', 'pipeline', 'tasks', 'reports', 'bots', 'settings'];
if (!in_array($page, $allowed, true)) $page = 'inbox';

$user = cbCurrentUser();
$pageFile = __DIR__ . "/pages/{$page}.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chatbot Admin — <?= ucfirst($page) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css?v=<?= time() ?>">
</head>
<body>
<div id="cb-toasts"></div>

<div class="app-container">
    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <div class="cb-main">
        <?php include __DIR__ . '/includes/header.php'; ?>

        <div class="cb-content">
            <?php
            if (file_exists($pageFile)) {
                include $pageFile;
            } else {
                echo "<div class='page-wrapper'><div class='cb-card'><div class='cb-card-body'>Page not found: {$page}</div></div></div>";
            }
            ?>
        </div>
    </div>
</div>

<!-- Global JS -->
<script>
const CB_BASE = '<?= CB_BASE_URL ?>';
const CB_CSRF = '<?= cbCsrfToken() ?>';

// Toast notifications
function cbToast(msg, type = 'success', duration = 3500) {
    const icons = { success: 'fa-circle-check', error: 'fa-circle-xmark', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
    const t = document.createElement('div');
    t.className = `cb-toast ${type}`;
    t.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><span>${msg}</span>`;
    document.getElementById('cb-toasts').appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 300); }, duration);
}

// Star toggle
document.addEventListener('click', function(e) {
    const star = e.target.closest('.lead-star');
    if (!star) return;
    const leadId = star.dataset.id;
    const isStarred = star.classList.contains('active');
    star.classList.toggle('active');
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'star', id: leadId, starred: !isStarred, csrf_token: CB_CSRF })
    });
});

// Modal close on backdrop click
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('cb-modal-backdrop')) {
        e.target.remove();
    }
});

function cbModal(html) {
    const backdrop = document.createElement('div');
    backdrop.className = 'cb-modal-backdrop';
    backdrop.innerHTML = `<div class="cb-modal">${html}</div>`;
    document.body.appendChild(backdrop);
    return backdrop;
}

function cbConfirm(msg, callback) {
    const m = cbModal(`
        <h3 style="margin-top:0;font-size:1.1rem;">Confirm Action</h3>
        <p style="color:var(--text-muted);font-size:0.95rem;margin-bottom:20px;">${msg}</p>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" id="cbConfirmBtn">OK</button>
        </div>
    `);
    m.querySelector('#cbConfirmBtn').addEventListener('click', () => {
        m.remove();
        if (callback) callback();
    });
}

function cbPrompt(title, defaultValue = '') {
    return new Promise(resolve => {
        const m = cbModal(`
            <h3 style="margin-top:0;font-size:1.1rem;">${title}</h3>
            <div class="cb-form-group" style="margin:15px 0 20px 0;">
                <input type="text" class="cb-input" id="cbPromptInput" style="width:100%;" autocomplete="off">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button class="btn btn-ghost" id="cbPromptCancel">Cancel</button>
                <button class="btn btn-primary" id="cbPromptOk">OK</button>
            </div>
        `);
        const input = m.querySelector('#cbPromptInput');
        input.value = defaultValue;
        input.focus();
        if(defaultValue) input.select();
        
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                m.remove();
                resolve(input.value);
            }
        });
        
        m.querySelector('#cbPromptCancel').addEventListener('click', () => {
            m.remove();
            resolve(null);
        });
        m.querySelector('#cbPromptOk').addEventListener('click', () => {
            m.remove();
            resolve(input.value);
        });
    });
}

// ─── Live Notification System ──────────────────────────────────────────────
const notifBtn = document.getElementById('cbBellBtn');
const notifDropdown = document.getElementById('cbNotifDropdown');
const notifBadge = document.getElementById('cbNotifBadge');
const notifList = document.getElementById('cbNotifList');
const markReadBtn = document.getElementById('cbMarkReadBtn');

if (notifBtn) {
    // Toggle dropdown
    notifBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        notifDropdown.classList.toggle('show');
    });

    // Close on click outside
    document.addEventListener('click', (e) => {
        if (!notifBtn.contains(e.target) && !notifDropdown.contains(e.target)) {
            notifDropdown.classList.remove('show');
        }
    });

    // Mark all as read
    if (markReadBtn) {
        markReadBtn.addEventListener('click', () => {
            fetch(`${CB_BASE}api/notifications.php?action=mark_read`)
            .then(r => r.json()).then(res => {
                if (res.success) {
                    notifBadge.style.display = 'none';
                    notifBadge.textContent = '0';
                    notifList.innerHTML = '<div class="cb-notif-empty">No new notifications</div>';
                }
            });
        });
    }

    let lastNotifCount = 0;
    // Fetch live notifications
    function fetchNotifications() {
        fetch(`${CB_BASE}api/notifications.php`)
        .then(r => r.json()).then(res => {
            if (res.success) {
                if (res.count > lastNotifCount && lastNotifCount !== 0) {
                    cbToast('You have a new message/enquiry!', 'info');
                    
                    // Optional sound alert (Ting)
                    try {
                        const audio = new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3');
                        audio.play().catch(e => {});
                    } catch(e) {}
                    
                    // Auto-refresh inbox if currently on inbox page and no lead is selected
                    const urlParams = new URLSearchParams(window.location.search);
                    if (urlParams.get('page') === 'inbox' && !urlParams.get('lead')) {
                        // Soft reload
                        setTimeout(() => window.location.reload(), 1500);
                    }
                }
                lastNotifCount = res.count;

                if (res.count > 0) {
                    notifBadge.style.display = 'flex';
                    notifBadge.textContent = res.count > 99 ? '99+' : res.count;
                    
                    let html = '';
                    res.leads.forEach(lead => {
                        const d = new Date(lead.created_at);
                        const timeStr = d.toLocaleDateString() + ' ' + d.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                        html += `
                            <a href="index.php?page=inbox&lead=${lead.id}" class="cb-notif-item">
                                <div class="cb-notif-title"><span>${lead.name}</span> <span class="cb-notif-time">${timeStr}</span></div>
                                <div class="cb-notif-desc">${lead.interest ? 'Interest: ' + lead.interest : 'New Enquiry'}</div>
                            </a>
                        `;
                    });
                    if (res.count > 5) {
                        html += `<a href="index.php?page=inbox" class="cb-notif-item" style="text-align:center;color:var(--teal);font-weight:600;">View all ${res.count}</a>`;
                    }
                    notifList.innerHTML = html;
                } else {
                    notifBadge.style.display = 'none';
                    notifBadge.textContent = '0';
                    notifList.innerHTML = '<div class="cb-notif-empty">No new notifications</div>';
                }
            }
        }).catch(() => {});
    }

    // Fetch immediately on load, then poll every 10 seconds for real-time feel
    fetchNotifications();
    setInterval(fetchNotifications, 10000);
}
</script>
</body>
</html>
