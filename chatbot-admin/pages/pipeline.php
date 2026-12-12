<?php
// ─── Pipeline / Kanban Page ──────────────────────────────
$stages = ['New Enquiries', 'Contacting', 'Won', 'Lost'];
$stageDots = ['New Enquiries'=>'#3b82f6','Contacting'=>'#f59e0b','Won'=>'#10b981','Lost'=>'#ef4444'];
$stageBorder = ['New Enquiries'=>'#3b82f6','Contacting'=>'#f59e0b','Won'=>'#10b981','Lost'=>'#ef4444'];

$cards = [];
try {
    $rows = $cbPdo->query("SELECT * FROM chatbot_leads WHERE status != 'closed' OR stage IN ('Won','Lost') ORDER BY created_at DESC")->fetchAll();
    foreach ($rows as $r) {
        $s = $r['stage'] ?? 'New Enquiries';
        if (!in_array($s, $stages)) $s = 'New Enquiries';
        $cards[$s][] = $r;
    }
} catch (Throwable $e) {}

$lostReasons = [];
try {
    $lostReasons = $cbPdo->query("SELECT * FROM chatbot_lost_reasons ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) {}

$paths = [];
foreach ($cards as $stageCards) {
    foreach ($stageCards as $c) {
        $pt = trim($c['path_taken'] ?? '');
        if ($pt) $paths[$pt] = true;
    }
}
$paths = array_keys($paths);
sort($paths);

$avatarColors = ['#14b8a6','#3b82f6','#8b5cf6','#f59e0b','#ef4444','#10b981','#06b6d4','#ec4899'];
function getAvatarColorP($name) {
    global $avatarColors;
    return $avatarColors[crc32($name) % count($avatarColors)];
}
?>

<div class="pipeline-container">
    <!-- Toolbar -->
    <div class="pipeline-toolbar">
        <input type="text" class="tb-search" placeholder="Search by name, email..." id="kbSearch">
        <select class="form-control-cb" id="kbFilter" style="width:auto;padding:8px 12px;">
            <option value="">All Types</option>
            <?php foreach ($paths as $p): ?>
            <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-ghost btn-sm" id="btnSort" onclick="toggleSort()" data-order="desc"><i class="fa-solid fa-sort"></i> Newest first</button>
        <div style="margin-left:auto;display:flex;gap:8px;align-items:center;">
            <a href="api/export.php" class="btn btn-outline btn-sm" style="text-decoration:none;"><i class="fa-solid fa-download"></i> Export CSV</a>
            <div style="width:1px;height:24px;background:var(--border);margin:0 8px;"></div>
            <button class="btn btn-ghost btn-sm active" id="btnGrid" onclick="toggleView('grid')"><i class="fa-solid fa-table-cells"></i> Grid</button>
            <button class="btn btn-ghost btn-sm" id="btnList" onclick="toggleView('list')"><i class="fa-solid fa-list"></i> List</button>
        </div>
    </div>

    <!-- Kanban Board -->
    <div class="kanban-board" id="kanbanBoard">
        <?php foreach ($stages as $stage):
            $stageCards = $cards[$stage] ?? [];
            $count = count($stageCards);
            $dot = $stageDots[$stage];
            $border = $stageBorder[$stage];
            $totalVal = array_sum(array_column($stageCards, 'deal_value'));
        ?>
        <div class="kanban-col" data-stage="<?= htmlspecialchars($stage) ?>">
            <div class="kanban-col-header">
                <span class="kanban-col-title">
                    <span class="kanban-col-dot" style="background:<?= $dot ?>;"></span>
                    <?= htmlspecialchars($stage) ?>
                    <span class="kanban-col-count"><?= $count ?></span>
                </span>
                <span class="kanban-col-val">€<?= number_format($totalVal, 0) ?></span>
            </div>

            <div class="kanban-cards" id="col-<?= md5($stage) ?>"
                 ondragover="allowDrop(event)"
                 ondrop="dropCard(event, '<?= addslashes($stage) ?>')">

                <div class="kanban-drop-zone" id="dz-<?= md5($stage) ?>"></div>

                <?php foreach ($stageCards as $card):
                    $cname = $card['name'] ?: 'Unknown';
                    $cemail = $card['email'] ?: '';
                    $ctype = $card['path_taken'] ?: 'Enquiry';
                    $ctime = strtotime($card['created_at'] ?? $card['submitted_at'] ?? 'now');
                    $cval = number_format((float)($card['deal_value'] ?? 0), 0);
                    $cborder = $border;
                ?>
                <div class="kanban-card"
                     draggable="true"
                     data-id="<?= $card['id'] ?>"
                     data-stage="<?= htmlspecialchars($stage) ?>"
                     data-type="<?= htmlspecialchars($ctype) ?>"
                     data-time="<?= $ctime ?>"
                     ondragstart="dragStart(event)"
                     ondragend="dragEnd(event)"
                     onclick="window.location.href='index.php?page=inbox&lead=<?= $card['id'] ?>'"
                     style="border-left-color:<?= $cborder ?>;">
                    <div class="kcard-name"><?= htmlspecialchars($cname) ?></div>
                    <div class="kcard-email"><?= htmlspecialchars($cemail) ?></div>
                    <div style="display:flex;align-items:center;gap:6px;">
                        <span class="kcard-badge"><?= htmlspecialchars($ctype) ?></span>
                    </div>
                    <div class="kcard-footer">
                        <span class="kcard-value">€<?= $cval ?></span>
                        <div style="width:24px;height:24px;border-radius:50%;background:<?= getAvatarColorP($cname) ?>;display:flex;align-items:center;justify-content:center;color:white;font-size:10px;font-weight:700;">
                            <?= strtoupper(substr($cname,0,1)) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- List View -->
    <div class="pipeline-list-view" id="listView" style="display:none;background:var(--bg-white);border-radius:12px;border:1px solid var(--border);padding:10px;overflow-x:auto;">
        <table class="cb-table" style="min-width:1000px;">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Company</th>
                    <th>Enquiry Type</th>
                    <th>Stage</th>
                    <th>Date</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stages as $stage):
                    $stageCards = $cards[$stage] ?? [];
                    foreach ($stageCards as $card):
                        $ctype = $card['path_taken'] ?: 'Enquiry';
                        $ctime = strtotime($card['created_at'] ?? $card['submitted_at'] ?? 'now');
                ?>
                <tr class="list-row" onclick="window.location.href='index.php?page=inbox&lead=<?= $card['id'] ?>'" style="cursor:pointer;" data-type="<?= htmlspecialchars($ctype) ?>" data-time="<?= $ctime ?>">
                    <td><strong><?= htmlspecialchars($card['name'] ?: 'Unknown') ?></strong></td>
                    <td><?= htmlspecialchars($card['email'] ?: '') ?></td>
                    <td><?= htmlspecialchars($card['phone'] ?: '') ?></td>
                    <td><?= htmlspecialchars($card['company_name'] ?: '') ?></td>
                    <td><span class="badge badge-grey"><?= htmlspecialchars($card['path_taken'] ?: 'Enquiry') ?></span></td>
                    <td><span class="badge" style="background:<?= $stageDots[$stage] ?>;color:#fff;"><?= htmlspecialchars($stage) ?></span></td>
                    <td><?= date('M j, Y', strtotime($card['created_at'] ?? $card['submitted_at'] ?? 'now')) ?></td>
                    <td>€<?= number_format((float)($card['deal_value'] ?? 0), 2) ?></td>
                </tr>
                <?php endforeach; endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
let draggedId = null;

function toggleView(view) {
    if (view === 'grid') {
        document.getElementById('kanbanBoard').style.display = 'flex';
        document.getElementById('listView').style.display = 'none';
        document.getElementById('btnGrid').classList.add('active');
        document.getElementById('btnList').classList.remove('active');
    } else {
        document.getElementById('kanbanBoard').style.display = 'none';
        document.getElementById('listView').style.display = 'block';
        document.getElementById('btnGrid').classList.remove('active');
        document.getElementById('btnList').classList.add('active');
    }
}

function dragStart(e) {
    draggedId = e.currentTarget.dataset.id;
    e.currentTarget.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    document.querySelectorAll('.kanban-drop-zone').forEach(dz => dz.classList.add('drag-over'));
}

function dragEnd(e) {
    e.currentTarget.classList.remove('dragging');
    document.querySelectorAll('.kanban-drop-zone').forEach(dz => dz.classList.remove('drag-over'));
}

function allowDrop(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
}

function dropCard(e, stage) {
    e.preventDefault();
    if (!draggedId) return;

    if (stage === 'Lost') {
        const reasons = <?= json_encode(array_column($lostReasons, 'name')) ?>;
        let optionsHtml = '<option value="">Select a reason...</option>';
        reasons.forEach(r => optionsHtml += `<option value="${r}">${r}</option>`);
        
        const modal = cbModal(`
            <div class="cb-modal-header">
                <span class="cb-modal-title">Mark as Lost</span>
                <button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button>
            </div>
            <div class="form-group-cb">
                <label class="form-label-cb">Why was this deal lost?</label>
                <select class="form-control-cb" id="pipelineLostReasonSelect">
                    ${optionsHtml}
                </select>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
                <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
                <button class="btn btn-primary" style="background:var(--red);" onclick="confirmPipelineLost('${stage}')">Mark Lost</button>
            </div>
        `);
        return; // wait for modal confirm
    }

    executeMove(draggedId, stage, null);
    draggedId = null;
}

function confirmPipelineLost(stage) {
    const reason = document.getElementById('pipelineLostReasonSelect').value;
    if (!reason) { cbToast('Please select a reason', 'warning'); return; }
    document.querySelector('.cb-modal-backdrop')?.remove();
    executeMove(draggedId, stage, reason);
    draggedId = null;
}

function executeMove(id, stage, lostReason) {
    fetch(`${CB_BASE}api/pipeline.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'move', id: id, stage, lost_reason: lostReason, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) { cbToast(`Moved to ${stage}`, 'success'); setTimeout(() => window.location.href = 'index.php?page=pipeline', 600); }
        else cbToast(d.error || 'Error', 'error');
    });
}

// Search & Filter
function applyFilters() {
    const q = document.getElementById('kbSearch').value.toLowerCase();
    const type = document.getElementById('kbFilter').value;
    
    // Filter Kanban
    document.querySelectorAll('.kanban-card').forEach(card => {
        const text = card.textContent.toLowerCase();
        const cardType = card.dataset.type;
        const matchQ = !q || text.includes(q);
        const matchT = !type || cardType === type;
        card.style.display = (matchQ && matchT) ? '' : 'none';
    });
    
    // Filter List View
    document.querySelectorAll('.list-row').forEach(row => {
        const text = row.textContent.toLowerCase();
        const rowType = row.dataset.type;
        const matchQ = !q || text.includes(q);
        const matchT = !type || rowType === type;
        row.style.display = (matchQ && matchT) ? '' : 'none';
    });
}

document.getElementById('kbSearch').addEventListener('input', applyFilters);
document.getElementById('kbFilter').addEventListener('change', applyFilters);

// Sorting
function toggleSort() {
    const btn = document.getElementById('btnSort');
    const isDesc = btn.dataset.order === 'desc';
    const newOrder = isDesc ? 'asc' : 'desc';
    btn.dataset.order = newOrder;
    btn.innerHTML = `<i class="fa-solid fa-sort"></i> ${isDesc ? 'Oldest first' : 'Newest first'}`;
    
    // Sort Kanban Columns
    document.querySelectorAll('.kanban-cards').forEach(col => {
        const cards = Array.from(col.querySelectorAll('.kanban-card'));
        cards.sort((a, b) => {
            const ta = parseInt(a.dataset.time);
            const tb = parseInt(b.dataset.time);
            return newOrder === 'desc' ? tb - ta : ta - tb;
        });
        cards.forEach(c => col.appendChild(c));
    });
    
    // Sort List View
    const tbody = document.querySelector('.cb-table tbody');
    if (tbody) {
        const rows = Array.from(tbody.querySelectorAll('.list-row'));
        rows.sort((a, b) => {
            const ta = parseInt(a.dataset.time);
            const tb = parseInt(b.dataset.time);
            return newOrder === 'desc' ? tb - ta : ta - tb;
        });
        rows.forEach(r => tbody.appendChild(r));
    }
}
</script>
