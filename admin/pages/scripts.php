<?php
require_once __DIR__ . '/../includes/global-script-manager.php';
require_once __DIR__ . '/../includes/global-script-generator.php';

ensureGlobalScriptsTable($pdo);
if (!file_exists(getGlobalScriptsGeneratedFilePath())) {
    regenerateGlobalScriptsGeneratedFile($pdo);
}

$flashMessage = '';
$flashClass = 'text-success';

function redirectScriptsPage(string $status): void
{
    $url = 'index.php?page=scripts&ok=' . rawurlencode($status);
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }

    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<script>window.location.href="' . $safeUrl . '";</script>';
    exit;
}

function formatPathLabel(string $path): string
{
    if ($path === '/') {
        return 'Home';
    }
    if ($path === '/blog') {
        return 'Blog Listing';
    }
    if ($path === '/blog/*') {
        return 'All Blog Posts (Current + Future)';
    }

    $trimmed = trim($path, '/');
    if ($trimmed === '') {
        return 'Home';
    }

    return ucwords(str_replace(['-', '_', '/'], [' ', ' ', ' / '], $trimmed));
}

function getSitePageOptions(): array
{
    $options = [
        '/' => 'Home',
        '/blog' => 'Blog Listing',
    ];

    $rootDir = dirname(__DIR__, 2);
    $htmlFiles = glob($rootDir . '/*.html') ?: [];

    foreach ($htmlFiles as $filePath) {
        $slug = pathinfo($filePath, PATHINFO_FILENAME);
        if ($slug === '' || $slug === 'gallery_content') {
            continue;
        }
        $path = '/' . strtolower($slug);
        $options[$path] = formatPathLabel($path);
    }

    ksort($options);

    $result = [];
    foreach ($options as $value => $label) {
        $result[] = ['value' => $value, 'label' => $label];
    }

    return $result;
}

function getBlogPageOptions(PDO $pdo): array
{
    $result = [
        ['value' => '/blog/*', 'label' => formatPathLabel('/blog/*')],
    ];

    try {
        $stmt = $pdo->query("SELECT slug, title FROM blog_posts WHERE status = 'Published' AND slug IS NOT NULL AND slug != '' ORDER BY created_at DESC, id DESC");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        foreach ($rows as $row) {
            $slug = trim((string)($row['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }

            $path = '/' . ltrim($slug, '/');
            $title = trim((string)($row['title'] ?? ''));
            $label = $title !== '' ? $title : formatPathLabel($path);
            $result[] = ['value' => $path, 'label' => $label];
        }
    } catch (Throwable $e) {
        // Keep UI available even if blog query fails.
    }

    return $result;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token_from_post();

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_script') {
            $scriptName = trim((string)($_POST['script_name'] ?? ''));
            $scriptType = trim((string)($_POST['script_type'] ?? 'custom'));
            $position = trim((string)($_POST['position'] ?? 'footer')) === 'header' ? 'header' : 'footer';
            $pageScope = trim((string)($_POST['page_scope'] ?? 'all')) === 'specific' ? 'specific' : 'all';
            $targetPaths = trim((string)($_POST['target_paths'] ?? ''));
            $scriptCode = trim((string)($_POST['script_code'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $sortOrder = 0;

            if ($scriptName === '') {
                $scriptName = 'Untitled Script';
            }

            $allowedTypes = ['analytics', 'meta-pixel', 'custom', 'chat-widget', 'other'];
            if (!in_array($scriptType, $allowedTypes, true)) {
                $scriptType = 'custom';
            }

            if ($scriptCode === '') {
                throw new RuntimeException('Script code is required.');
            }

            if ($pageScope === 'specific') {
                $normalizedTargets = parseScriptTargetPatterns($targetPaths);
                if (empty($normalizedTargets)) {
                    throw new RuntimeException('At least one target path is required for specific pages.');
                }
                $targetPaths = implode(PHP_EOL, $normalizedTargets);
            } else {
                $targetPaths = null;
            }

            $stmt = $pdo->prepare("INSERT INTO global_scripts (
                script_name, script_type, position, page_scope, target_paths, script_code, is_active, sort_order, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $scriptName,
                $scriptType,
                $position,
                $pageScope,
                $targetPaths,
                $scriptCode,
                $isActive,
                $sortOrder,
                $_SESSION['admin_id'] ?? null
            ]);

            if (!regenerateGlobalScriptsGeneratedFile($pdo)) {
                throw new RuntimeException('Script saved but generated file update failed.');
            }
            redirectScriptsPage('added');
        }

        if ($action === 'toggle_script') {
            $id = (int)($_POST['id'] ?? 0);
            $nextStatus = ((int)($_POST['next_status'] ?? 0)) === 1 ? 1 : 0;
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE global_scripts SET is_active = ? WHERE id = ?");
                $stmt->execute([$nextStatus, $id]);
                if (!regenerateGlobalScriptsGeneratedFile($pdo)) {
                    throw new RuntimeException('Status updated but generated file update failed.');
                }
            }
            redirectScriptsPage('updated');
        }

        if ($action === 'delete_script') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare("DELETE FROM global_scripts WHERE id = ?");
                $stmt->execute([$id]);
                if (!regenerateGlobalScriptsGeneratedFile($pdo)) {
                    throw new RuntimeException('Script deleted but generated file update failed.');
                }
            }
            redirectScriptsPage('deleted');
        }
    } catch (Throwable $e) {
        $flashMessage = $e->getMessage();
        $flashClass = 'text-danger';
    }
}

