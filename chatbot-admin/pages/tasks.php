<?php
// ─── Tasks Page ──────────────────────────────
$filter = $_GET['filter'] ?? 'all';
$search = $_GET['q'] ?? '';

// Get all active leads for the task dropdown
$allLeads = [];
try {
    $allLeads = $cbPdo->query("SELECT id, name, email FROM chatbot_leads WHERE status != 'closed' ORDER BY created_at DESC")->fetchAll();
} catch (Throwable $e) {}

// Get all tasks (with lead details if joined)
$tasks = [];
try {
    $where = "WHERE 1=1";
    if ($filter === 'today') {
        $where .= " AND DATE(t.due_date) = CURDATE()";
    } elseif ($filter === 'tomorrow') {
        $where .= " AND DATE(t.due_date) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
    } elseif ($filter === 'week') {
        $where .= " AND t.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    }

    $params = [];
    if ($search !== '') {
        $where .= " AND (t.title LIKE ? OR l.name LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $stmt = $cbPdo->prepare("SELECT t.*, l.name as lead_name 
                             FROM chatbot_lead_tasks t 
                             LEFT JOIN chatbot_leads l ON t.lead_id = l.id 
                             $where 
                             ORDER BY t.status DESC, t.due_date ASC, t.created_at DESC");
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
} catch (Throwable $e) {}

$selectedTask = null;
$taskId = (int)($_GET['task'] ?? 0);
if ($taskId > 0) {
    foreach ($tasks as $t) {
        if ($t['id'] == $taskId) {
            $selectedTask = $t;
            break;
        }
    }
}
?>

<div class="tasks-layout">
    <!-- Task List (Left) -->
    <div class="tasks-list">
        <div style="padding:16px;border-bottom:1px solid var(--border);">
            <div style="font-size:1.1rem;font-weight:700;color:var(--text);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;">
                All Tasks
                <button class="btn btn-primary btn-sm" onclick="openGlobalTaskModal()">+ Add Task</button>
            </div>
            
            <div style="display:flex;gap:4px;margin-bottom:12px;overflow-x:auto;padding-bottom:4px;" class="hide-scroll">
                <a href="index.php?page=tasks&filter=all" class="badge <?= $filter === 'all' ? 'badge-teal' : 'badge-grey' ?>" style="text-decoration:none;">All</a>
                <a href="index.php?page=tasks&filter=today" class="badge <?= $filter === 'today' ? 'badge-teal' : 'badge-grey' ?>" style="text-decoration:none;">Today</a>
                <a href="index.php?page=tasks&filter=tomorrow" class="badge <?= $filter === 'tomorrow' ? 'badge-teal' : 'badge-grey' ?>" style="text-decoration:none;">Tomorrow</a>
                <a href="index.php?page=tasks&filter=week" class="badge <?= $filter === 'week' ? 'badge-teal' : 'badge-grey' ?>" style="text-decoration:none;">Next 7 Days</a>
            </div>

            <div class="cb-search-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" class="cb-search" placeholder="Search tasks..." id="taskSearch" value="<?= htmlspecialchars($search) ?>">
            </div>
        </div>

        <div style="flex:1;overflow-y:auto;">
            <?php if (empty($tasks)): ?>
            <div class="empty-state" style="padding:40px 20px;">
                <div class="empty-state-icon"><i class="fa-solid fa-check-double"></i></div>
                <h3>No tasks found</h3>
                <p>You're all caught up!</p>
            </div>
            <?php else: ?>
            <?php foreach ($tasks as $t): 
                $isActive = ($selectedTask && $selectedTask['id'] == $t['id']);
                $isDone = ($t['status'] === 'done');
            ?>
            <div class="task-item <?= $isActive ? 'active' : '' ?>" onclick="location.href='index.php?page=tasks&filter=<?= $filter ?>&task=<?= $t['id'] ?>'">
                <div class="task-check <?= $isDone ? 'done' : '' ?>" onclick="event.stopPropagation(); toggleTaskGlobal(<?= $t['id'] ?>)">
                    <?= $isDone ? '<i class="fa-solid fa-check"></i>' : '' ?>
                </div>
                <div style="flex:1;min-width:0;">
                    <div class="task-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis; <?= $isDone ? 'text-decoration:line-through;color:var(--text-muted);' : '' ?>">
                        <?= htmlspecialchars($t['title']) ?>
                    </div>
                    <div class="task-sub" style="display:flex;justify-content:space-between;margin-top:2px;">
                        <span>
                            <?php if ($t['lead_name']): ?>
                            <i class="fa-solid fa-user" style="font-size:9px;"></i> <?= htmlspecialchars($t['lead_name']) ?>
                            <?php endif; ?>
                        </span>
                        <?php if ($t['due_date']): ?>
                        <span style="<?= strtotime($t['due_date']) < time() && !$isDone ? 'color:var(--red);font-weight:600;' : '' ?>">
                            <?= date('M j', strtotime($t['due_date'])) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Task Detail (Right) -->
    <div class="tasks-detail">
        <?php if ($selectedTask): ?>
        <div class="cb-card" style="max-width:600px;margin:0 auto;">
            <div class="cb-card-header">
                <span class="cb-card-title">Task Details</span>
                <span class="badge <?= $selectedTask['status'] === 'done' ? 'badge-green' : 'badge-orange' ?>"><?= strtoupper($selectedTask['status']) ?></span>
            </div>
            <div class="cb-card-body">
                <h2 style="font-size:1.2rem;color:var(--text);margin-bottom:16px;"><?= htmlspecialchars($selectedTask['title']) ?></h2>
                
                <div class="detail-section" style="padding:0;border:none;margin-bottom:20px;">
                    <div class="detail-field">
                        <i class="fa-solid fa-calendar detail-field-icon"></i>
                        <span class="detail-field-label">Due Date</span>
                        <span class="detail-field-val"><?= $selectedTask['due_date'] ? date('l, F j, Y g:i A', strtotime($selectedTask['due_date'])) : 'No due date' ?></span>
                    </div>
                    
                    <?php if ($selectedTask['lead_id']): ?>
                    <div class="detail-field">
                        <i class="fa-solid fa-user detail-field-icon"></i>
                        <span class="detail-field-label">Linked Lead</span>
                        <span class="detail-field-val">
                            <a href="index.php?page=inbox&lead=<?= $selectedTask['lead_id'] ?>"><?= htmlspecialchars($selectedTask['lead_name'] ?: 'View Lead') ?></a>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if ($selectedTask['description']): ?>
                <div style="background:var(--bg-light);padding:16px;border-radius:8px;border:1px solid var(--border);font-size:0.875rem;line-height:1.5;">
                    <?= nl2br(htmlspecialchars($selectedTask['description'])) ?>
                </div>
                <?php endif; ?>
                
                <div style="margin-top:24px;display:flex;gap:10px;">
                    <button class="btn <?= $selectedTask['status'] === 'done' ? 'btn-ghost' : 'btn-primary' ?>" onclick="toggleTaskGlobal(<?= $selectedTask['id'] ?>)">
                        <?= $selectedTask['status'] === 'done' ? 'Mark as Open' : 'Mark as Done' ?>
                    </button>
                    <button class="btn btn-ghost" onclick="deleteTask(<?= $selectedTask['id'] ?>)"><i class="fa-solid fa-trash"></i> Delete</button>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="empty-state" style="height:100%;">
            <div class="empty-state-icon"><i class="fa-solid fa-clipboard-list"></i></div>
            <h3>Select a task</h3>
            <p>Click a task from the list to view its details.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.getElementById('taskSearch').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('q', this.value);
        window.location.search = urlParams.toString();
    }
});

