<?php
declare(strict_types=1);

function lvp_dashboard_traffic_shell_fragment(string $dashLayout): string
{
    $c = ($dashLayout === 'marketing') ? 'dash-hide-marketing' : '';
    ob_start();
    ?>
<div class="row g-4 mb-4 <?= htmlspecialchars($c) ?>">
    <div class="col-lg-8">
        <div class="card h-100 border-0 shadow-sm rounded-4">
            <div class="card-header bg-transparent border-0 pt-4 pb-0">
                <h4 class="fw-bold mb-0">Traffic &amp; Leads (30d + forecast)</h4>
            </div>
            <div class="card-body">
                <div class="dashboard-chart-wrap" style="position: relative; height: 320px; width: 100%;">
                    <canvas id="overviewChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100 border-0 shadow-sm rounded-4">
            <div class="card-header bg-transparent border-0 pt-4 pb-0">
                <h4 class="fw-bold mb-0">Recent activity</h4>
            </div>
            <div class="card-body" id="recent-activity-body"></div>
        </div>
    </div>
</div>
    <?php
    return (string)ob_get_clean();
}

/**
 * @param array<string,mixed> $d payload from lvp_dashboard_fetch_payload
 * @return array<string,string>
 */
function lvp_dashboard_fragments_html(array $d, string $csrf, string $dashLayout = 'sales'): array
{
    $crm = $d['crm'];
    $dashHideClass = ($dashLayout === 'marketing') ? 'dash-hide-marketing' : '';
    $fr = ['kpi1' => '', 'kpi2' => '', 'funnel_source' => '', 'sla' => '', 'stage_hygiene' => '', 'playbook' => '', 'cohort' => '', 'heatmap' => '', 'top_pages' => '', 'activity' => ''];

    if (!is_array($crm)) {
        $topPages = $d['topPages'] ?? [];
        ob_start();
        if ($topPages): ?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Top pages (30d)</h5></div>
    <div class="card-body">
        <ul class="mb-0">
            <?php foreach ($topPages as $tp): ?>
                <li class="d-flex justify-content-between"><span class="text-truncate me-2" style="max-width:70%"><?= htmlspecialchars((string)$tp['page_visited']) ?></span><strong><?= (int)$tp['c'] ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
        <?php else: ?>
<div class="card border-0 shadow-sm rounded-4 mb-4 border-dashed">
    <div class="card-body text-center text-muted small">No page visit data. <a href="index.php?page=visitor-analytics">Analytics</a></div>
</div>
        <?php endif;
        $fr['top_pages'] = (string)ob_get_clean();

        ob_start();
        $activities = $d['activities'] ?? [];
        if (empty($activities)): ?>
        <p class="text-muted text-center my-4">No recent activity.</p>
        <?php else: ?>
        <div class="timeline dash-activity-timeline" style="position: relative; padding-left: 1.5rem;">
            <div style="position: absolute; left: 0.5rem; top: 0; bottom: 0; width: 2px; background: #e2e8f0; z-index: 1;"></div>
            <?php foreach ($activities as $act): ?>
                <div class="mb-4" style="position: relative; z-index: 2;">
                    <div class="bg-white rounded-circle border border-2 <?= htmlspecialchars((string)($act['icon_color'] ?? '')) ?> d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; position: absolute; left: -1.8rem; top: 0;">
                        <i class="fa-solid <?= htmlspecialchars((string)($act['icon'] ?? '')) ?> small"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark" style="font-size: 0.95rem;"><?= htmlspecialchars((string)($act['text'] ?? '')) ?></div>
                        <div class="d-flex justify-content-between mt-1">
                            <span class="badge bg-light text-secondary border fw-normal" style="font-size: 0.70rem;"><?= htmlspecialchars((string)($act['type'] ?? '')) ?></span>
                            <span class="text-muted" style="font-size: 0.8rem;"><?= date('M d, g:i A', strtotime($act['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif;
        $fr['activity'] = (string)ob_get_clean();
        return $fr;
    }

    $funnel = $crm['funnel'];
    $funnelTotal = max(1, array_sum($funnel));
    $funnelPct = [];
    foreach (['New', 'Contacted', 'In Progress', 'Closed'] as $st) {
        $funnelPct[$st] = round(($funnel[$st] / $funnelTotal) * 100, 1);
    }
    $fr['kpi1'] = '';

    ob_start();
    ?>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-bold">New leads today</div>
                <h3 class="fw-bold mb-1"><?= (int)$crm['leadsToday'] ?></h3>
                <div class="small text-muted">quote_requests</div>
                <?php if ((int)$crm['leadsToday'] === 0): ?>
                    <a href="../contact.html" class="btn btn-sm btn-outline-primary mt-2" target="_blank" rel="noopener">Test lead form</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-bold">Needs action today</div>
                <h3 class="fw-bold mb-1"><?= (int)$crm['leadsNeedingActionToday'] ?></h3>
                <div class="small text-muted">Follow-up / callback ≤ today</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-bold">Overdue follow-ups</div>
                <h3 class="fw-bold mb-1"><?= (int)$crm['overdueFollowups'] ?></h3>
                <a href="index.php?page=leads&follow=overdue" class="btn btn-sm btn-outline-danger mt-1">Open queue</a>
            </div>
        </div>
    </div>
</div>
    <?php
    $fr['kpi2'] = (string)ob_get_clean();

    ob_start();
    ?>
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Lead funnel</h5></div>
            <div class="card-body">
                <?php if (array_sum($funnel) === 0): ?>
                    <p class="text-muted mb-2">No funnel data yet.</p>
                    <a href="index.php?page=leads" class="btn btn-sm btn-primary">Open leads</a>
                <?php else: ?>
                    <?php foreach (['New', 'Contacted', 'In Progress', 'Closed'] as $st): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small"><span><?= htmlspecialchars($st) ?></span><span><?= (int)$funnel[$st] ?> (<?= $funnelPct[$st] ?>%)</span></div>
                            <div class="progress" style="height:10px;"><div class="progress-bar" style="width:<?= $funnelPct[$st] ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0">Source performance</h5>
                <a href="index.php?page=leads" class="small">Leads →</a>
            </div>
            <div class="card-body">
                <?php if (empty($crm['sourceBreakdown'])): ?>
                    <p class="text-muted mb-0">No data.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($crm['sourceBreakdown'] as $s): ?>
                            <li class="list-group-item d-flex justify-content-between">
                                <span><?= htmlspecialchars((string)$s['src']) ?></span>
                                <span class="fw-bold"><?= (int)$s['c'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
    <?php
    $fr['funnel_source'] = (string)ob_get_clean();

    $fr['sla'] = '';

    $stageStuck = $crm['stageStuck'];
    ob_start();
    ?>
<div class="row g-4 mb-4">
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Stage aging</h5></div>
            <div class="card-body">
                <?php if (empty($crm['stageAging'])): ?>
                    <p class="text-muted">—</p>
                <?php else: foreach ($crm['stageAging'] as $sa): ?>
                    <?php
                    $stKey = (string)$sa['status'];
                    $stuckList = $stageStuck[$stKey] ?? [];
                    ?>
                    <div class="border-bottom py-2">
                        <div class="d-flex justify-content-between"><span><?= htmlspecialchars((string)$stKey) ?></span><strong><?= htmlspecialchars((string)($sa['avg_days'] ?? '')) ?>d</strong></div>
                        <?php if ($stuckList): ?>
                            <ul class="small mb-0 mt-1 ps-3">
                                <?php foreach ($stuckList as $sr): ?>
                                    <li class="text-truncate">
                                        <a href="index.php?page=leads&q=<?= urlencode((string)($sr['email'] ?? '')) ?>">#<?= (int)$sr['id'] ?> · <?= (int)$sr['stuck_days'] ?>d</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Data hygiene</h5></div>
            <div class="card-body">
                <p class="mb-1"><strong>At-risk</strong>: <?= (int)$crm['atRiskCount'] ?></p>
                <p class="mb-1"><strong>Duplicate groups</strong>: <?= (int)$crm['duplicateGroupCount'] ?></p>
                <?php if ($crm['dataQualityPct'] !== null): ?>
                    <p class="mb-1"><strong>Completeness (30d)</strong>: <?= htmlspecialchars((string)$crm['dataQualityPct']) ?>%</p>
                <?php endif; ?>
                <p class="mb-1"><strong>Disposable emails</strong>: <?= (int)$crm['disposableLeadCount'] ?></p>
                <p class="mb-1"><strong>Weak phone</strong>: <?= (int)$crm['weakPhoneCount'] ?></p>
                <a href="index.php?page=leads" class="btn btn-sm btn-outline-secondary mt-1">Leads</a>
                <a href="index.php?page=lead-duplicates" class="btn btn-sm btn-outline-primary mt-1">Merge</a>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Quick note</h5></div>
            <div class="card-body">
                <form method="post" action="index.php?page=dashboard">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="dashboard_action" value="add_lead_note">
                    <select name="quote_request_id" class="form-select form-select-sm mb-2" required>
                        <option value="">Select lead…</option>
                        <?php foreach ($crm['recentLeadsPick'] as $p): ?>
                            <option value="<?= (int)$p['id'] ?>">#<?= (int)$p['id'] ?> <?= htmlspecialchars(trim((string)$p['label'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <textarea name="lead_note" class="form-control form-control-sm mb-2" rows="2" placeholder="Internal note…" required></textarea>
                    <button type="submit" class="btn btn-primary btn-sm w-100">Save note</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Lead quick actions</h5></div>
            <div class="card-body">
                <form method="post" action="index.php?page=dashboard" class="small">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="dashboard_action" value="lead_quick_update">
                    <label class="form-label mb-0 text-muted">Lead</label>
                    <select name="quote_request_id" class="form-select form-select-sm mb-2" required>
                        <option value="">Select…</option>
                        <?php foreach ($crm['recentLeadsPick'] as $p): ?>
                            <option value="<?= (int)$p['id'] ?>">#<?= (int)$p['id'] ?> <?= htmlspecialchars(trim((string)$p['label'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="form-label mb-0 text-muted">Assign</label>
                    <select name="assigned_admin_id" class="form-select form-select-sm mb-2">
                        <option value="0">—</option>
                        <?php foreach ($crm['adminOptions'] as $ao): ?>
                            <option value="<?= (int)$ao['id'] ?>"><?= htmlspecialchars((string)($ao['name'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="form-label mb-0 text-muted">Status</label>
                    <select name="quick_status" class="form-select form-select-sm mb-2">
                        <option value="">—</option>
                        <option>New</option>
                        <option>Contacted</option>
                        <option>In Progress</option>
                        <option>Closed</option>
                    </select>
                    <label class="form-label mb-0 text-muted">Priority</label>
                    <select name="quick_priority" class="form-select form-select-sm mb-2">
                        <option value="-1" selected>— no change —</option>
                        <option value="0">Normal</option>
                        <option value="1">Low</option>
                        <option value="2">High</option>
                        <option value="3">Urgent</option>
                    </select>
                    <label class="form-label mb-0 text-muted">Callback</label>
                    <input type="datetime-local" name="callback_at" class="form-control form-control-sm mb-2">
                    <label class="form-label mb-0 text-muted">Follow-up</label>
                    <input type="datetime-local" name="follow_up_at" class="form-control form-control-sm mb-2">
                    <button type="submit" class="btn btn-success btn-sm w-100">Apply</button>
                </form>
            </div>
        </div>
    </div>
</div>
    <?php
    $fr['stage_hygiene'] = (string)ob_get_clean();

    ob_start();
    ?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Playbook (new lead)</h5></div>
    <div class="card-body">
        <ol class="small mb-3">
            <li>Call within SLA — open lead from <a href="index.php?page=leads">Leads</a>.</li>
            <li>Email intro; log in <strong>Notes</strong>.</li>
            <li>Confirm Eircode &amp; bill band.</li>
            <li>Set <strong>Follow-up</strong> / <strong>Callback</strong>.</li>
        </ol>
        <a href="index.php?page=leads" class="btn btn-sm btn-outline-primary me-1">All leads</a>
        <a href="index.php?page=lead-duplicates" class="btn btn-sm btn-outline-secondary">Duplicates</a>
    </div>
</div>
    <?php
    $fr['playbook'] = (string)ob_get_clean();

    $cohortWeeks = $crm['cohortWeeks'];
    ob_start();
    ?>
<div class="row g-4 mb-4 <?= htmlspecialchars($dashHideClass) ?>">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Weekly cohort</h5></div>
            <div class="card-body">
                <div class="dash-cohort-chart-wrap" style="position: relative; height: 260px;">
                    <canvas id="cohortChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Cohort table</h5></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Week</th><th>Quotes</th><th>Closed</th></tr></thead>
                    <tbody>
                    <?php foreach ($cohortWeeks as $cw): ?>
                        <tr>
                            <td class="small"><?= htmlspecialchars((string)($cw['label'] ?? '')) ?></td>
                            <td><?= (int)$cw['quotes'] ?></td>
                            <td><?= (int)$cw['closed'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
    <?php
    $fr['cohort'] = (string)ob_get_clean();

    $heatmap = $crm['heatmap'];
    $heatmapMax = max(1, (int)$crm['heatmapMax']);
    $dowLabels = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
    ob_start();
    ?>
<div class="card border-0 shadow-sm rounded-4 mb-4 heatmap-card <?= htmlspecialchars($dashHideClass) ?>">
    <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Lead arrivals heatmap (30d)</h5></div>
    <div class="card-body p-0">
        <div class="table-responsive dashboard-heatmap-scroll">
            <table class="table table-bordered table-sm mb-0 text-center dashboard-heatmap-table">
                <thead><tr><th></th><?php for ($h = 0; $h < 24; $h++): ?><th><?= $h ?></th><?php endfor; ?></tr></thead>
                <tbody>
                <?php foreach ($dowLabels as $dow => $lab): ?>
                    <tr><th class="text-start"><?= htmlspecialchars($lab) ?></th><?php for ($h = 0; $h < 24; $h++):
                        $c = (int)($heatmap[$dow][$h] ?? 0);
                        $intensity = $heatmapMax > 0 ? round(($c / $heatmapMax) * 100) : 0;
                        $bg = $c === 0 ? '#f8fafc' : "rgba(236, 94, 42, " . (0.15 + $intensity / 100 * 0.75) . ")";
                    ?><td style="background:<?= htmlspecialchars($bg) ?>"><?= $c > 0 ? (int)$c : '' ?></td><?php endfor; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
    <?php
    $fr['heatmap'] = (string)ob_get_clean();

    ob_start();
    $topPages = $d['topPages'] ?? [];
    if ($topPages): ?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-transparent border-0 pt-3"><h5 class="fw-bold mb-0">Top pages (30d)</h5></div>
    <div class="card-body">
        <ul class="mb-0">
            <?php foreach ($topPages as $tp): ?>
                <li class="d-flex justify-content-between"><span class="text-truncate me-2" style="max-width:70%"><?= htmlspecialchars((string)$tp['page_visited']) ?></span><strong><?= (int)$tp['c'] ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
    <?php else: ?>
<div class="card border-0 shadow-sm rounded-4 mb-4 border-dashed">
    <div class="card-body text-center text-muted small">No page visit data yet. <a href="index.php?page=visitor-analytics">Visitor analytics</a></div>
</div>
    <?php endif;
    $fr['top_pages'] = (string)ob_get_clean();

    ob_start();
    $activities = $d['activities'] ?? [];
    if (empty($activities)): ?>
        <p class="text-muted text-center my-4 dash-empty-activity">No recent activity.</p>
        <div class="text-center"><a href="index.php?page=blog" class="btn btn-sm btn-outline-primary">Create content</a></div>
    <?php else: ?>
        <div class="timeline dash-activity-timeline" style="position: relative; padding-left: 1.5rem;">
            <div style="position: absolute; left: 0.5rem; top: 0; bottom: 0; width: 2px; background: #e2e8f0; z-index: 1;"></div>
            <?php foreach ($activities as $act): ?>
                <div class="mb-4" style="position: relative; z-index: 2;">
                    <div class="bg-white rounded-circle border border-2 <?= htmlspecialchars((string)($act['icon_color'] ?? '')) ?> d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; position: absolute; left: -1.8rem; top: 0;">
                        <i class="fa-solid <?= htmlspecialchars((string)($act['icon'] ?? '')) ?> small"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark" style="font-size: 0.95rem;"><?= htmlspecialchars((string)($act['text'] ?? '')) ?></div>
                        <div class="d-flex justify-content-between mt-1">
                            <span class="badge bg-light text-secondary border fw-normal" style="font-size: 0.70rem;"><?= htmlspecialchars((string)($act['type'] ?? '')) ?></span>
                            <span class="text-muted" style="font-size: 0.8rem;"><?= date('M d, g:i A', strtotime($act['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif;
    $fr['activity'] = (string)ob_get_clean();

    return $fr;
}
