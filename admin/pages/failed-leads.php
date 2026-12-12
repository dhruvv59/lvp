<?php
/**
 * Failed Leads Dashboard
 * Displays leads that failed to sync to CRM or Email and allows retrying them.
 */
if (!defined('IS_ADMIN') && !isset($pdo)) { exit; }

require_permission('leads.view');

// Fetch failed leads
$stmt = $pdo->query("SELECT * FROM chatbot_leads WHERE db_status = 'success' AND (email_status = 'failed' OR api_status = 'failed') ORDER BY created_at DESC");
$failedLeads = $stmt->fetchAll(PDO::FETCH_ASSOC);
$count = count($failedLeads);
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fa-solid fa-triangle-exclamation text-danger"></i> Failed Leads</h2>
    <?php if ($count > 0): ?>
        <button id="retryAllBtn" class="btn btn-primary" onclick="retryFailedLeads()">
            <i class="fa-solid fa-rotate-right"></i> Retry All (<?= $count ?>)
        </button>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 16px;">
    <div class="card-body p-4">
        <?php if ($count === 0): ?>
            <div class="alert alert-success mb-0 text-center">
                <i class="fa-solid fa-check-circle"></i> Great! No failed leads found. Everything is fully synced.
            </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <i class="fa-solid fa-circle-exclamation"></i> <strong><?= $count ?> leads</strong> were saved to the database but failed to sync to the CRM or via Email due to network/API errors. Click "Retry All" to process them again.
            </div>
            
            <div id="retryConsole" style="display:none;" class="mb-4">
                <div class="card bg-dark text-light border-0">
                    <div class="card-body">
                        <h6 class="mb-2"><i class="fa-solid fa-terminal"></i> Retry Console Output</h6>
                        <pre id="retryLog" class="mb-0" style="color: #0f0; max-height: 200px; overflow-y: auto; font-size: 0.85rem;"></pre>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead style="border-bottom: 2px solid #e9ecef; background-color: #f8f9fa;">
                        <tr>
                            <th class="text-secondary fw-semibold py-3 border-0">ID</th>
                            <th class="text-secondary fw-semibold py-3 border-0">Date</th>
                            <th class="text-secondary fw-semibold py-3 border-0">Name</th>
                            <th class="text-secondary fw-semibold py-3 border-0">Email</th>
                            <th class="text-secondary fw-semibold py-3 border-0">Phone</th>
                            <th class="text-secondary fw-semibold py-3 border-0">Email Status</th>
                            <th class="text-secondary fw-semibold py-3 border-0">CRM Status</th>
                            <th class="text-secondary fw-semibold py-3 border-0 text-center">Error Reason</th>
                            <th class="text-secondary fw-semibold py-3 border-0 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody style="border-top: none;">
                        <?php foreach ($failedLeads as $lead): ?>
                            <tr style="border-bottom: 1px solid #f1f3f5;">
                                <td class="text-muted fw-bold">#<?= (int)$lead['id'] ?></td>
                                <td><span class="text-muted small"><?= date('d M Y, H:i', strtotime($lead['created_at'])) ?></span></td>
                                <td>
                                    <div class="text-truncate fw-bold text-dark" style="max-width: 150px;" title="<?= htmlspecialchars($lead['name']) ?>">
                                        <?= htmlspecialchars($lead['name']) ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-truncate text-muted" style="max-width: 180px;" title="<?= htmlspecialchars($lead['email']) ?>">
                                        <?= htmlspecialchars($lead['email']) ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-truncate text-muted" style="max-width: 150px;" title="<?= htmlspecialchars($lead['phone']) ?>">
                                        <?= htmlspecialchars($lead['phone']) ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($lead['email_status'] === 'failed'): ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-2 border border-danger border-opacity-25">Failed</span>
                                    <?php else: ?>
                                        <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-2 border border-success border-opacity-25">Success</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($lead['api_status'] === 'failed'): ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-2 border border-danger border-opacity-25">Failed</span>
                                    <?php else: ?>
                                        <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-2 border border-success border-opacity-25">Success</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if (!empty($lead['failed_reason'])): ?>
                                        <button class="btn btn-sm btn-light text-danger rounded-pill shadow-sm" data-bs-toggle="modal" data-bs-target="#errorModal<?= $lead['id'] ?>" title="View Error Details" style="font-weight: 500;">
                                            <i class="fa-solid fa-eye me-1"></i> View Error
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted bg-light rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 30px; height: 30px;"><i class="fa-solid fa-minus"></i></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-primary rounded-pill shadow-sm px-3" onclick="retrySingleLead(<?= (int)$lead['id'] ?>)" title="Retry this lead">
                                        <i class="fa-solid fa-rotate-right me-1"></i> Retry
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modals for Error Details -->
<?php foreach ($failedLeads as $lead): ?>
    <?php if (!empty($lead['failed_reason'])): ?>
        <div class="modal fade" id="errorModal<?= $lead['id'] ?>" tabindex="-1" aria-labelledby="errorModalLabel<?= $lead['id'] ?>" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="errorModalLabel<?= $lead['id'] ?>"><i class="fa-solid fa-circle-exclamation"></i> Error Details</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-1"><strong>Lead ID:</strong> #<?= (int)$lead['id'] ?></p>
                        <p class="mb-3"><strong>Customer Name:</strong> <?= htmlspecialchars($lead['name']) ?></p>
                        <h6 class="fw-bold border-bottom pb-2">Specific Error Reason:</h6>
                        <div class="alert alert-danger mt-3 mb-0" style="word-wrap: break-word; font-family: monospace;">
                            <?= htmlspecialchars($lead['failed_reason']) ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" onclick="bootstrap.Modal.getInstance(document.getElementById('errorModal<?= $lead['id'] ?>')).hide(); retrySingleLead(<?= (int)$lead['id'] ?>);">
                            <i class="fa-solid fa-rotate-right"></i> Retry Lead
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<script>
async function retryFailedLeads() {
    const btn = document.getElementById('retryAllBtn');
    const consoleDiv = document.getElementById('retryConsole');
    const logPre = document.getElementById('retryLog');

    if (!confirm('Are you sure you want to retry all failed leads? This may take a few moments.')) {
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Processing...';
    
    consoleDiv.style.display = 'block';
    logPre.innerHTML = 'Starting background sync... Please wait.\n';

    try {
        const response = await fetch('api/retry-failed-leads.php');
        const data = await response.json();

        if (data.success) {
            logPre.innerHTML += data.logs.join('\n') + '\n\n';
            logPre.innerHTML += '<span style="color:#fff;">' + data.message + ' Reloading page...</span>';
            setTimeout(() => {
                window.location.reload();
            }, 2500);
        } else {
            logPre.innerHTML += '<span style="color:#f00;">Error: ' + data.error + '</span>';
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Retry All';
        }
    } catch (err) {
        logPre.innerHTML += '<span style="color:#f00;">Critical Error: Could not reach the API.</span>';
        console.error(err);
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Retry All';
    }
}

async function retrySingleLead(leadId) {
    const consoleDiv = document.getElementById('retryConsole');
    const logPre = document.getElementById('retryLog');

    consoleDiv.style.display = 'block';
    logPre.innerHTML = 'Starting retry for Lead #' + leadId + '...\n';

    try {
        const response = await fetch('api/retry-failed-leads.php?id=' + leadId);
        const data = await response.json();

        if (data.success) {
            logPre.innerHTML += data.logs.join('\n') + '\n\n';
            logPre.innerHTML += '<span style="color:#fff;">' + data.message + ' Reloading page...</span>';
            setTimeout(() => {
                window.location.reload();
            }, 2500);
        } else {
            logPre.innerHTML += '<span style="color:#f00;">Error: ' + data.error + '</span>';
        }
    } catch (err) {
        logPre.innerHTML += '<span style="color:#f00;">Critical Error: Could not reach the API.</span>';
        console.error(err);
    }
}
</script>