$ok = $_GET['ok'] ?? '';
if ($flashMessage === '') {
    if ($ok === 'added') {
        $flashMessage = 'Script added successfully.';
    } elseif ($ok === 'updated') {
        $flashMessage = 'Script status updated successfully.';
    } elseif ($ok === 'deleted') {
        $flashMessage = 'Script deleted successfully.';
    }
}

$scripts = getAllGlobalScripts($pdo);
$sitePageOptions = getSitePageOptions();
$blogPageOptions = getBlogPageOptions($pdo);
?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Global Script Manager</h3>
        <p class="card-subtitle">Add one script here and control where it runs (all pages or specific pages).</p>
    </div>
    <div class="card-body" style="padding: 2rem;">
        <?php if ($flashMessage !== ''): ?>
            <div class="<?= htmlspecialchars($flashClass) ?>" style="margin-bottom: 16px; font-weight: 500;">
                <?= htmlspecialchars($flashMessage) ?>
            </div>
        <?php endif; ?>

        <form method="POST" style="background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 28px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_script">

            <h4 style="margin-bottom: 14px;">Add New Script</h4>
            <div style="background:#eef2ff; border:1px solid #c7d2fe; border-radius:8px; padding:10px 12px; margin-bottom:14px; color:#3730a3;">
                Quick use: choose <strong>Type</strong> -> choose <strong>All Pages</strong> or <strong>Specific Pages</strong> -> paste script -> Save.
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Script Name</label>
                    <input type="text" class="form-control" id="script_name" name="script_name" placeholder="Google Tag Manager" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Type</label>
                    <select class="form-control" id="script_type" name="script_type">
                        <option value="analytics">Analytics</option>
                        <option value="meta-pixel">Meta Pixel</option>
                        <option value="chat-widget">Chat Widget</option>
                        <option value="custom" selected>Custom</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Position</label>
                    <select class="form-control" id="position" name="position">
                        <option value="header">Header</option>
                        <option value="footer" selected>Footer</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Scope</label>
                    <select class="form-control" id="page_scope" name="page_scope">
                        <option value="all" selected>All Pages</option>
                        <option value="specific">Specific Pages</option>
                    </select>
                </div>
                <div class="col-12" id="target_paths_wrap">
                    <label class="form-label">Target Paths (one per line, only for specific scope)</label>
                    <div class="row g-2" style="margin-bottom:8px;">
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:0.85rem;">Website Pages</label>
                            <input type="text" class="form-control form-control-sm" id="site_target_search" placeholder="Search website pages..." style="margin-bottom:6px;">
                            <select class="form-control" id="site_target_select" size="7" multiple>
                                <?php foreach ($sitePageOptions as $option): ?>
                                    <option value="<?= htmlspecialchars($option['value']) ?>"><?= htmlspecialchars($option['label']) ?> (<?= htmlspecialchars($option['value']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:0.85rem;">Blog Pages</label>
                            <input type="text" class="form-control form-control-sm" id="blog_target_search" placeholder="Search blog pages..." style="margin-bottom:6px;">
                            <select class="form-control" id="blog_target_select" size="7" multiple>
                                <?php foreach ($blogPageOptions as $option): ?>
                                    <option value="<?= htmlspecialchars($option['value']) ?>"><?= htmlspecialchars($option['label']) ?> (<?= htmlspecialchars($option['value']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="add_selected_targets">Add Selected</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="remove_selected_targets">Remove Selected</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="clear_all_targets">Clear All</button>
                    </div>
                    <div id="selected_targets_chips" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:8px;"></div>
                    <textarea class="form-control" id="target_paths" name="target_paths" rows="3" placeholder="/contact&#10;/blog&#10;/blog/*"></textarea>
                    <small style="color:#64748b;">Tip: select from boxes above. New published blogs will auto appear in Blog Pages list on refresh.</small>
                </div>
                <div class="col-12">
                    <label class="form-label">Script Code</label>
                    <textarea class="form-control" id="script_code" name="script_code" rows="7" placeholder="<script>/* your script */</script>" required></textarea>
                </div>
                <div class="col-12 d-flex align-items-center justify-content-between">
                    <label style="display:flex; align-items:center; gap:8px; margin:0;">
                        <input type="checkbox" id="is_active" name="is_active" checked>
                        Active
                    </label>
                    <button type="submit" class="btn-primary">Save Script</button>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table modern-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Position</th>
                        <th>Scope</th>
                        <th>Targets</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($scripts) === 0): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No scripts added yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($scripts as $script): ?>
                            <tr>
                                <td style="font-weight: 600;"><?= htmlspecialchars($script['script_name'] ?: 'Untitled Script') ?></td>
                                <td><?= htmlspecialchars($script['script_type']) ?></td>
                                <td><?= htmlspecialchars(strtoupper((string)$script['position'])) ?></td>
                                <td><?= htmlspecialchars($script['page_scope'] === 'specific' ? 'Specific' : 'All Pages') ?></td>
                                <td style="max-width:220px; white-space: pre-wrap; word-break: break-word;"><?= htmlspecialchars((string)($script['target_paths'] ?: '-')) ?></td>
                                <td>
                                    <?php if ((int)$script['is_active'] === 1): ?>
                                        <span class="badge badge-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Disabled</span>
                                    <?php endif; ?>
                                </td>
                                <td style="white-space: nowrap; display:flex; gap:8px;">
                                    <button type="button" class="btn btn-sm btn-outline-secondary view-code-btn" data-script-id="<?= (int)$script['id'] ?>">
                                        View Code
                                    </button>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_script">
                                        <input type="hidden" name="id" value="<?= (int)$script['id'] ?>">
                                        <input type="hidden" name="next_status" value="<?= (int)$script['is_active'] === 1 ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            <?= (int)$script['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this script?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_script">
                                        <input type="hidden" name="id" value="<?= (int)$script['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                            <tr id="script-code-row-<?= (int)$script['id'] ?>" style="display:none; background:#f8fafc;">
                                <td colspan="7" style="padding:14px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                        <strong>Script Code (<?= htmlspecialchars($script['script_name'] ?: 'Untitled Script') ?>)</strong>
                                        <button type="button" class="btn btn-sm btn-outline-primary copy-code-btn" data-script-id="<?= (int)$script['id'] ?>">
                                            Copy Code
                                        </button>
                                    </div>
                                    <textarea
                                        id="script-code-<?= (int)$script['id'] ?>"
                                        class="form-control"
                                        rows="8"
                                        readonly
                                        style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; white-space: pre; overflow:auto;"><?= htmlspecialchars((string)($script['script_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const scopeEl = document.getElementById('page_scope');
    const targetWrapEl = document.getElementById('target_paths_wrap');
    const targetPathsEl = document.getElementById('target_paths');
    const typeEl = document.getElementById('script_type');
    const positionEl = document.getElementById('position');
    const scriptNameEl = document.getElementById('script_name');
    const siteSelectEl = document.getElementById('site_target_select');
    const blogSelectEl = document.getElementById('blog_target_select');
    const siteSearchEl = document.getElementById('site_target_search');
    const blogSearchEl = document.getElementById('blog_target_search');
    const addSelectedBtn = document.getElementById('add_selected_targets');
    const removeSelectedBtn = document.getElementById('remove_selected_targets');
    const clearAllBtn = document.getElementById('clear_all_targets');
    const chipsWrapEl = document.getElementById('selected_targets_chips');
    const viewCodeButtons = document.querySelectorAll('.view-code-btn');
    const copyCodeButtons = document.querySelectorAll('.copy-code-btn');

    const getSelectedValues = (selectEl) => {
        if (!selectEl) {
            return [];
        }
        return Array.from(selectEl.options)
            .filter((opt) => opt.selected)
            .map((opt) => opt.value);
    };

    const enableClickToggleMultiSelect = (selectEl) => {
        if (!selectEl) {
            return;
        }

        // UX improvement: allow multi select with normal click (no Ctrl/Cmd needed).
        selectEl.addEventListener('mousedown', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLOptionElement)) {
                return;
            }

            event.preventDefault();
            target.selected = !target.selected;
            selectEl.focus();
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
        });
    };

    const filterSelectOptions = (selectEl, query) => {
        if (!selectEl) {
            return;
        }
        const normalizedQuery = (query || '').trim().toLowerCase();
        Array.from(selectEl.options).forEach((opt) => {
            const haystack = `${opt.textContent || ''} ${opt.value || ''}`.toLowerCase();
            opt.hidden = normalizedQuery !== '' && !haystack.includes(normalizedQuery);
        });
    };

    const parsePathList = () => {
        return targetPathsEl.value
            .split(/\r?\n/)
            .map((line) => line.trim())
            .filter((line) => line !== '');
    };

    const setPathList = (paths) => {
        const uniqueValues = [];
        paths.forEach((value) => {
            if (value && !uniqueValues.includes(value)) {
                uniqueValues.push(value);
            }
        });
        targetPathsEl.value = uniqueValues.join('\n');
        applySelectionsFromTextarea();
        renderSelectedChips();
    };

    const addPaths = (paths) => {
        const existing = parsePathList();
        setPathList([...existing, ...paths]);
    };

    const removePaths = (pathsToRemove) => {
        const removeSet = new Set(pathsToRemove);
        const next = parsePathList().filter((path) => !removeSet.has(path));
        setPathList(next);
    };

    const syncTextareaFromSelects = () => {
        if (!siteSelectEl || !blogSelectEl) {
            return;
        }

        const selectedValues = [...getSelectedValues(siteSelectEl), ...getSelectedValues(blogSelectEl)];
        const uniqueValues = [];
        selectedValues.forEach((value) => {
            if (!uniqueValues.includes(value)) {
                uniqueValues.push(value);
            }
        });
        setPathList(uniqueValues);
    };

    const applySelectionsFromTextarea = () => {
        const selectedSet = new Set(
            parsePathList()
        );

        [siteSelectEl, blogSelectEl].forEach((selectEl) => {
            if (!selectEl) {
                return;
            }
            Array.from(selectEl.options).forEach((opt) => {
                opt.selected = selectedSet.has(opt.value);
            });
        });
    };

    const getOptionLabel = (value) => {
        const option = (siteSelectEl && Array.from(siteSelectEl.options).find((opt) => opt.value === value))
            || (blogSelectEl && Array.from(blogSelectEl.options).find((opt) => opt.value === value));
        if (option) {
            return option.textContent || value;
        }
        return value;
    };

    const renderSelectedChips = () => {
        if (!chipsWrapEl) {
            return;
        }

        const paths = parsePathList();
        if (paths.length === 0) {
            chipsWrapEl.innerHTML = '<span style="color:#64748b; font-size:0.85rem;">No specific page selected yet.</span>';
            return;
        }

        chipsWrapEl.innerHTML = paths.map((path) => {
            const label = getOptionLabel(path).replace(/"/g, '&quot;');
            const value = path.replace(/"/g, '&quot;');
            return `<span style="display:inline-flex; align-items:center; gap:8px; background:#e2e8f0; color:#0f172a; border-radius:999px; padding:5px 10px; font-size:0.82rem;">
                <span>${label}</span>
                <button type="button" class="remove-chip-btn" data-path="${value}" style="border:none; background:transparent; color:#ef4444; font-weight:700; line-height:1; cursor:pointer;">x</button>
            </span>`;
        }).join('');
    };

    const applyScopeUi = () => {
        const isSpecific = scopeEl.value === 'specific';
        targetWrapEl.style.display = isSpecific ? 'block' : 'none';
        targetPathsEl.required = isSpecific;
    };

    const applyTypeDefaults = () => {
        if (scriptNameEl.value.trim() !== '') {
            return;
        }

        const selectedType = typeEl.value;
        if (selectedType === 'analytics') {
            scriptNameEl.value = 'Analytics Script';
            positionEl.value = 'header';
        } else if (selectedType === 'meta-pixel') {
            scriptNameEl.value = 'Meta Pixel';
            positionEl.value = 'header';
        } else if (selectedType === 'chat-widget') {
            scriptNameEl.value = 'Chat Widget';
            positionEl.value = 'footer';
        } else if (selectedType === 'custom') {
            scriptNameEl.value = 'Custom Script';
        }
    };

    if (addSelectedBtn) {
        addSelectedBtn.addEventListener('click', () => {
            addPaths([...getSelectedValues(siteSelectEl), ...getSelectedValues(blogSelectEl)]);
            scopeEl.value = 'specific';
            applyScopeUi();
        });
    }

    if (removeSelectedBtn) {
        removeSelectedBtn.addEventListener('click', () => {
            removePaths([...getSelectedValues(siteSelectEl), ...getSelectedValues(blogSelectEl)]);
        });
    }

    if (clearAllBtn) {
        clearAllBtn.addEventListener('click', () => {
            setPathList([]);
        });
    }

    if (chipsWrapEl) {
        chipsWrapEl.addEventListener('click', (e) => {
            const target = e.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }
            if (target.classList.contains('remove-chip-btn')) {
                const value = target.getAttribute('data-path');
                if (!value) {
                    return;
                }
                removePaths([value]);
            }
        });
    }

    if (siteSelectEl) {
        siteSelectEl.addEventListener('change', syncTextareaFromSelects);
    }
    if (blogSelectEl) {
        blogSelectEl.addEventListener('change', syncTextareaFromSelects);
    }
    if (siteSearchEl) {
        siteSearchEl.addEventListener('input', () => {
            filterSelectOptions(siteSelectEl, siteSearchEl.value);
        });
    }
    if (blogSearchEl) {
        blogSearchEl.addEventListener('input', () => {
            filterSelectOptions(blogSelectEl, blogSearchEl.value);
        });
    }

    targetPathsEl.addEventListener('input', () => {
        applySelectionsFromTextarea();
        renderSelectedChips();
    });
    scopeEl.addEventListener('change', applyScopeUi);
    typeEl.addEventListener('change', applyTypeDefaults);

    enableClickToggleMultiSelect(siteSelectEl);
    enableClickToggleMultiSelect(blogSelectEl);

    applySelectionsFromTextarea();
    renderSelectedChips();
    applyScopeUi();

    viewCodeButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const scriptId = button.getAttribute('data-script-id');
            if (!scriptId) {
                return;
            }

            const row = document.getElementById(`script-code-row-${scriptId}`);
            if (!row) {
                return;
            }

            const isHidden = row.style.display === 'none' || row.style.display === '';
            row.style.display = isHidden ? 'table-row' : 'none';
            button.textContent = isHidden ? 'Hide Code' : 'View Code';
        });
    });

    copyCodeButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            const scriptId = button.getAttribute('data-script-id');
            if (!scriptId) {
                return;
            }

            const textArea = document.getElementById(`script-code-${scriptId}`);
            if (!textArea) {
                return;
            }

            try {
                await navigator.clipboard.writeText(textArea.value || '');
                button.textContent = 'Copied';
                setTimeout(() => {
                    button.textContent = 'Copy Code';
                }, 1200);
            } catch (error) {
                textArea.focus();
                textArea.select();
                button.textContent = 'Select + Copy';
            }
        });
    });
});
</script>
