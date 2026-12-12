<?php
require_permission('settings.manage');

$settingsCsrf = csrf_token();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();
}

// Handle Add Admin
if (isset($_POST['add_admin'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    
    // Check if exists
    $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $msg = "Email already exists!";
        $class = "text-danger";
    } else {
        // Insert (Password is null initially, or we set a dummy one, not needed for OTP login)
        $stmt = $pdo->prepare("INSERT INTO admins (name, email, password, is_active) VALUES (?, ?, 'otp-only', 1)");
        $stmt->execute([$name, $email]);
        $newId = (int)$pdo->lastInsertId();
        ActivityLogger::log('admin_added', 'Settings', "New admin '$name' ($email) added", $newId, $name);
        $msg = "New Admin ($email) added successfully.";
        $class = "text-success";
    }
}

// Handle Delete
if (isset($_POST['delete_id'])) {
    $delId = (int)$_POST['delete_id'];
    // Get name for log
    $delRow = $pdo->prepare("SELECT name, email FROM admins WHERE id = ?");
    $delRow->execute([$delId]);
    $delAdmin = $delRow->fetch();
    $delLabel = $delAdmin ? $delAdmin['name'] . ' (' . $delAdmin['email'] . ')' : "Admin #$delId";

    $del = $pdo->prepare("DELETE FROM admins WHERE id = ?");
    $del->execute([$delId]);
    ActivityLogger::log('admin_removed', 'Settings', "Admin access revoked for $delLabel", $delId, $delLabel);
    echo "<script>window.location.href='index.php?page=settings';</script>";
}
?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Manage Admin Access</h3>
        <p class="card-subtitle">Only emails listed here can receive OTPs to login.</p>
    </div>
    
    <div class="card-body" style="padding: 2rem;">
        <?php if (isset($msg)): ?>
            <div class="<?= $class ?>" style="margin-bottom: 15px; font-weight: 500;"><?= $msg ?></div>
        <?php endif; ?>

        <!-- Add Form -->
        <form method="POST" style="background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 30px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($settingsCsrf) ?>">
            <h4 style="margin-bottom: 15px;">Add New Admin</h4>
            <div style="display: flex; gap: 15px;">
                <input type="text" name="name" class="form-control" placeholder="Full Name" required>
                <input type="email" name="email" class="form-control" placeholder="Email Address" required>
                <button type="submit" name="add_admin" class="btn-primary" style="white-space: nowrap;">Add Access</button>
            </div>
        </form>

        <div class="alert alert-info">
            For role assignment and secure admin management, use <a href="index.php?page=admin-users">Admin Users</a>.
        </div>

        <!-- List -->
        <div class="table-responsive">
            <table class="table modern-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Fetch admins with their last login time
                    $admins = $pdo->query("
                        SELECT a.*,
                            (SELECT login_time FROM admin_login_history
                             WHERE status = 'Success'
                               AND (
                                   admin_id = a.id
                                   OR (admin_id IS NULL AND admin_name = a.name)
                               )
                             ORDER BY login_time DESC LIMIT 1) as last_login
                        FROM admins a ORDER BY a.created_at DESC
                    ")->fetchAll();
                    foreach ($admins as $admin):
                    ?>
                    <tr>
                        <td style="font-weight: 600;"><?= htmlspecialchars($admin['name']) ?></td>
                        <td><?= htmlspecialchars($admin['email']) ?></td>
                        <td>
                            <?php if (!empty($admin['last_login'])): ?>
                                <span style="font-size:0.85rem;">
                                    <i class="fa-regular fa-clock" style="color:#10b981; margin-right:4px;"></i>
                                    <?= date('d M Y, g:i A', strtotime($admin['last_login'])) ?>
                                </span>
                            <?php else: ?>
                                <span style="color: #94a3b8; font-size:0.85rem;">Never logged in</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$admin['id'] !== (int)($_SESSION['admin_id'] ?? 0)): // Prevent self-delete ?>
                                <form method="POST" style="display:inline-block;" onsubmit="return confirm('Revoke access for this user?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($settingsCsrf) ?>">
                                    <input type="hidden" name="delete_id" value="<?= (int)$admin['id'] ?>">
                                    <button type="submit" style="border:none;background:none;color:#dc2626;text-decoration:none;font-size:0.9rem;">
                                        <i class="fa-solid fa-trash"></i> Revoke
                                    </button>
                                </form>
                            <?php else: ?>
                                <span style="font-size: 0.8rem; color: #94a3b8;">Current</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

