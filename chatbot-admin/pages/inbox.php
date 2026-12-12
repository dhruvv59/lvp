<?php
// ─── Inbox / Enquiries Page ───────────────────────────────
$statusFilter = $_GET['status'] ?? 'open';
$selectedId   = (int)($_GET['lead'] ?? 0);
$centerTab    = $_GET['ctab'] ?? 'conversation';
$validStatuses = ['open', 'closed', 'all'];
if (!in_array($statusFilter, $validStatuses, true)) $statusFilter = 'open';

// Get lead counts
$countOpen   = 0; $countClosed = 0; $countAll = 0;
try {
    $countOpen   = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE status != 'closed'")->fetchColumn();
    $countClosed = (int)$cbPdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE status = 'closed'")->fetchColumn();
    $countAll    = $countOpen + $countClosed;
} catch (Throwable $e) {}

// Get lead list
$leads = [];
try {
    $where = $statusFilter === 'open'   ? "WHERE status != 'closed'"
           : ($statusFilter === 'closed' ? "WHERE status = 'closed'" : '');
    // FIX: SELECT * replaced with explicit columns — no unnecessary data transfer
    $leads = $cbPdo->query(
        "SELECT id, name, email, phone, interest, path_taken, CONCAT_WS(', ', street, eircode) as address,
                status, stage, is_read, is_starred, assigned_to,
                created_at, updated_at
         FROM chatbot_leads {$where}
         ORDER BY created_at DESC
         LIMIT 100"
    )->fetchAll();
} catch (Throwable $e) {}

// Get selected lead
$selectedLead = null;
if ($selectedId > 0) {
    try {
        // FIX: SELECT * replaced — fetch only what inbox.php actually renders
        $stmt = $cbPdo->prepare(
            "SELECT id, name, email, phone, interest, path_taken, CONCAT_WS(', ', street, eircode) as address, message,
                    power_usage, timeline, referral_source, status, stage,
                    assigned_to, deal_value, estimated_close_date, company_name,
                    enquiry_source, is_read, is_starred, pipeline_id,
                    conversation_log, created_at, updated_at
             FROM chatbot_leads WHERE id = ?"
        );
        $stmt->execute([$selectedId]);
        $selectedLead = $stmt->fetch() ?: null;

        // Mark as read
        if ($selectedLead && !$selectedLead['is_read']) {
            $cbPdo->prepare("UPDATE chatbot_leads SET is_read = 1 WHERE id = ?")->execute([$selectedId]);
            $selectedLead['is_read'] = 1;
        }
    } catch (Throwable $e) {}
}

// Avatar colors — defined as a constant array (no global needed)
const AVATAR_COLORS = ['#14b8a6','#3b82f6','#8b5cf6','#f59e0b','#ef4444','#10b981','#06b6d4','#ec4899'];

// FIX: removed `global $avatarColors` — colors passed as parameter instead
function getAvatarColor(string $name, array $colors = AVATAR_COLORS): string
{
    return $colors[abs(crc32($name)) % count($colors)];
}

function timeAgo($datetime) {
    if (!$datetime) return '';
    $ts = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
    if (!$ts) return '';
    $diff = time() - $ts;
    if ($diff < 0) $diff = 0; // Guard against future times
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff/60) . 'm ago';
    if ($diff < 86400) return floor($diff/3600) . 'h ago';
    if ($diff < 604800) return floor($diff/86400) . 'd ago';
    if ($diff < 2592000) return floor($diff/604800) . 'w ago';
    if ($diff < 31536000) return floor($diff/2592000) . 'mo ago';
    return floor($diff/31536000) . 'y ago';
}

function getLeadTime($lead) {
    return $lead['created_at'] ?? $lead['submitted_at'] ?? null;
}

// Get notes for selected lead
$notes = [];
if ($selectedId > 0) {
    try {
        $stmt = $cbPdo->prepare("SELECT * FROM chatbot_lead_notes WHERE lead_id = ? ORDER BY created_at DESC");
        $stmt->execute([$selectedId]);
        $notes = $stmt->fetchAll();
    } catch (Throwable $e) {}
}

// Get tasks for selected lead
$leadTasks = [];
if ($selectedId > 0) {
    try {
        $stmt = $cbPdo->prepare("SELECT * FROM chatbot_lead_tasks WHERE lead_id = ? ORDER BY created_at DESC");
        $stmt->execute([$selectedId]);
        $leadTasks = $stmt->fetchAll();
    } catch (Throwable $e) {}
}

// Get activity for selected lead
$activities = [];
if ($selectedId > 0) {
    try {
        $stmt = $cbPdo->prepare("SELECT * FROM chatbot_lead_activity WHERE lead_id = ? ORDER BY created_at DESC LIMIT 20");
        $stmt->execute([$selectedId]);
        $activities = $stmt->fetchAll();
    } catch (Throwable $e) {}
}

