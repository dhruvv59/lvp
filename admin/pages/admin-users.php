<?php
require_permission('admins.manage');

$flash = '';
$flashType = 'success';
$csrfToken = csrf_token();
$currentAdminId = (int)($_SESSION['admin_id'] ?? 0);

$roles = $pdo->query("SELECT id, role_slug, role_name, is_active FROM admin_roles ORDER BY role_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$rolesById = [];
foreach ($roles as $roleRow) {
    $rolesById[(int)$roleRow['id']] = $roleRow;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_admin') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $roleId = (int)($_POST['role_id'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash = 'Please enter a valid name and email address.';
            $flashType = 'danger';
        } elseif (!isset($rolesById[$roleId])) {
            $flash = 'Please select a valid role.';
            $flashType = 'danger';
        } else {
            $existsStmt = $pdo->prepare("SELECT id FROM admins WHERE email = ? LIMIT 1");
            $existsStmt->execute([$email]);
            if ($existsStmt->fetch()) {
                $flash = 'This email already exists.';
                $flashType = 'warning';
            } else {
                $insertStmt = $pdo->prepare("INSERT INTO admins (name, email, password, is_active, role_id)
                    VALUES (?, ?, 'otp-only', ?, ?)");
                $insertStmt->execute([$name, $email, $isActive, $roleId]);
                $newAdminId = (int)$pdo->lastInsertId();
                ActivityLogger::log(
                    'admin_user_created',
                    'Security',
                    "Admin user '{$name}' created with role '" . ($rolesById[$roleId]['role_slug'] ?? 'unknown') . "'",
                    $newAdminId,
                    $name
                );
                $flash = 'Admin user created successfully.';
                $flashType = 'success';
            }
        }
    } elseif ($action === 'update_admin') {
        $adminId = (int)($_POST['admin_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $name = trim((string)($_POST['name'] ?? ''));

        if ($adminId <= 0 || !isset($rolesById[$roleId])) {
            $flash = 'Invalid user update request.';
            $flashType = 'danger';
        } else {
            $userStmt = $pdo->prepare("SELECT id, name, email, role_id, is_active FROM admins WHERE id = ? LIMIT 1");
            $userStmt->execute([$adminId]);
            $existing = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                $flash = 'Admin user not found.';
                $flashType = 'danger';
            } else {
                if ($adminId === $currentAdminId && $isActive === 0) {
                    $flash = 'You cannot deactivate your own account.';
                    $flashType = 'warning';
                } else {
                    $updateStmt = $pdo->prepare("UPDATE admins SET name = ?, role_id = ?, is_active = ? WHERE id = ?");
                    $updateStmt->execute([
                        $name !== '' ? $name : $existing['name'],
                        $roleId,
                        $isActive,
                        $adminId
                    ]);
                    if ($isActive === 0) {
                        $pdo->prepare("UPDATE admins SET remember_token = NULL WHERE id = ?")->execute([$adminId]);
                    }
                    ActivityLogger::log(
                        'admin_user_updated',
                        'Security',
                        "Admin user '{$existing['email']}' updated (role/status/name).",
                        $adminId,
                        (string)$existing['email']
                    );
                    $flash = 'Admin user updated successfully.';
                    $flashType = 'success';
                }
            }
        }
    } elseif ($action === 'delete_admin') {
        $adminId = (int)($_POST['admin_id'] ?? 0);
        if ($adminId <= 0) {
            $flash = 'Invalid delete request.';
            $flashType = 'danger';
        } elseif ($adminId === $currentAdminId) {
            $flash = 'You cannot delete your own account.';
            $flashType = 'warning';
        } else {
            $rowStmt = $pdo->prepare("SELECT id, name, email FROM admins WHERE id = ? LIMIT 1");
            $rowStmt->execute([$adminId]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $flash = 'User not found.';
                $flashType = 'danger';
            } else {
                $delStmt = $pdo->prepare("DELETE FROM admins WHERE id = ?");
                $delStmt->execute([$adminId]);
                ActivityLogger::log(
                    'admin_user_deleted',
                    'Security',
                    "Admin user '{$row['email']}' deleted.",
                    $adminId,
                    (string)$row['email']
                );
                $flash = 'Admin user deleted successfully.';
                $flashType = 'success';
            }
        }
    }
}

$adminsStmt = $pdo->query("SELECT a.id, a.name, a.email, a.is_active, a.created_at, a.role_id, r.role_slug, r.role_name
    FROM admins a
    LEFT JOIN admin_roles r ON r.id = a.role_id
    ORDER BY a.created_at DESC");
$admins = $adminsStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">Admin Users & Role Assignment</h3>
    </div>
    <div class="card-body" style="padding:18px;">
        <?php if ($flash !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flashType) ?>" role="alert"><?= htmlspecialchars($flash) ?></div>
        <?php endif; ?>

        <form method="POST" class="row g-3 align-items-end" style="background:#f8fafc;padding:14px;border:1px solid #e5e7eb;border-radius:10px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="create_admin">
            <div class="col-md-3">
                <label class="form-label">Full Name</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Role</label>
                <select name="role_id" class="form-select" required>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= (int)$role['id'] ?>"><?= htmlspecialchars($role['role_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" id="newAdminActive" value="1" checked>
                    <label class="form-check-label" for="newAdminActive">Active</label>
                </div>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">Add Admin</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Existing Admin Users</h3>
        <span class="small text-muted">Total: <?= (int)count($admins) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th style="min-width: 320px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($admins) === 0): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No admin users found.</td></tr>
                <?php else: ?>
                    <?php foreach ($admins as $admin): ?>
                        <?php $isSelf = ((int)$admin['id'] === $currentAdminId); ?>
                        <tr>
                            <td><strong><?= htmlspecialchars((string)$admin['name']) ?></strong></td>
                            <td><?= htmlspecialchars((string)$admin['email']) ?></td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($admin['role_name'] ?? 'Unassigned')) ?></span>
                            </td>
                            <td>
                                <?php if ((int)$admin['is_active'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger">Disabled</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars(date('d M Y', strtotime((string)$admin['created_at']))) ?></td>
                            <td>
                                <form method="POST" class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_admin">
                                    <input type="hidden" name="admin_id" value="<?= (int)$admin['id'] ?>">
                                    <input type="text" name="name" class="form-control form-control-sm" style="max-width:130px;" value="<?= htmlspecialchars((string)$admin['name']) ?>" required>
                                    <select name="role_id" class="form-select form-select-sm" style="max-width:150px;">
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= (int)$role['id'] ?>" <?= ((int)$admin['role_id'] === (int)$role['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars((string)$role['role_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label class="d-flex align-items-center gap-1 small">
                                        <input type="checkbox" name="is_active" value="1" <?= ((int)$admin['is_active'] === 1) ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>>
                                        Active
                                    </label>
                                    <?php if ($isSelf): ?>
                                        <input type="hidden" name="is_active" value="1">
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                                </form>

                                <?php if (!$isSelf): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this admin user permanently?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete_admin">
                                        <input type="hidden" name="admin_id" value="<?= (int)$admin['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete User</button>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted">Current account</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