function toggleTaskGlobal(id) {
    fetch(`${CB_BASE}api/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'toggle', id: id, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) location.reload();
        else cbToast(d.error || 'Error', 'error');
    });
}

function deleteTask(id) {
    if (!confirm('Are you sure you want to delete this task?')) return;
    fetch(`${CB_BASE}api/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'delete', id: id, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) window.location.href = 'index.php?page=tasks';
        else cbToast(d.error || 'Error', 'error');
    });
}

function openGlobalTaskModal() {
    document.getElementById('globalTaskModal').style.display = 'flex';
    document.getElementById('gtTitle').focus();
}

function closeGlobalTaskModal() {
    document.getElementById('globalTaskModal').style.display = 'none';
    document.getElementById('gtTitle').value = '';
    document.getElementById('gtDue').value = '';
}

function saveGlobalTask() {
    const title = document.getElementById('gtTitle').value.trim();
    const due = document.getElementById('gtDue').value;
    const leadId = document.getElementById('gtLeadId').value;
    if (!title) { cbToast('Title is required', 'error'); return; }
    
    fetch(`${CB_BASE}api/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'add', lead_id: leadId ? parseInt(leadId) : null, title, due_date: due, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) location.reload();
        else cbToast(d.error || 'Error', 'error');
    });
}
</script>

<!-- Global Task Modal -->
<div class="cb-modal-backdrop" id="globalTaskModal" style="display:none;">
    <div class="cb-modal">
        <div class="cb-modal-header">
            <h3>Add New Task</h3>
            <button class="cb-modal-close" onclick="closeGlobalTaskModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="cb-modal-body">
            <div class="form-group-cb">
                <label class="form-label-cb">Linked Lead</label>
                <select class="form-control-cb" id="gtLeadId">
                    <option value="">-- No Lead (Global Task) --</option>
                    <?php foreach ($allLeads as $l): ?>
                    <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name'] ?: 'Unknown') ?> <?= $l['email'] ? '('.htmlspecialchars($l['email']).')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group-cb">
                <label class="form-label-cb">Task Title <span style="color:red">*</span></label>
                <input type="text" class="form-control-cb" id="gtTitle" placeholder="What needs to be done?">
            </div>
            <div class="form-group-cb">
                <label class="form-label-cb">Due Date</label>
                <input type="datetime-local" class="form-control-cb" id="gtDue">
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px;">
                <button class="btn btn-ghost" onclick="closeGlobalTaskModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveGlobalTask()">Save Task</button>
            </div>
        </div>
    </div>
</div>