// Get Reply Templates
$replyTemplates = [];
try {
    $replyTemplates = $cbPdo->query("SELECT * FROM chatbot_reply_templates ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) {}

// Get Lost Reasons
$lostReasons = [];
try {
    $lostReasons = $cbPdo->query("SELECT * FROM chatbot_lost_reasons ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) {}

// Parse conversation log
$conversation = [];
if ($selectedLead && !empty($selectedLead['conversation_log'])) {
    $conversation = json_decode($selectedLead['conversation_log'], true) ?: [];
}
// If no log, build a summary from fields
if (empty($conversation) && $selectedLead) {
    $conversation = [];
    $conversation[] = ['type'=>'bot','text'=>'Good morning, Welcome to LVP Renewables 😀'];
    $conversation[] = ['type'=>'bot','text'=>"I'm Emma, here to help with your enquiry"];
    $conversation[] = ['type'=>'bot','text'=>'Are you interested in any of the following?'];
    if (!empty($selectedLead['path_taken'])) {
        $conversation[] = ['type'=>'user','text'=> $selectedLead['path_taken']];
    }
    if (!empty($selectedLead['name'])) {
        $conversation[] = ['type'=>'bot','text'=>"May I have your name, please?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['name']];
    }
    if (!empty($selectedLead['interest'])) {
        $conversation[] = ['type'=>'bot','text'=>"Which of these would you like a quote for, " . $selectedLead['name'] . "?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['interest']];
    }
    if (!empty($selectedLead['address'])) {
        $conversation[] = ['type'=>'bot','text'=>"What is your address and eircode?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['address']];
    } else if (!empty($selectedLead['street']) || !empty($selectedLead['eircode'])) {
        $addrParts = array_filter([$selectedLead['street'] ?? '', $selectedLead['eircode'] ?? '']);
        $conversation[] = ['type'=>'bot','text'=>"What is your address and eircode?"];
        $conversation[] = ['type'=>'user','text'=> implode(', ', $addrParts)];
    }
    if (!empty($selectedLead['email'])) {
        $conversation[] = ['type'=>'bot','text'=>"What's the best email address for you?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['email']];
    }
    if (!empty($selectedLead['phone'])) {
        $conversation[] = ['type'=>'bot','text'=>"And the best number to reach you on?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['phone']];
    }
    if (!empty($selectedLead['timeline'])) {
        $conversation[] = ['type'=>'bot','text'=>"When are you interested in implementing this?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['timeline']];
    }
    if (!empty($selectedLead['referral_source'])) {
        $conversation[] = ['type'=>'bot','text'=>"Where did you hear about us?"];
        $conversation[] = ['type'=>'user','text'=> $selectedLead['referral_source']];
    }
    $conversation[] = ['type'=>'bot','text'=>"Thanks for your patience, " . ($selectedLead['name'] ?? '') . ". I've personally delivered your enquiry. A member of the team will be in touch with you shortly. Have a nice day 😃"];
}

// Fetch master tables for extra features
$allProducts = [];
$allExtraFields = [];
try {
    $allProducts = $cbPdo->query("SELECT * FROM chatbot_products ORDER BY name ASC")->fetchAll();
    $allExtraFields = $cbPdo->query("SELECT * FROM chatbot_extra_fields ORDER BY field_name ASC")->fetchAll();
} catch (Throwable $e) {}

// Fetch assigned values for lead
$leadProducts = [];
$leadExtraInfo = [];
if ($selectedId > 0) {
    try {
        $stmt = $cbPdo->prepare("SELECT p.*, lp.quantity, lp.id as lp_id FROM chatbot_lead_products lp JOIN chatbot_products p ON lp.product_id = p.id WHERE lp.lead_id = ?");
        $stmt->execute([$selectedId]);
        $leadProducts = $stmt->fetchAll();

        $stmt2 = $cbPdo->prepare("SELECT ef.field_name, lei.field_value, lei.id as lei_id, ef.id as field_id FROM chatbot_lead_extra_info lei JOIN chatbot_extra_fields ef ON lei.field_id = ef.id WHERE lei.lead_id = ?");
        $stmt2->execute([$selectedId]);
        $leadExtraInfo = $stmt2->fetchAll();
    } catch (Throwable $e) {}
}
?>

<div class="inbox-layout">
    <!-- ═══ LEFT PANEL — Lead List ═══ -->
    <div class="lead-list-panel">
        <div class="lead-list-header">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                <span style="font-size:0.9rem;font-weight:700;color:var(--text);">All Enquiries</span>
                <div style="display:flex;gap:8px;align-items:center;">
                    <a href="api/export.php" style="color:var(--text-muted);cursor:pointer;font-size:14px;padding:4px;text-decoration:none;" title="Export CSV"><i class="fa-solid fa-download"></i></a>
                    <div style="position:relative;" id="filterDropdownContainer">
                        <i class="fa-solid fa-sliders" id="filterIconBtn" style="color:var(--text-muted);cursor:pointer;font-size:14px;padding:4px;" title="Filter"></i>
                    
                    <div class="cb-filter-dropdown" id="cbFilterDropdown">
                        <div class="cb-filter-group">
                            <div class="cb-filter-title">Status</div>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-status" value="unassigned"> <span>Unassigned</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-status" value="priority"> <span>Priority</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-status" value="archived"> <span>Archived</span></label>
                        </div>
                        <div class="cb-filter-group">
                            <div class="cb-filter-title">Channel</div>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="bot" checked> <span>Bots</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="manual"> <span>Manually added</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="facebook"> <span>Facebook</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="instagram"> <span>Instagram</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="webform"> <span>Webform</span></label>
                            <label class="cb-filter-option"><input type="checkbox" class="flt-channel" value="facebook_ads"> <span>FaceBook Lead Ads</span></label>
                        </div>
                        <div class="cb-filter-advanced">
                            <i class="fa-solid fa-filter"></i> Advanced Filter
                        </div>
                    </div>
                </div>
                </div>
            </div>
        </div>

        <div class="lead-filter-bar">
            <button class="lead-filter-btn <?= $statusFilter === 'open' ? 'active' : '' ?>"
                    onclick="location.href='index.php?page=inbox&status=open'">
                Open <?= $countOpen > 0 ? "<span style='opacity:.7'>[{$countOpen}]</span>" : '' ?>
            </button>
            <button class="lead-filter-btn <?= $statusFilter === 'closed' ? 'active' : '' ?>"
                    onclick="location.href='index.php?page=inbox&status=closed'">
                Archived [<?= $countClosed ?>]
            </button>
            <button class="lead-filter-btn <?= $statusFilter === 'all' ? 'active' : '' ?>"
                    onclick="location.href='index.php?page=inbox&status=all'">
                All [<?= $countAll ?>]
            </button>
        </div>

        <div class="lead-list-scroll" style="position:relative;">
            <?php if (empty($leads)): ?>
            <div class="empty-state" style="padding:30px 20px;">
                <div class="empty-state-icon"><i class="fa-solid fa-inbox"></i></div>
                <h3>No enquiries</h3>
                <p>Submit a chat via the bot widget to see leads here.</p>
            </div>
            <?php else: ?>
            <?php foreach ($leads as $lead):
                $name  = $lead['name'] ?: 'Unknown';
                $type  = $lead['path_taken'] ?: 'Enquiry';
                $color = getAvatarColor($name);
                $initial = strtoupper(substr($name,0,1));
                $t     = timeAgo(getLeadTime($lead));
                $unread = !$lead['is_read'];
                $active = ($lead['id'] == $selectedId);
                $starred = $lead['is_starred'] ?? 0;
            ?>
            <a href="index.php?page=inbox&status=<?= $statusFilter ?>&lead=<?= $lead['id'] ?>"
               class="lead-row <?= $active ? 'active' : '' ?>"
               data-unassigned="<?= empty($lead['assigned_to']) ? '1' : '0' ?>"
               data-priority="<?= $starred ? '1' : '0' ?>"
               data-archived="<?= $lead['status'] === 'closed' ? '1' : '0' ?>"
               data-channel="bot"
               data-name="<?= htmlspecialchars(strtolower($name)) ?>"
               data-email="<?= htmlspecialchars(strtolower($lead['email'] ?? '')) ?>"
               data-phone="<?= htmlspecialchars($lead['phone'] ?? '') ?>"
               data-interest="<?= htmlspecialchars(strtolower($lead['interest'] ?? '')) ?>"
               data-id="<?= $lead['id'] ?>"
               style="text-decoration:none;display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--border-light);cursor:pointer;transition:background var(--transition);">
                <div class="lead-avatar" style="background:<?= $color ?>;">
                    <?= htmlspecialchars($initial) ?>
                    <?php if ($unread): ?><span class="lead-unread-dot"></span><?php endif; ?>
                </div>
                <div class="lead-row-info">
                    <div class="lead-row-name" style="<?= $unread ? 'font-weight:700;' : '' ?>">
                        <?= htmlspecialchars($name) ?>
                    </div>
                    <div class="lead-row-type"><?= htmlspecialchars($type) ?></div>
                </div>
                <div class="lead-row-meta">
                    <span class="lead-row-time"><?= $t ?></span>
                    <span class="lead-star <?= $starred ? 'active' : '' ?>" data-id="<?= $lead['id'] ?>">
                        <i class="fa-<?= $starred ? 'solid' : 'regular' ?> fa-star"></i>
                    </span>
                </div>
            </a>
            <?php endforeach; ?>
            <?php endif; ?>

            <div class="lead-list-fab" onclick="openAddLeadModal()" title="Add manual enquiry">+</div>
        </div>
    </div>

    <!-- ═══ CENTER PANEL ═══ -->
    <div class="center-panel">
        <?php if ($selectedLead): ?>
        <!-- Tab Bar -->
        <div class="center-tab-bar">
            <?php
            $tabs = ['conversation'=>'Conversation','notes'=>'Notes','tasks'=>'Tasks','extra'=>'Extra Info','products'=>'Products','activity'=>'Activity'];
            foreach ($tabs as $tabKey => $tabLabel): ?>
            <span class="center-tab <?= $centerTab === $tabKey ? 'active' : '' ?>"
                  onclick="switchTab('<?= $tabKey ?>')">
                <?= $tabLabel ?>
            </span>
            <?php endforeach; ?>

            <div class="center-tab-actions">
                <?php if ($selectedLead['status'] !== 'closed'): ?>
                <button class="btn-close-lead" onclick="closeLead(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-check"></i> Close
                </button>
                <?php else: ?>
                <button class="btn-close-lead" style="background:var(--green);" onclick="reopenLead(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-rotate-left"></i> Reopen
                </button>
                <?php endif; ?>
                <div style="position:relative;" id="actionDropdownContainer">
                    <div class="cb-icon-btn" id="actionIconBtn" style="width:30px;height:30px;font-size:16px;">⋮</div>
                    <div class="cb-filter-dropdown" id="cbActionDropdown" style="width:140px;">
                        <?php if ($selectedLead['status'] !== 'closed'): ?>
                        <div class="cb-filter-option" onclick="closeLead(<?= $selectedLead['id'] ?>)"><span>Archive</span></div>
                        <?php else: ?>
                        <div class="cb-filter-option" onclick="reopenLead(<?= $selectedLead['id'] ?>)"><span>Unarchive</span></div>
                        <?php endif; ?>
                        <div class="cb-filter-option" onclick="copyShareLink(<?= $selectedLead['id'] ?>, '<?= hash_hmac('sha256', $selectedLead['id'], 'mb_secret_share_key_2026') ?>')"><span>Share link</span></div>
                        <div class="cb-filter-option" style="color:var(--red);" onclick="deleteLeadData(<?= $selectedLead['id'] ?>)"><span>Delete</span></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab Content -->
        <div id="tab-conversation" class="tab-pane" style="<?= $centerTab !== 'conversation' ? 'display:none;' : '' ?>flex:1;display:flex;flex-direction:column;overflow:hidden;">
            <div class="conversation-body" id="convBody">
                <!-- Bot avatar header -->
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                    <div style="width:36px;height:36px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;border:1px solid var(--border);">
                        <img src="../assets/images/lvp_logo.png" alt="LVP Logo" style="width:100%;height:100%;object-fit:contain;">
                    </div>
                    <div>
                        <div style="font-size:0.8rem;font-weight:700;color:var(--text);">LVP</div>
                        <div style="font-size:0.7rem;color:var(--text-muted);">LVP Renewables Bot</div>
                    </div>
                </div>

                <div style="display:flex; flex-direction:column; gap:8px;">
                    <?php foreach ($conversation as $msg): 
                        $msgType = $msg['type'] ?? $msg['sender'] ?? 'user';
                        $msgText = $msg['text'] ?? $msg['message'] ?? '';
                    ?>
                    <div class="msg-row <?= $msgType === 'bot' ? 'msg-row-bot' : 'msg-row-user' ?>">
                        <div class="msg-bubble <?= $msgType === 'bot' ? 'msg-bot' : 'msg-user' ?>">
                            <?= nl2br(htmlspecialchars($msgText)) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($conversation)): ?>
                <div style="text-align:center; margin-top:20px; margin-bottom:10px;">
                    <span style="font-size:0.75rem; color:var(--text-muted); background:var(--border-light); padding:4px 12px; border-radius:20px;">
                        End of conversation with bot
                    </span>
                </div>
                <?php endif; ?>
            </div>

            <div class="conversation-reply">
                <textarea class="reply-textarea" placeholder="Write your reply here..." id="replyText"></textarea>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
                    <select class="form-control-cb" style="width:250px;font-size:0.8rem;padding:6px 12px;background:var(--bg-light);" onchange="if(this.value) { document.getElementById('replyText').value = this.value; this.value = ''; }">
                        <option value="">+ Insert Template...</option>
                        <?php foreach($replyTemplates as $rt): ?>
                        <option value="<?= htmlspecialchars($rt['body']) ?>"><?= htmlspecialchars($rt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-sm" onclick="sendReply(<?= $selectedLead['id'] ?>)">
                        <i class="fa-solid fa-paper-plane"></i> Send Reply
                    </button>
                </div>
            </div>
        </div>

        <!-- Notes Tab -->
        <div id="tab-notes" class="tab-pane notes-area" style="<?= $centerTab !== 'notes' ? 'display:none;' : '' ?>">
            <?php if (empty($notes)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-note-sticky"></i></div>
                <h3>No notes yet</h3>
                <p>Create a note for yourself or a teammate. Keep track of all your notes for this enquiry.</p>
                <button class="btn btn-primary btn-sm" onclick="openNoteModal(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-plus"></i> Note
                </button>
            </div>
            <?php else: ?>
            <div style="display:flex;justify-content:flex-end;margin-bottom:12px;">
                <button class="btn btn-primary btn-sm" onclick="openNoteModal(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-plus"></i> Note
                </button>
            </div>
            <?php foreach ($notes as $n): ?>
            <div class="note-item">
                <div style="display:flex;justify-content:space-between;">
                    <span class="note-author"><?= htmlspecialchars($n['author_name']) ?></span>
                    <span class="note-time"><?= timeAgo($n['created_at']) ?></span>
                </div>
                <div class="note-body"><?= nl2br(htmlspecialchars($n['note_text'])) ?></div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Tasks Tab -->
        <div id="tab-tasks" class="tab-pane" style="<?= $centerTab !== 'tasks' ? 'display:none;' : '' ?>padding:16px;flex:1;overflow-y:auto;">
            <?php if (empty($leadTasks)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                <h3>No tasks yet</h3>
                <p>Create a next task for yourself or a teammate for this enquiry.</p>
                <button class="btn btn-primary btn-sm" onclick="openTaskModal(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-plus"></i> Task
                </button>
            </div>
            <?php else: ?>
            <div style="display:flex;justify-content:flex-end;margin-bottom:12px;">
                <button class="btn btn-primary btn-sm" onclick="openTaskModal(<?= $selectedLead['id'] ?>)">
                    <i class="fa-solid fa-plus"></i> Task
                </button>
            </div>
            <?php foreach ($leadTasks as $t): ?>
            <div class="task-item" style="padding:10px;border:1px solid var(--border);border-radius:8px;margin-bottom:8px;background:white;">
                <div class="task-check <?= $t['status'] === 'done' ? 'done' : '' ?>"
                     onclick="toggleTask(<?= $t['id'] ?>)">
                    <?= $t['status'] === 'done' ? '<i class="fa-solid fa-check"></i>' : '' ?>
                </div>
                <div>
                    <div class="task-title" style="<?= $t['status'] === 'done' ? 'text-decoration:line-through;color:var(--text-muted);' : '' ?>">
                        <?= htmlspecialchars($t['title']) ?>
                    </div>
                    <?php if ($t['due_date']): ?>
                    <div class="task-sub"><i class="fa-solid fa-clock" style="font-size:10px;"></i> <?= date('M j, Y', strtotime($t['due_date'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Extra Info Tab -->
        <div id="tab-extra" class="tab-pane" style="<?= $centerTab !== 'extra' ? 'display:none;' : '' ?>padding:16px;flex:1;overflow-y:auto;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h3 style="margin:0;">Extra Info</h3>
                <button class="btn btn-outline btn-sm" onclick="promptAddLeadExtra(<?= $selectedLead['id'] ?>)">+ Add Info</button>
            </div>
            
            <?php if (empty($leadExtraInfo)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-table-list"></i></div>
                <p>No extra information attached yet.</p>
            </div>
            <?php else: ?>
            <table class="cb-table">
                <tbody>
                    <?php foreach ($leadExtraInfo as $le): ?>
                    <tr>
                        <td style="width:150px;color:var(--text-muted);"><strong><?= htmlspecialchars($le['field_name']) ?></strong></td>
                        <td><?= htmlspecialchars($le['field_value']) ?></td>
                        <td style="width:50px;"><button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteLeadExtra(<?= $le['lei_id'] ?>)"><i class="fa-solid fa-trash"></i></button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <!-- Products Tab -->
        <div id="tab-products" class="tab-pane" style="<?= $centerTab !== 'products' ? 'display:none;' : '' ?>padding:16px;flex:1;overflow-y:auto;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h3 style="margin:0;">Products</h3>
                <button class="btn btn-outline btn-sm" onclick="promptAddLeadProduct(<?= $selectedLead['id'] ?>)">+ Add Product</button>
            </div>

            <?php if (empty($leadProducts)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-box"></i></div>
                <p>No products added yet.</p>
            </div>
            <?php else: ?>
            <table class="cb-table">
                <thead><tr><th>Name</th><th>Price</th><th>Qty</th><th>Total</th><th style="width:50px;"></th></tr></thead>
                <tbody>
                    <?php $total = 0; foreach ($leadProducts as $lp): $rowTotal = $lp['price'] * $lp['quantity']; $total += $rowTotal; ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($lp['name']) ?></strong></td>
                        <td>€<?= number_format($lp['price'], 2) ?></td>
                        <td><?= $lp['quantity'] ?></td>
                        <td>€<?= number_format($rowTotal, 2) ?></td>
                        <td><button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteLeadProduct(<?= $lp['lp_id'] ?>)"><i class="fa-solid fa-trash"></i></button></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr><td colspan="3" style="text-align:right;"><strong>Total:</strong></td><td><strong>€<?= number_format($total, 2) ?></strong></td><td></td></tr>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <!-- Activity Tab -->
        <div id="tab-activity" class="tab-pane activity-area" style="<?= $centerTab !== 'activity' ? 'display:none;' : '' ?>">
            <?php if (empty($activities)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-list-check"></i></div>
                <h3>No activity yet</h3>
                <p>Actions on this lead will be logged here.</p>
            </div>
            <?php else: ?>
            <?php foreach ($activities as $act): ?>
            <div class="activity-item">
                <div class="activity-icon"><i class="fa-solid fa-check"></i></div>
                <div>
                    <div class="activity-text"><?= htmlspecialchars($act['description']) ?></div>
                    <div class="activity-time"><?= date('d-m-Y, H:i:s', strtotime($act['created_at'])) ?> · <?= htmlspecialchars($act['performed_by']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div class="empty-state" style="flex:1;">
            <div class="empty-state-icon"><i class="fa-solid fa-comment-dots"></i></div>
            <h3>Select an enquiry to view</h3>
            <p>Choose a lead from the list on the left to see the conversation and details.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- ═══ RIGHT PANEL — Lead Details ═══ -->
    <div class="detail-panel">
        <?php if ($selectedLead):
            $name = $selectedLead['name'] ?: 'Unknown';
            $color = getAvatarColor($name);
        ?>
        <div class="detail-header">
            <span class="detail-header-name"><?= htmlspecialchars($name) ?></span>
            <button class="detail-edit-btn" onclick="openEditLeadModal(<?= $selectedLead['id'] ?>)" title="Edit">
                <i class="fa-solid fa-pen"></i>
            </button>
        </div>

        <!-- Deal Info -->
        <div class="detail-section">
            <div class="detail-section-title">Deal / CRM Info</div>

            <div class="detail-field">
                <i class="fa-solid fa-chart-kanban detail-field-icon"></i>
                <span class="detail-field-label">Stage</span>
                <select class="detail-select" onchange="updateStage(<?= $selectedLead['id'] ?>, this.value)" style="flex:1;">
                    <?php foreach (['New Enquiries','Contacting','Won','Lost'] as $s): ?>
                    <option value="<?= $s ?>" <?= ($selectedLead['stage'] ?? '') === $s ? 'selected' : '' ?>>
                        <?= $s ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="detail-field">
                <i class="fa-solid fa-calendar detail-field-icon"></i>
                <span class="detail-field-label">Close Date</span>
                <span class="detail-field-val"><?= $selectedLead['estimated_close_date'] ? date('M j, Y', strtotime($selectedLead['estimated_close_date'])) : '—' ?></span>
            </div>

            <div class="detail-field">
                <i class="fa-solid fa-euro-sign detail-field-icon"></i>
                <span class="detail-field-label">Value</span>
                <span class="detail-field-val">€<?= number_format((float)($selectedLead['deal_value'] ?? 0), 2) ?></span>
            </div>
        </div>

        <!-- Contact Details -->
        <div class="detail-section">
            <div class="detail-section-title">Contact Details</div>

            <?php if (!empty($selectedLead['phone'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-phone detail-field-icon"></i>
                <a href="tel:<?= htmlspecialchars($selectedLead['phone']) ?>" style="color:var(--teal);font-size:0.8rem;font-weight:500;">
                    <?= htmlspecialchars($selectedLead['phone']) ?>
                </a>
            </div>
            <?php endif; ?>

            <?php if (!empty($selectedLead['email'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-envelope detail-field-icon"></i>
                <a href="mailto:<?= htmlspecialchars($selectedLead['email']) ?>" style="color:var(--teal);font-size:0.8rem;font-weight:500;word-break:break-all;">
                    <?= htmlspecialchars($selectedLead['email']) ?>
                </a>
            </div>
            <?php endif; ?>

            <div class="detail-field">
                <i class="fa-solid fa-building detail-field-icon"></i>
                <span class="detail-field-label">Company</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['company_name'] ?? '—') ?></span>
            </div>
        </div>

        <!-- Enquiry Details -->
        <div class="detail-section">
            <div class="detail-section-title">Enquiry Details</div>

            <div class="detail-field">
                <i class="fa-solid fa-clipboard detail-field-icon"></i>
                <span class="detail-field-label">Type</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['path_taken'] ?? '—') ?></span>
            </div>

            <?php if (!empty($selectedLead['interest'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-solar-panel detail-field-icon"></i>
                <span class="detail-field-label">Interest</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['interest']) ?></span>
            </div>
            <?php endif; ?>

            <?php if (!empty($selectedLead['timeline'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-clock detail-field-icon"></i>
                <span class="detail-field-label">Timeline</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['timeline']) ?></span>
            </div>
            <?php endif; ?>

            <?php if (!empty($selectedLead['address'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-location-dot detail-field-icon"></i>
                <span class="detail-field-label">Address</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['address']) ?></span>
            </div>
            <?php endif; ?>

            <div class="detail-field">
                <i class="fa-solid fa-robot detail-field-icon"></i>
                <span class="detail-field-label">Bot</span>
                <span class="detail-field-val">LVP Renewables</span>
            </div>

            <div class="detail-field">
                <i class="fa-solid fa-calendar-days detail-field-icon"></i>
                <span class="detail-field-label">Date</span>
                <span class="detail-field-val">
                    <?= $selectedLead['created_at'] ? date('M j, Y g:i a', strtotime($selectedLead['created_at'])) : (isset($selectedLead['submitted_at']) ? date('M j, Y g:i a', strtotime($selectedLead['submitted_at'])) : '—') ?>
                </span>
            </div>

            <?php if (!empty($selectedLead['source_url'])): ?>
            <div class="detail-field" style="align-items:flex-start;">
                <i class="fa-solid fa-link detail-field-icon" style="margin-top:2px;"></i>
                <span class="detail-field-label">Source URL</span>
                <a href="<?= htmlspecialchars($selectedLead['source_url']) ?>" target="_blank"
                   style="color:var(--teal);font-size:0.75rem;flex:1;word-break:break-all;overflow:hidden;">
                    <?= htmlspecialchars(substr($selectedLead['source_url'], 0, 50)) ?>...
                </a>
            </div>
            <?php endif; ?>

            <?php if (!empty($selectedLead['referral_source'])): ?>
            <div class="detail-field">
                <i class="fa-solid fa-share-nodes detail-field-icon"></i>
                <span class="detail-field-label">Referral</span>
                <span class="detail-field-val"><?= htmlspecialchars($selectedLead['referral_source']) ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Status badge -->
        <div class="detail-section">
            <span class="badge <?= $selectedLead['status'] === 'closed' ? 'badge-grey' : 'badge-green' ?>">
                <?= strtoupper($selectedLead['status'] ?? 'open') ?>
            </span>
        </div>

        <?php else: ?>
        <div class="empty-state" style="height:100%;">
            <div class="empty-state-icon"><i class="fa-solid fa-user-tie"></i></div>
            <h3>Lead Details</h3>
            <p>Select a lead to see their full details here.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Note Modal Template -->
<div id="noteModalContainer"></div>

<script>
// ─── Tab Switching ────────────────────────────────────────
function switchTab(tabKey) {
    document.querySelectorAll('.tab-pane').forEach(p => p.style.display = 'none');
    document.querySelectorAll('.center-tab').forEach(t => t.classList.remove('active'));

    const pane = document.getElementById('tab-' + tabKey);
    if (pane) {
        pane.style.display = tabKey === 'conversation' ? 'flex' : 'block';
    }
    event.target.classList.add('active');
}

// ─── Scroll conversation to bottom ───────────────────────
const convBody = document.getElementById('convBody');
if (convBody) convBody.scrollTop = convBody.scrollHeight;

// ─── Close Lead (Archive) ──────────────────────────────────
function closeLead(id) {
    const drop = document.getElementById('cbActionDropdown');
    if (drop) drop.classList.remove('show');
    
    // Inject lost reasons from PHP into JS
    const reasons = <?= json_encode(array_column($lostReasons, 'name')) ?>;
    let optionsHtml = '<option value="">Select a reason...</option>';
    reasons.forEach(r => {
        const safeR = r.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        optionsHtml += `<option value="${safeR}">${safeR}</option>`;
    });
    
    const modal = cbModal(`
        <div class="cb-modal-header">
            <span class="cb-modal-title">Close Deal</span>
            <button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Why was this deal lost?</label>
            <select class="form-control-cb" id="lostReasonSelect">
                ${optionsHtml}
            </select>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" style="background:var(--red);" onclick="confirmCloseLead(${id})">Close Deal</button>
        </div>
    `);
}

function confirmCloseLead(id) {
    const reason = document.getElementById('lostReasonSelect').value;
    if (!reason) { cbToast('Please select a reason', 'warning'); return; }
    
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'close', id: id, lost_reason: reason, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(res => {
        document.querySelector('.cb-modal-backdrop')?.remove();
        if(res.success) {
            cbToast('Deal closed', 'success');
            setTimeout(() => window.location.href = 'index.php?page=inbox', 600);
        } else {
            cbToast(res.error || 'Failed to archive', 'error');
        }
    });
}

// ════════════════════════════════════════════════════════════
// LIVE SEARCH — Global Search Box (#globalSearch)
// ════════════════════════════════════════════════════════════
(function () {
    const searchInput  = document.getElementById('globalSearch');
    if (!searchInput) return;

    const leadScroll   = document.querySelector('.lead-list-scroll');
    const allRows      = () => Array.from(document.querySelectorAll('.lead-row'));
    const fab          = document.querySelector('.lead-list-fab');

    // Current page status filter (open / closed / all)
    const urlParams    = new URLSearchParams(window.location.search);
    const pageStatus   = urlParams.get('status') || 'open';

    let debounceTimer  = null;
    let ajaxCtrl       = null;
    let lastQ          = '';

    // — Empty state placeholder for search results
    let noResultsEl = document.getElementById('search-no-results');
    if (!noResultsEl) {
        noResultsEl = document.createElement('div');
        noResultsEl.id = 'search-no-results';
        noResultsEl.style.cssText = 'display:none;padding:30px 20px;text-align:center;color:var(--text-muted);font-size:0.88rem;';
        noResultsEl.innerHTML = '<i class="fa-solid fa-search" style="font-size:1.6rem;opacity:.3;display:block;margin-bottom:8px;"></i><span id="search-no-results-msg">No results</span>';
        leadScroll && leadScroll.insertBefore(noResultsEl, fab);
    }

    // — Highlight matching text in a string
    function highlight(text, q) {
        if (!q || !text) return text || '';
        const safe = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        return text.replace(new RegExp('(' + safe + ')', 'gi'), '<mark style="background:rgba(20,184,166,.25);color:inherit;border-radius:2px;padding:0 2px;">$1</mark>');
    }

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // — Client-side filter on loaded rows
    function clientFilter(q) {
        const rows  = allRows();
        const ql    = q.toLowerCase();
        let visible = 0;

        rows.forEach(row => {
            const name     = (row.dataset.name     || '').toLowerCase();
            const email    = (row.dataset.email    || '').toLowerCase();
            const phone    = (row.dataset.phone    || '').toLowerCase();
            const interest = (row.dataset.interest || '').toLowerCase();

            const matches  = !ql ||
                name.includes(ql) || email.includes(ql) ||
                phone.includes(ql) || interest.includes(ql);

            row.style.display = matches ? 'flex' : 'none';
            if (matches) visible++;

            // Highlight name inside row
            const nameEl = row.querySelector('.lead-row-name');
            if (nameEl) {
                const rawName = row.dataset.name || '';
                // Capitalise first letter for display
                const dispName = rawName.charAt(0).toUpperCase() + rawName.slice(1);
                nameEl.innerHTML = ql ? highlight(escHtml(dispName), q) : escHtml(dispName);
            }
        });

        return visible;
    }

    // — Render AJAX rows into the lead list
    function renderAjaxRows(rows, q) {
        // Remove old AJAX rows
        document.querySelectorAll('.lead-row.ajax-result').forEach(r => r.remove());

        const avatarColors = ['#14b8a6','#3b82f6','#8b5cf6','#f59e0b','#ef4444','#10b981','#06b6d4','#ec4899'];
        function avatarColor(name) {
            let h = 0;
            for (let i = 0; i < name.length; i++) h = (Math.imul(31, h) + name.charCodeAt(i)) | 0;
            return avatarColors[Math.abs(h) % avatarColors.length];
        }
        function timeAgoJs(dateStr) {
            if (!dateStr) return '';
            const diff = Math.floor((Date.now() - new Date(dateStr).getTime()) / 1000);
            if (diff < 60)     return 'just now';
            if (diff < 3600)   return Math.floor(diff/60)   + 'm ago';
            if (diff < 86400)  return Math.floor(diff/3600)  + 'h ago';
            if (diff < 604800) return Math.floor(diff/86400) + 'd ago';
            return Math.floor(diff/604800) + 'w ago';
        }

        rows.forEach(lead => {
            const name    = lead.name || 'Unknown';
            const type    = lead.path_taken || 'Enquiry';
            const color   = avatarColor(name);
            const initial = name.charAt(0).toUpperCase();
            const t       = timeAgoJs(lead.created_at);
            const unread  = !lead.is_read;
            const starred = lead.is_starred;

            const el = document.createElement('a');
            el.className = 'lead-row ajax-result';
            el.href = `index.php?page=inbox&status=${pageStatus}&lead=${lead.id}`;
            el.dataset.name     = name.toLowerCase();
            el.dataset.email    = (lead.email || '').toLowerCase();
            el.dataset.phone    = lead.phone || '';
            el.dataset.interest = (lead.interest || '').toLowerCase();
            el.style.cssText = 'text-decoration:none;display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--border-light);cursor:pointer;transition:background var(--transition);';

            el.innerHTML = `
                <div class="lead-avatar" style="background:${color};position:relative;">
                    ${escHtml(initial)}
                    ${unread ? '<span class="lead-unread-dot"></span>' : ''}
                </div>
                <div class="lead-row-info">
                    <div class="lead-row-name" style="${unread ? 'font-weight:700;' : ''}">${highlight(escHtml(name), q)}</div>
                    <div class="lead-row-type">${escHtml(type)}</div>
                </div>
                <div class="lead-row-meta">
                    <span class="lead-row-time">${t}</span>
                    <span class="lead-star ${starred ? 'active' : ''}" data-id="${lead.id}">
                        <i class="fa-${starred ? 'solid' : 'regular'} fa-star"></i>
                    </span>
                </div>`;

            if (fab) leadScroll.insertBefore(el, fab);
            else leadScroll.appendChild(el);
        });
    }

    // — Main search handler
    function doSearch(q) {
        lastQ = q;

        // 1) Client-side instant filter
        const visible = clientFilter(q);

        if (!q) {
            // Cleared — restore all rows, remove AJAX rows, hide empty state
            document.querySelectorAll('.lead-row.ajax-result').forEach(r => r.remove());
            noResultsEl.style.display = 'none';
            return;
        }

        // 2) If client-side found results, show them. AJAX runs in background for completeness.
        noResultsEl.style.display = visible === 0 ? 'block' : 'none';
        document.getElementById('search-no-results-msg').textContent =
            visible === 0 ? `No results for "${q}"` : '';

        // 3) AJAX — fetch from DB for full accuracy
        if (ajaxCtrl) ajaxCtrl.abort();
        ajaxCtrl = new AbortController();

        const url = `${CB_BASE}api/leads.php?action=search&q=${encodeURIComponent(q)}&status=${pageStatus}&limit=100`;
        fetch(url, { signal: ajaxCtrl.signal, credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (!data.success || lastQ !== q) return;

                // Hide all existing PHP-rendered rows
                allRows().forEach(r => {
                    if (!r.classList.contains('ajax-result')) r.style.display = 'none';
                });
                // Remove old ajax rows
                document.querySelectorAll('.lead-row.ajax-result').forEach(r => r.remove());

                if (!data.rows || !data.rows.length) {
                    noResultsEl.style.display = 'block';
                    document.getElementById('search-no-results-msg').textContent = `No results for "${q}"`;
                    return;
                }

                noResultsEl.style.display = 'none';
                renderAjaxRows(data.rows, q);
            })
            .catch(() => {}); // AbortError — ignore
    }

    // — Debounced input handler
    searchInput.addEventListener('input', function () {
        const q = this.value.trim();
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => doSearch(q), 220);
    });

    // — Escape clears search
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            this.value = '';
            doSearch('');
        }
    });

    // — Focus shortcut: Ctrl+K or / (not in input)
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            searchInput.focus();
            searchInput.select();
        }
    });
})();
// ════════════════════════════════════════════════════════════

// ─── Filter Dropdown Toggle ──────────────────────────────────────────────
const filterBtn = document.getElementById('filterIconBtn');
const filterDropdown = document.getElementById('cbFilterDropdown');
if (filterBtn && filterDropdown) {
    filterBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        filterDropdown.classList.toggle('show');
    });
    document.addEventListener('click', (e) => {
        if (!filterBtn.contains(e.target) && !filterDropdown.contains(e.target)) {
            filterDropdown.classList.remove('show');
        }
    });

    // Attach listener to checkboxes
    const checkboxes = filterDropdown.querySelectorAll('input[type="checkbox"]');
    checkboxes.forEach(cb => cb.addEventListener('change', applyFilters));
}

function applyFilters() {
    const statusCbs = Array.from(document.querySelectorAll('.flt-status:checked')).map(cb => cb.value);
    const channelCbs = Array.from(document.querySelectorAll('.flt-channel:checked')).map(cb => cb.value);
    const rows = document.querySelectorAll('.lead-row');

    rows.forEach(row => {
        let showStatus = true;
        let showChannel = true;

        if (statusCbs.length > 0) {
            showStatus = false;
            if (statusCbs.includes('unassigned') && row.dataset.unassigned === '1') showStatus = true;
            if (statusCbs.includes('priority') && row.dataset.priority === '1') showStatus = true;
            if (statusCbs.includes('archived') && row.dataset.archived === '1') showStatus = true;
        }

        if (channelCbs.length > 0) {
            showChannel = false;
            if (channelCbs.includes(row.dataset.channel)) showChannel = true;
        }

        if (showStatus && showChannel) {
            row.style.display = 'flex';
        } else {
            row.style.display = 'none';
        }
    });
}

function reopenLead(id) {
    const drop = document.getElementById('cbActionDropdown');
    if (drop) drop.classList.remove('show');
    
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'reopen', id, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) { cbToast('Enquiry reopened', 'success'); setTimeout(() => window.location.href = 'index.php?page=inbox', 800); }
    });
}

// ─── Update Stage ─────────────────────────────────────────
function updateStage(id, stage) {
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'stage', id, stage, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) cbToast('Stage updated', 'success');
        else cbToast(d.error || 'Error', 'error');
    });
}

// ─── Send Reply (UI only for now) ─────────────────────────
function sendReply(id) {
    const text = document.getElementById('replyText').value.trim();
    if (!text) return;
    document.getElementById('replyText').value = '';
    
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'send_reply', id, message: text, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) {
            cbToast('Reply logged successfully (SMTP mocked)', 'success');
            setTimeout(() => location.reload(), 600);
        } else {
            cbToast(d.error || 'Error sending reply', 'error');
        }
    });
}

// ─── Note Modal ───────────────────────────────────────────
function openNoteModal(leadId) {
    const modal = cbModal(`
        <div class="cb-modal-header">
            <span class="cb-modal-title">📝 Add Note</span>
            <button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Note</label>
            <textarea class="form-control-cb" id="noteText" rows="4" placeholder="Write your note here..." style="resize:vertical;"></textarea>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="saveNote(${leadId})">Save Note</button>
        </div>
    `);
    modal.querySelector('#noteText').focus();
}

function saveNote(leadId) {
    const text = document.getElementById('noteText').value.trim();
    if (!text) { cbToast('Please write a note', 'warning'); return; }
    fetch(`${CB_BASE}api/notes.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'add', lead_id: leadId, text, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        document.querySelector('.cb-modal-backdrop')?.remove();
        if (d.success) { cbToast('Note saved', 'success'); setTimeout(() => location.reload(), 700); }
        else cbToast(d.error || 'Error', 'error');
    });
}

// ─── Task Modal ───────────────────────────────────────────
function openTaskModal(leadId) {
    cbModal(`
        <div class="cb-modal-header">
            <span class="cb-modal-title">✅ Add Task</span>
            <button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Task Title</label>
            <input type="text" class="form-control-cb" id="taskTitle" placeholder="e.g. Follow up call">
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Due Date</label>
            <input type="datetime-local" class="form-control-cb" id="taskDue">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="saveTask(${leadId})">Save Task</button>
        </div>
    `);
}

function saveTask(leadId) {
    const title = document.getElementById('taskTitle').value.trim();
    const due   = document.getElementById('taskDue').value;
    if (!title) { cbToast('Please enter a task title', 'warning'); return; }
    fetch(`${CB_BASE}api/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'add', lead_id: leadId, title, due_date: due, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        document.querySelector('.cb-modal-backdrop')?.remove();
        if (d.success) { cbToast('Task created', 'success'); setTimeout(() => location.reload(), 700); }
        else cbToast(d.error || 'Error', 'error');
    });
}

function toggleTask(taskId) {
    fetch(`${CB_BASE}api/tasks.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'toggle', id: taskId, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) setTimeout(() => location.reload(), 300);
    });
}

function openAddLeadModal() {
    const backdrop = document.createElement('div');
    backdrop.className = 'cb-drawer-backdrop';
    
    // Today's date for default
    const today = new Date().toISOString().split('T')[0];

    backdrop.innerHTML = `
        <div class="cb-drawer">
            <div class="cb-drawer-header">
                <span>Add Enquiry</span>
                <button class="cb-drawer-close" onclick="closeDrawer(this)">×</button>
            </div>
            <div class="cb-drawer-body">
                <div class="drawer-section-title">Contact Details</div>
                <div class="drawer-grid">
                    <input type="text" class="form-control-cb" id="dlFirstName" placeholder="First Name" autocomplete="off">
                    <input type="text" class="form-control-cb" id="dlLastName" placeholder="Last Name" autocomplete="off">
                    <input type="email" class="form-control-cb" id="dlEmail" placeholder="Email" autocomplete="off">
                    <input type="text" class="form-control-cb" id="dlPhone" placeholder="Phone" autocomplete="off">
                </div>

                <div class="drawer-section-title">Enquiry Type</div>
                <div class="drawer-grid">
                    <select class="form-control-cb drawer-full" id="dlEnquiryType">
                        <option value="">Select Enquiry Type</option>
                        <option value="Get a Quote">Get a Quote</option>
                        <option value="Send a General Enquiry">Send a General Enquiry</option>
                        <option value="Book a Consultation">Book a Consultation</option>
                    </select>
                </div>

                <div class="drawer-section-title">Pipeline</div>
                <div class="drawer-grid">
                    <select class="form-control-cb drawer-full" id="dlStage">
                        <option value="New Enquiries">New Enquiries</option>
                        <option value="Contacting">Contacting</option>
                        <option value="Quoted">Quoted</option>
                        <option value="Won">Won</option>
                        <option value="Lost">Lost</option>
                    </select>
                </div>

                <div class="drawer-grid" style="margin-top:16px;">
                    <div class="drawer-full">
                        <label style="font-size:0.8rem;color:var(--text-muted);display:block;margin-bottom:4px;">Date of Enquiry</label>
                        <input type="date" class="form-control-cb" id="dlDate" value="${today}">
                    </div>
                </div>

                <div class="drawer-section-title">Notes</div>
                <textarea class="form-control-cb drawer-full" id="dlNotes" rows="3" placeholder="Start writing notes... use @ to mention a colleague"></textarea>
            </div>
            <div class="cb-drawer-footer">
                <button class="btn btn-ghost" onclick="closeDrawer(this)">Cancel</button>
                <button class="btn btn-primary" onclick="submitAddLeadDrawer(this)">Save</button>
            </div>
        </div>
    `;
    
    document.body.appendChild(backdrop);
    // Trigger animation
    setTimeout(() => backdrop.classList.add('show'), 10);
}

function closeDrawer(btn) {
    const backdrop = btn.closest('.cb-drawer-backdrop');
    backdrop.classList.remove('show');
    setTimeout(() => backdrop.remove(), 300);
}

function submitAddLeadDrawer(btn) {
    const data = {
        action: 'add_lead',
        csrf_token: CB_CSRF,
        first_name: document.getElementById('dlFirstName').value.trim(),
        last_name: document.getElementById('dlLastName').value.trim(),
        email: document.getElementById('dlEmail').value.trim(),
        phone: document.getElementById('dlPhone').value.trim(),
        interest: document.getElementById('dlEnquiryType').value,
        stage: document.getElementById('dlStage').value,
        assigned: '',
        date: document.getElementById('dlDate').value,
        notes: document.getElementById('dlNotes').value.trim()
    };
    
    if (!data.first_name && !data.last_name && !data.email && !data.phone) {
        cbToast('Please enter at least a name or contact detail', 'warning');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = 'Saving...';

    fetch('${CB_BASE}api/leads.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(data)
    }).then(r => r.json()).then(res => {
        if (res.success) {
            cbToast('Enquiry added successfully', 'success');
            closeDrawer(btn);
            setTimeout(() => location.reload(), 600);
        } else {
            cbToast(res.error || 'Error adding enquiry', 'error');
            btn.disabled = false;
            btn.innerHTML = 'Save';
        }
    }).catch(err => {
        cbToast('Network error', 'error');
        btn.disabled = false;
        btn.innerHTML = 'Save';
    });
}

function openEditLeadModal(id) {
    // Ideally we would populate the current name, but we don't have it in JS scope easily unless passed.
    // For now we'll just ask for the new name.
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Edit Contact Name</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">New Contact Name</label>
            <input type="text" class="form-control-cb" id="editLeadName" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="
                const n=document.getElementById('editLeadName').value.trim();
                if(n) { 
                    fetch('${CB_BASE}api/leads.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ action: 'edit_lead', id: ${id}, name: n, csrf_token: CB_CSRF })
                    }).then(r => r.json()).then(d => {
                        if (d.success) { cbToast('Lead updated', 'success'); setTimeout(() => location.reload(), 600); }
                        else cbToast(d.error || 'Error', 'error');
                    });
                    this.closest('.cb-modal-backdrop').remove(); 
                }
            ">Save</button>
        </div>
    `);
}

function promptAddLeadExtra(id) {
    const fields = <?= json_encode($allExtraFields) ?>;
    let options = '<option value="">Select Field...</option>';
    fields.forEach(f => {
        options += '<option value="'+f.id+'">'+f.field_name+'</option>';
    });

    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Extra Info</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Select Field</label>
            <select class="form-control-cb" id="extraFieldId">
                ${options}
            </select>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Value</label>
            <input type="text" class="form-control-cb" id="extraFieldValue" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="
                const f=document.getElementById('extraFieldId').value;
                const v=document.getElementById('extraFieldValue').value.trim();
                if(f && v) { 
                    fetch('${CB_BASE}api/leads.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ action: 'add_extra', id: ${id}, field_id: f, value: v, csrf_token: CB_CSRF })
                    }).then(r => r.json()).then(d => {
                        if (d.success) location.reload();
                        else cbToast(d.error || 'Error', 'error');
                    });
                    this.closest('.cb-modal-backdrop').remove(); 
                } else { cbToast('Please fill all fields', 'warning'); }
            ">Save</button>
        </div>
    `);
}

function deleteLeadExtra(lei_id) {
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'delete_extra', lei_id, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) location.reload();
    });
}

function promptAddLeadProduct(id) {
    const prods = <?= json_encode($allProducts) ?>;
    let options = '<option value="">Select Product...</option>';
    prods.forEach(p => {
        options += '<option value="'+p.id+'">'+p.name+'</option>';
    });

    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Product to Deal</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Select Product</label>
            <select class="form-control-cb" id="leadProductId">
                ${options}
            </select>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Quantity</label>
            <input type="number" class="form-control-cb" id="leadProductQty" value="1" min="1">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="
                const p=document.getElementById('leadProductId').value;
                const q=document.getElementById('leadProductQty').value;
                if(p && q) { 
                    fetch('${CB_BASE}api/leads.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ action: 'add_product', id: ${id}, product_id: p, quantity: q, csrf_token: CB_CSRF })
                    }).then(r => r.json()).then(d => {
                        if (d.success) location.reload();
                        else cbToast(d.error || 'Error', 'error');
                    });
                    this.closest('.cb-modal-backdrop').remove(); 
                } else { cbToast('Please select a product', 'warning'); }
            ">Save</button>
        </div>
    `);
}

function deleteLeadProduct(lp_id) {
    fetch(`${CB_BASE}api/leads.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'delete_product', lp_id, csrf_token: CB_CSRF })
    }).then(r => r.json()).then(d => {
        if (d.success) location.reload();
    });
}
function deleteLeadData(id) {
    const drop = document.getElementById('cbActionDropdown');
    if (drop) drop.classList.remove('show');
    
    cbConfirm('Are you sure you want to permanently delete this lead? This cannot be undone.', () => {
        fetch(`${CB_BASE}api/leads.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ action: 'delete_lead', id: id, csrf_token: CB_CSRF })
        }).then(r => r.json()).then(d => {
            if (d.success) window.location.href = 'index.php?page=inbox';
            else cbToast(d.error || 'Error', 'error');
        });
    });
}

function copyShareLink(id, token) {
    const baseUrl = window.location.href.split('/chatbot-admin/')[0] + '/public_chat.php';
    const url = `${baseUrl}?id=${id}&token=${token}`;
    navigator.clipboard.writeText(url).then(() => {
        cbToast('Public sharing link copied to clipboard!', 'success');
        document.getElementById('cbActionDropdown').classList.remove('show');
    });
}

const actionBtn = document.getElementById('actionIconBtn');
const actionDrop = document.getElementById('cbActionDropdown');
if (actionBtn && actionDrop) {
    actionBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        actionDrop.classList.toggle('show');
    });
    document.addEventListener('click', (e) => {
        if (!actionBtn.contains(e.target) && !actionDrop.contains(e.target)) {
            actionDrop.classList.remove('show');
        }
    });
}
</script>
