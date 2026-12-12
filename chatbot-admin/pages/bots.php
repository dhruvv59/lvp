<?php
// ─── Bots Manager Page ──────────────────────────────
?>
<div class="page-wrapper">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div>
            <h1>Bots</h1>
            <p>Manage your chatbot widgets and configurations.</p>
        </div>
        <!-- Create Bot button removed as it is not implemented yet -->
    </div>

    <div class="charts-grid">
        <div class="cb-card">
            <div class="cb-card-header">
                <span class="cb-card-title"><i class="fa-solid fa-code" style="color:var(--orange);margin-right:8px;"></i> Publish Settings (Default Widget)</span>
            </div>
            <div class="cb-card-body">
                <p style="font-size:0.85rem;color:var(--text-muted);margin-bottom:12px;">Add this code to the `&lt;head&gt;` of your website to display the standard bot widget.</p>
                <div style="position:relative;">
                    <textarea id="embedCodeArea" class="form-control-cb" style="font-family:monospace;font-size:0.8rem;height:100px;background:#1e2a3a;color:#e2e8f0;border:none;" readonly>&lt;script type="text/javascript" src="<?= rtrim(CB_SITE_URL, '/') ?>/chat-widget.js" id="lvp-chatbot"&gt;&lt;/script&gt;</textarea>
                    <button class="btn btn-primary btn-sm" style="position:absolute;bottom:10px;right:10px;" onclick="copyEmbedCode()"><i class="fa-regular fa-copy"></i> Copy Code</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
function copyEmbedCode() {
    const code = document.getElementById('embedCodeArea').value;
    navigator.clipboard.writeText(code).then(() => {
        cbToast('Embed code copied to clipboard!', 'success');
    });
}
</script>
