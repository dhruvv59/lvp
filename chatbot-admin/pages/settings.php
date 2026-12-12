<?php
// ─── Settings Page ──────────────────────────────
$tab = $_GET['tab'] ?? 'profile';
$allowedTabs = ['profile', 'users', 'lost_reasons', 'sources', 'products', 'extra_info', 'templates'];
if (!in_array($tab, $allowedTabs)) $tab = 'profile';
$subTab = $_GET['sub'] ?? 'users';

$user = cbCurrentUser();

// Fetch required data based on tab
$lostReasons = [];
if ($tab === 'lost_reasons') {
    try { $lostReasons = $cbPdo->query("SELECT * FROM chatbot_lost_reasons ORDER BY name ASC")->fetchAll(); } catch(Throwable $e){}
}

$sources = [];
if ($tab === 'sources') {
    try { $sources = $cbPdo->query("SELECT * FROM chatbot_enquiry_sources ORDER BY name ASC")->fetchAll(); } catch(Throwable $e){}
}

$adminUsers = [];
if ($tab === 'users') {
    try { $adminUsers = $cbPdo->query("SELECT id, name, email, type, status, last_login, created_at FROM chatbot_admin_users ORDER BY name ASC")->fetchAll(); } catch(Throwable $e){}
}

$products = [];
if ($tab === 'products') {
    try { $products = $cbPdo->query("SELECT * FROM chatbot_products ORDER BY name ASC")->fetchAll(); } catch(Throwable $e){}
}

$extraFields = [];
if ($tab === 'extra_info') {
    try { $extraFields = $cbPdo->query("SELECT * FROM chatbot_extra_fields ORDER BY field_name ASC")->fetchAll(); } catch(Throwable $e){}
}

$templates = [];
if ($tab === 'templates') {
    try { $templates = $cbPdo->query("SELECT * FROM chatbot_reply_templates ORDER BY name ASC")->fetchAll(); } catch(Throwable $e){}
}
?>

