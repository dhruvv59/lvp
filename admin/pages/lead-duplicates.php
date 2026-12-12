<?php
require_permission('leads.view');

$dupCsrf = csrf_token();
$mergeMsg = '';
$mergeOk = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['merge_action'] ?? '') === 'merge_duplicate_leads') {
    require_csrf_token_from_post();
    $keep = (int)($_POST['keep_id'] ?? 0);
    $drop = (int)($_POST['drop_id'] ?? 0);
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($keep > 0 && $drop > 0 && $keep !== $drop && $adminId > 0) {
        $sa = $pdo->prepare('SELECT * FROM quote_requests WHERE id = ?');
        $sa->execute([$keep]);
        $ra = $sa->fetch(PDO::FETCH_ASSOC);
        $sb = $pdo->prepare('SELECT * FROM quote_requests WHERE id = ?');
        $sb->execute([$drop]);
        $rb = $sb->fetch(PDO::FETCH_ASSOC);
        if ($ra && $rb) {
            $ea = strtolower(trim((string)($ra['email'] ?? '')));
            $eb = strtolower(trim((string)($rb['email'] ?? '')));
            if ($ea !== '' && $ea === $eb) {
                try {
                    $pdo->beginTransaction();
                    $snap = json_encode(['kept' => $ra, 'removed' => $rb], JSON_UNESCAPED_UNICODE);
                    try {
                        $pdo->prepare('UPDATE lead_notes SET quote_request_id = ? WHERE quote_request_id = ?')->execute([$keep, $drop]);
                    } catch (Throwable $e) {
                        // lead_notes may be empty
                    }
                    $pdo->prepare('DELETE FROM quote_requests WHERE id = ?')->execute([$drop]);
                    $pdo->prepare('INSERT INTO lead_merge_audit (admin_id, kept_quote_request_id, merged_quote_request_id, snapshot_json) VALUES (?, ?, ?, ?)')
                        ->execute([$adminId, $keep, $drop, $snap]);
                    $pdo->commit();
                    ActivityLogger::log('lead_merge', 'Leads', "Merged lead #{$drop} into #{$keep}", $keep, '');
                    $mergeMsg = 'Merge completed. Duplicate row removed; notes repointed to the kept lead.';
                    $mergeOk = true;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $mergeMsg = 'Merge failed: ' . $e->getMessage();
                }
            } else {
                $mergeMsg = 'Emails do not match — merge blocked.';
            }
        } else {
            $mergeMsg = 'One or both leads were not found.';
        }
    }
}

$groups = [];
try {
    $groups = $pdo->query("SELECT LOWER(TRIM(email)) AS em, COUNT(*) AS c,
        GROUP_CONCAT(id ORDER BY id SEPARATOR ',') AS ids
        FROM quote_requests WHERE email IS NOT NULL AND TRIM(email) <> ''
        GROUP BY LOWER(TRIM(email)) HAVING c > 1 ORDER BY c DESC LIMIT 80")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $groups = [];
}
?>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-transparent border-0 pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h4 class="fw-bold mb-0">Duplicate leads (by email)</h4>
        <a href="index.php?page=leads" class="btn btn-sm btn-outline-secondary">← Leads</a>
    </div>
    <div class="card-body">
        <?php if ($mergeMsg !== ''): ?>
            <div class="alert alert-<?= $mergeOk ? 'success' : 'danger' ?>"><?= htmlspecialchars($mergeMsg) ?></div>
        <?php endif; ?>
        <p class="text-muted small">Choose the lead ID to <strong>keep</strong> (primary record). The other row is deleted after moving notes. An audit snapshot is stored in <code>lead_merge_audit</code>.</p>

        <?php if (!$groups): ?>
            <p class="text-muted mb-0">No duplicate email groups found.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Email</th>
                            <th>Count</th>
                            <th>IDs</th>
                            <th>Merge</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($groups as $g): ?>
                        <?php
                        $ids = array_map('intval', explode(',', (string)$g['ids']));
                        $ids = array_values(array_filter($ids, function ($v) {
                            return $v > 0;
                        }));
                        if (count($ids) < 2) {
                            continue;
                        }
                        $idA = $ids[0];
                        $idB = $ids[1];
                        ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$g['em']) ?></td>
                            <td><?= (int)$g['c'] ?></td>
                            <td><code><?= htmlspecialchars(implode(', ', $ids)) ?></code></td>
                            <td>
                                <form method="post" class="d-flex flex-wrap gap-1 align-items-center">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($dupCsrf) ?>">
                                    <input type="hidden" name="merge_action" value="merge_duplicate_leads">
                                    <span class="small text-muted">Keep</span>
                                    <select name="keep_id" class="form-select form-select-sm" style="width:90px;">
                                        <?php foreach ($ids as $oid): ?>
                                            <option value="<?= (int)$oid ?>"><?= (int)$oid ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="small text-muted">Drop</span>
                                    <select name="drop_id" class="form-select form-select-sm" style="width:90px;">
                                        <?php foreach ($ids as $oid): ?>
                                            <option value="<?= (int)$oid ?>" <?= $oid === $idB ? 'selected' : '' ?>><?= (int)$oid ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Delete the dropped lead permanently?');">Merge</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