<div class="settings-layout">
    <div class="settings-sidebar">
        <div class="settings-nav-group">
            <div class="settings-nav-label">Preferences</div>
            <a href="index.php?page=settings&tab=profile" class="settings-nav-item <?= $tab === 'profile' ? 'active' : '' ?>">
                <i class="fa-solid fa-user"></i> Profile & Password
            </a>
        </div>
        
        <div class="settings-nav-group">
            <div class="settings-nav-label">Account</div>
            <a href="index.php?page=settings&tab=users" class="settings-nav-item <?= $tab === 'users' ? 'active' : '' ?>">
                <i class="fa-solid fa-users"></i> Users & Notifications
            </a>
            <a href="index.php?page=settings&tab=lost_reasons" class="settings-nav-item <?= $tab === 'lost_reasons' ? 'active' : '' ?>">
                <i class="fa-solid fa-ban"></i> Lost Reasons
            </a>
            <a href="index.php?page=settings&tab=sources" class="settings-nav-item <?= $tab === 'sources' ? 'active' : '' ?>">
                <i class="fa-solid fa-bullhorn"></i> Enquiry Sources
            </a>
            <a href="index.php?page=settings&tab=products" class="settings-nav-item <?= $tab === 'products' ? 'active' : '' ?>">
                <i class="fa-solid fa-box"></i> Products
            </a>
            <a href="index.php?page=settings&tab=extra_info" class="settings-nav-item <?= $tab === 'extra_info' ? 'active' : '' ?>">
                <i class="fa-solid fa-table-list"></i> Extra Info Fields
            </a>
            <a href="index.php?page=settings&tab=templates" class="settings-nav-item <?= $tab === 'templates' ? 'active' : '' ?>">
                <i class="fa-solid fa-file-lines"></i> Reply Templates
            </a>
        </div>
    </div>
    
    <div class="settings-content">
        <?php if ($tab === 'profile'): ?>
        <div class="settings-section">
            <h3>Profile Settings</h3>
            <p>Manage your personal information and password.</p>
            
            <div style="max-width:500px;">
                <div class="form-group-cb">
                    <label class="form-label-cb">Name</label>
                    <input type="text" class="form-control-cb" value="<?= htmlspecialchars($user['name']) ?>" readonly>
                </div>
                <div class="form-group-cb">
                    <label class="form-label-cb">Email Address</label>
                    <input type="email" class="form-control-cb" value="<?= htmlspecialchars($user['email']) ?>" readonly>
                </div>
                
                <h4 style="margin-top:30px;">Update Password</h4>
                <div class="form-group-cb">
                    <label class="form-label-cb">New Password</label>
                    <input type="password" class="form-control-cb" id="newPass">
                </div>
                <button class="btn btn-primary" onclick="updatePassword()">Update Password</button>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'lost_reasons'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Lost Reasons</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Identify common reasons for losing opportunities.</p>
                </div>
                <button class="btn btn-primary btn-sm" onclick="promptAddLostReason()">+ Add Lost Reason</button>
            </div>
            
            <table class="cb-table">
                <thead><tr><th style="width:50px;">#</th><th>Name</th><th style="width:150px;">Actions</th></tr></thead>
                <tbody>
                    <?php $i=1; foreach ($lostReasons as $lr): ?>
                    <tr>
                        <td><?= $i++ ?></td>
                        <td><?= htmlspecialchars($lr['name']) ?></td>
                        <td>
                            <button class="btn btn-ghost btn-sm" onclick="promptEditLostReason(<?= $lr['id'] ?>, '<?= htmlspecialchars(addslashes($lr['name'])) ?>')">Edit</button>
                            <button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteItem('delete_lost_reason', <?= $lr['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'sources'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Enquiry Sources</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Track effectiveness of marketing channels.</p>
                </div>
                <button class="btn btn-primary btn-sm" onclick="promptAddSource()">+ Add Source</button>
            </div>
            
            <table class="cb-table">
                <thead><tr><th style="width:50px;">#</th><th>Name</th><th style="width:150px;">Actions</th></tr></thead>
                <tbody>
                    <?php $i=1; foreach ($sources as $src): ?>
                    <tr>
                        <td><?= $i++ ?></td>
                        <td><?= htmlspecialchars($src['name']) ?></td>
                        <td>
                            <button class="btn btn-ghost btn-sm" onclick="promptEditSource(<?= $src['id'] ?>, '<?= htmlspecialchars(addslashes($src['name'])) ?>')">Edit</button>
                            <button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteItem('delete_source', <?= $src['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'products'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Products</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Products can be added to enquiries to keep track of what your customers are interested in.</p>
                </div>
                <div>
                    <input type="file" id="importProductsFile" accept=".csv" style="display:none;" onchange="handleImportProducts(this)">
                    <button class="btn btn-outline btn-sm" onclick="document.getElementById('importProductsFile').click()">Import CSV</button>
                    <a href="api/export_products.php" class="btn btn-outline btn-sm" style="text-decoration:none;">Export CSV</a>
                    <button class="btn btn-primary btn-sm" onclick="promptAddProduct()">+ Add Product</button>
                </div>
            </div>
            
            <?php if(empty($products)): ?>
                <div class="empty-state"><div class="empty-state-icon"><i class="fa-solid fa-box-open"></i></div><p>No products added yet.</p></div>
            <?php else: ?>
            <table class="cb-table">
                <thead><tr><th>Name</th><th>Price</th><th>Frequency</th><th style="width:100px;">Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                        <td>€<?= number_format($p['price'], 2) ?></td>
                        <td><span class="badge badge-grey"><?= htmlspecialchars($p['frequency']) ?></span></td>
                        <td>
                            <button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteItem('delete_product', <?= $p['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'extra_info'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Extra Info Fields</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Input extra information that you collect from customers during your sales process.</p>
                </div>
                <button class="btn btn-primary btn-sm" onclick="promptAddExtraField()">+ Add New Field</button>
            </div>
            
            <?php if(empty($extraFields)): ?>
                <div class="empty-state"><div class="empty-state-icon"><i class="fa-solid fa-table-list"></i></div><p>No custom fields created yet.</p></div>
            <?php else: ?>
            <table class="cb-table">
                <thead><tr><th>Name</th><th>Type</th><th>Created Date</th><th style="width:100px;">Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($extraFields as $ef): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($ef['field_name']) ?></strong></td>
                        <td><span class="badge badge-grey"><?= htmlspecialchars($ef['field_type']) ?></span></td>
                        <td><?= date('d/M/Y', strtotime($ef['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteItem('delete_extra_field', <?= $ef['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'templates'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Reply Templates</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Create reusable templates for replying to enquiries.</p>
                </div>
                <button class="btn btn-primary btn-sm" onclick="promptAddTemplate()">Create Template</button>
            </div>
            
            <?php if(empty($templates)): ?>
                <div class="empty-state"><div class="empty-state-icon"><i class="fa-solid fa-file-lines"></i></div><h3>You don't have any templates.</h3></div>
            <?php else: ?>
            <table class="cb-table">
                <thead><tr><th>Name</th><th>Preview</th><th style="width:100px;">Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($templates as $t): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($t['name']) ?></strong></td>
                        <td style="color:var(--text-muted);font-size:0.85rem;max-width:300px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars(substr($t['body'],0,80)) ?>...</td>
                        <td>
                            <button class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="deleteItem('delete_template', <?= $t['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <?php if ($tab === 'users'): ?>
        <div class="settings-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <h3 style="margin:0;">Users & Notifications</h3>
                    <p style="margin:0;font-size:0.85rem;color:var(--text-muted);">Add users and manage their EnquiryBot notifications.</p>
                </div>
                <button class="btn btn-primary btn-sm" onclick="promptAddUser()">+ Add User</button>
            </div>
            
            <div class="sub-tabs" style="display:flex;gap:20px;border-bottom:1px solid var(--border-light);margin-bottom:20px;padding-bottom:10px;">
                <a href="index.php?page=settings&tab=users&sub=users" style="text-decoration:none;font-weight:600;color:<?= $subTab === 'users' ? 'var(--teal)' : 'var(--text-muted)' ?>;">Users</a>
                <a href="index.php?page=settings&tab=users&sub=usage" style="text-decoration:none;font-weight:600;color:<?= $subTab === 'usage' ? 'var(--teal)' : 'var(--text-muted)' ?>;">Usage Report</a>
            </div>

            <?php if ($subTab === 'users'): ?>
            <table class="cb-table">
                <thead><tr><th>Name</th><th>Type</th><th>Email</th><th>Status</th><th>Last Login</th></tr></thead>
                <tbody>
                    <?php foreach ($adminUsers as $au): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($au['name']) ?></strong></td>
                        <td><span class="badge badge-grey"><?= ucfirst(htmlspecialchars($au['type'])) ?></span></td>
                        <td><?= htmlspecialchars($au['email']) ?></td>
                        <td>
                            <span class="badge <?= $au['status'] === 'active' ? 'badge-green' : 'badge-red' ?>">
                                <?= ucfirst(htmlspecialchars($au['status'])) ?>
                            </span>
                        </td>
                        <td style="font-size:0.75rem;color:var(--text-muted);"><?= $au['last_login'] ? date('M j, Y H:i', strtotime($au['last_login'])) : '-' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php elseif ($subTab === 'usage'): ?>
            <table class="cb-table">
                <thead><tr><th>NAME</th><th>TYPE</th><th>EMAIL</th><th>DATE ADDED</th><th>LAST LOGGED IN</th></tr></thead>
                <tbody>
                    <?php foreach ($adminUsers as $au): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($au['name']) ?></strong></td>
                        <td><span class="badge badge-grey"><?= ucfirst(htmlspecialchars($au['type'])) ?></span></td>
                        <td><?= htmlspecialchars($au['email']) ?></td>
                        <td><?= date('d/M/Y', strtotime($au['created_at'])) ?></td>
                        <td><?= $au['last_login'] ? date('d/M/Y', strtotime($au['last_login'])) : '-' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function execApi(payload) {
    fetch(`${CB_BASE}api/settings.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({...payload, csrf_token: CB_CSRF})
    }).then(r => r.json()).then(d => {
        if (d.success) { cbToast('Saved successfully', 'success'); setTimeout(()=>location.reload(), 600); }
        else cbToast(d.error || 'Error', 'error');
    });
}
function deleteItem(action, id) {
    cbConfirm('Are you sure you want to delete this?', () => {
        execApi({action, id});
    });
}
function updatePassword() {
    const p = document.getElementById('newPass').value.trim();
    if(!p) return cbToast('Enter a password', 'warning');
    execApi({action: 'update_password', password: p});
}
function promptAddLostReason() {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Lost Reason</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Lost Reason Name</label>
            <input type="text" class="form-control-cb" id="modalInput1" placeholder="e.g. Too expensive" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="const v=document.getElementById('modalInput1').value.trim(); if(v) { execApi({action: 'add_lost_reason', name: v}); this.closest('.cb-modal-backdrop').remove(); }">Save</button>
        </div>
    `);
}
function promptEditLostReason(id, old) {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Edit Lost Reason</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Lost Reason Name</label>
            <input type="text" class="form-control-cb" id="modalInput1" value="${old}" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="const v=document.getElementById('modalInput1').value.trim(); if(v && v!=='${old}') { execApi({action: 'edit_lost_reason', id: ${id}, name: v}); this.closest('.cb-modal-backdrop').remove(); }">Save</button>
        </div>
    `);
}
function promptAddSource() {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Enquiry Source</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Source Name</label>
            <input type="text" class="form-control-cb" id="modalInput1" placeholder="e.g. Website" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="const v=document.getElementById('modalInput1').value.trim(); if(v) { execApi({action: 'add_source', name: v}); this.closest('.cb-modal-backdrop').remove(); }">Save</button>
        </div>
    `);
}
function promptEditSource(id, old) {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Edit Enquiry Source</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Source Name</label>
            <input type="text" class="form-control-cb" id="modalInput1" value="${old}" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="const v=document.getElementById('modalInput1').value.trim(); if(v && v!=='${old}') { execApi({action: 'edit_source', id: ${id}, name: v}); this.closest('.cb-modal-backdrop').remove(); }">Save</button>
        </div>
    `);
}
function promptAddProduct() {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Product</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Product Name</label>
            <input type="text" class="form-control-cb" id="prodName" placeholder="e.g. Solar Panel 5KW" autocomplete="off">
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Price (€)</label>
            <input type="number" class="form-control-cb" id="prodPrice" value="0">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="
                const n=document.getElementById('prodName').value.trim();
                const p=document.getElementById('prodPrice').value.trim();
                if(n && p) { execApi({action: 'add_product', name: n, price: parseFloat(p), frequency: 'one-time'}); this.closest('.cb-modal-backdrop').remove(); }
            ">Save</button>
        </div>
    `);
}
function promptAddExtraField() {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add Extra Field</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">Field Name</label>
            <input type="text" class="form-control-cb" id="modalInput1" placeholder="e.g. Roof Type" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="const v=document.getElementById('modalInput1').value.trim(); if(v) { execApi({action: 'add_extra_field', name: v, type: 'text'}); this.closest('.cb-modal-backdrop').remove(); }">Save</button>
        </div>
    `);
}
function promptAddTemplate() {
    const modal = cbModal(`
        <div class="cb-modal-header">
            <span class="cb-modal-title">Create Reply Template</span>
            <button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button>
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Template Name</label>
            <input type="text" class="form-control-cb" id="newTemplateName" placeholder="e.g. Follow-up message" autocomplete="off">
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Template Body</label>
            <textarea class="form-control-cb" id="newTemplateBody" rows="5" placeholder="Write your template here..." style="resize:vertical;"></textarea>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="saveNewTemplate()">Save</button>
        </div>
    `);
}

function saveNewTemplate() {
    const n = document.getElementById('newTemplateName').value.trim();
    const b = document.getElementById('newTemplateBody').value.trim();
    if (!n || !b) { cbToast('Please fill all fields', 'warning'); return; }
    document.querySelector('.cb-modal-backdrop')?.remove();
    execApi({action: 'add_template', name: n, body: b});
}
function promptAddUser() {
    cbModal(`
        <div class="cb-modal-header"><span class="cb-modal-title">Add User</span><button class="cb-modal-close" onclick="this.closest('.cb-modal-backdrop').remove()">×</button></div>
        <div class="form-group-cb">
            <label class="form-label-cb">User Name</label>
            <input type="text" class="form-control-cb" id="userName" placeholder="John Doe" autocomplete="off">
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">User Email</label>
            <input type="email" class="form-control-cb" id="userEmail" placeholder="john@example.com" autocomplete="off">
        </div>
        <div class="form-group-cb">
            <label class="form-label-cb">Temporary Password</label>
            <input type="text" class="form-control-cb" id="userPass" placeholder="password123" autocomplete="off">
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="this.closest('.cb-modal-backdrop').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="
                const n=document.getElementById('userName').value.trim();
                const e=document.getElementById('userEmail').value.trim();
                const p=document.getElementById('userPass').value.trim();
                if(n && e && p) { execApi({action: 'add_user', name: n, email: e, password: p, type: 'admin'}); this.closest('.cb-modal-backdrop').remove(); }
                else { cbToast('Please fill all fields', 'warning'); }
            ">Save</button>
        </div>
    `);
}
function handleImportProducts(input) {
    if (!input.files || !input.files[0]) return;
    const formData = new FormData();
    formData.append('csv_file', input.files[0]);
    formData.append('csrf_token', CB_CSRF);

    fetch(`${CB_BASE}api/import_products.php`, {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            cbToast(`Successfully imported ${data.imported} products.`, 'success');
            setTimeout(() => window.location.reload(), 1500);
        } else {
            cbToast(data.error || 'Failed to import products.', 'error');
        }
    })
    .catch(err => {
        cbToast('An error occurred during import.', 'error');
    });
    
    input.value = '';
}
</script>
