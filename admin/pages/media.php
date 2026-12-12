<?php
require_permission('media.view');
$canDeleteMedia = has_permission('media.delete');
$canUploadMedia = $canDeleteMedia;

$uploadBaseFs = realpath(__DIR__ . '/../../uploads');
$uploadBaseUrl = '../uploads/';
$files = [];
$total_size = 0;
$image_count = 0;
$doc_count = 0;
$allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'pdf'];
$imageExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
$docExt = ['pdf'];

if (!$uploadBaseFs || !is_dir($uploadBaseFs)) {
    $uploadBaseFs = __DIR__ . '/../../uploads';
    if (!is_dir($uploadBaseFs)) {
        @mkdir($uploadBaseFs, 0775, true);
    }
    $uploadBaseFs = realpath($uploadBaseFs) ?: $uploadBaseFs;
}

function mediaRelativePath(string $basePath, string $absolutePath): string {
    $base = rtrim(str_replace('\\', '/', $basePath), '/');
    $abs = str_replace('\\', '/', $absolutePath);
    if (strpos($abs, $base . '/') === 0) {
        return ltrim(substr($abs, strlen($base)), '/');
    }
    return basename($absolutePath);
}

function mediaUrlFromRelative(string $baseUrl, string $relativePath): string {
    $parts = array_map('rawurlencode', explode('/', str_replace('\\', '/', $relativePath)));
    return rtrim($baseUrl, '/') . '/' . implode('/', $parts);
}

function mediaFormatBytes($size, $precision = 2): string {
    if ($size <= 0) {
        return '0 B';
    }
    $base = log($size, 1024);
    $suffixes = ['B', 'KB', 'MB', 'GB', 'TB'];
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[(int)floor($base)];
}

// Handle uploads (direct upload from media page)
if (
    $canUploadMedia &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['upload_media_submit'])
) {
    require_csrf_token_from_post();

    if (!isset($_FILES['media_files']) || !is_array($_FILES['media_files']['name'])) {
        $_SESSION['error_msg'] = 'Please select at least one file.';
        header('Location: index.php?page=media');
        exit;
    }

    $uploadedCount = 0;
    $skipped = 0;
    $names = $_FILES['media_files']['name'];
    $tmpNames = $_FILES['media_files']['tmp_name'];
    $errors = $_FILES['media_files']['error'];

    for ($i = 0; $i < count($names); $i++) {
        if (($errors[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $skipped++;
            continue;
        }

        $originalName = (string)$names[$i];
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($originalName));
        $safeName = ltrim((string)$safeName, '.');
        if ($safeName === '') {
            $skipped++;
            continue;
        }

        $ext = strtolower((string)pathinfo($safeName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $skipped++;
            continue;
        }

        $targetPath = rtrim((string)$uploadBaseFs, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeName;
        if (file_exists($targetPath)) {
            $nameOnly = (string)pathinfo($safeName, PATHINFO_FILENAME);
            $targetPath = rtrim((string)$uploadBaseFs, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . $nameOnly . '-' . time() . '-' . random_int(100, 999) . '.' . $ext;
        }

        if (move_uploaded_file($tmpNames[$i], $targetPath)) {
            $uploadedCount++;
        } else {
            $skipped++;
        }
    }

    if ($uploadedCount > 0) {
        $_SESSION['success_msg'] = "Uploaded {$uploadedCount} file(s) successfully." . ($skipped > 0 ? " Skipped {$skipped} invalid/failed file(s)." : '');
    } else {
        $_SESSION['error_msg'] = "No file uploaded. {$skipped} file(s) skipped.";
    }

    header('Location: index.php?page=media');
    exit;
}

if (is_dir($uploadBaseFs)) {
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator((string)$uploadBaseFs, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }

            $absolutePath = $item->getPathname();
            $ext = strtolower((string)pathinfo($absolutePath, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                continue;
            }

            $size = (int)$item->getSize();
            $total_size += $size;
            $isImg = in_array($ext, $imageExt, true);
            if ($isImg) {
                $image_count++;
            } elseif (in_array($ext, $docExt, true)) {
                $doc_count++;
            }

            $relativePath = mediaRelativePath((string)$uploadBaseFs, $absolutePath);
            $files[] = [
                'name' => basename($absolutePath),
                'relative_path' => $relativePath,
                'size' => $size,
                'time' => (int)$item->getMTime(),
                'ext' => $ext,
                'path' => mediaUrlFromRelative($uploadBaseUrl, $relativePath),
                'is_img' => $isImg
            ];
        }
    } catch (Throwable $e) {
        $_SESSION['error_msg'] = 'Unable to scan media directory.';
    }
}

// Filters + sorting + pagination
$search = trim((string)($_GET['q'] ?? ''));
$typeFilter = (string)($_GET['type'] ?? 'all'); // all|images|documents
if (!in_array($typeFilter, ['all', 'images', 'documents'], true)) {
    $typeFilter = 'all';
}
$sort = (string)($_GET['sort'] ?? 'date_desc'); // date_desc|date_asc|size_desc|size_asc|name_asc
if (!in_array($sort, ['date_desc', 'date_asc', 'size_desc', 'size_asc', 'name_asc'], true)) {
    $sort = 'date_desc';
}
$perPageAllowed = [12, 24, 48];
$perPage = (int)($_GET['per_page'] ?? 24);
if (!in_array($perPage, $perPageAllowed, true)) {
    $perPage = 24;
}
$page = max(1, (int)($_GET['p'] ?? 1));

$filteredFiles = array_values(array_filter($files, function (array $file) use ($search, $typeFilter): bool {
    if ($typeFilter === 'images' && !$file['is_img']) {
        return false;
    }
    if ($typeFilter === 'documents' && $file['is_img']) {
        return false;
    }
    if ($search !== '') {
        $haystack = strtolower($file['name'] . ' ' . ($file['relative_path'] ?? ''));
        if (strpos($haystack, strtolower($search)) === false) {
            return false;
        }
    }
    return true;
}));

usort($filteredFiles, function (array $a, array $b) use ($sort): int {
    if ($sort === 'date_asc') {
        return $a['time'] <=> $b['time'];
    }
    if ($sort === 'size_desc') {
        return $b['size'] <=> $a['size'];
    }
    if ($sort === 'size_asc') {
        return $a['size'] <=> $b['size'];
    }
    if ($sort === 'name_asc') {
        return strcasecmp((string)$a['name'], (string)$b['name']);
    }
    return $b['time'] <=> $a['time'];
});

$totalFiltered = count($filteredFiles);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$pagedFiles = array_slice($filteredFiles, $offset, $perPage);

$queryKeep = $_GET;
unset($queryKeep['p']);
?>

<style>
    .media-toolbar-card {
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        background: var(--bg-card);
        box-shadow: var(--shadow-soft);
    }
    .media-toolbar-title {
        font-weight: 700;
        color: var(--text-primary);
        margin: 0;
    }
    .media-stats-grid .media-stat-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        padding: 1rem 1.1rem;
        display: flex;
        align-items: center;
        gap: 0.85rem;
        min-height: 92px;
        box-shadow: var(--shadow-soft);
    }
    .media-stats-grid .media-stat-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
    }
    .media-stats-grid .media-stat-value {
        font-size: 1.15rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1.2;
    }
    .media-stats-grid .media-stat-label {
        margin-top: 2px;
        color: var(--text-secondary);
        font-size: 0.84rem;
        line-height: 1.1;
    }
    .media-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .media-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-soft);
    }
    .media-preview {
        height: 180px;
        background: #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        position: relative;
    }
    .media-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .media-icon {
        font-size: 3rem;
        color: #94a3b8;
    }
    .media-info {
        padding: 1rem;
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .media-name {
        font-weight: 600;
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        color: var(--text-primary);
    }
    .media-meta {
        font-size: 0.75rem;
        color: var(--text-secondary);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .media-actions {
        display: flex;
        gap: 0.5rem;
    }
    .media-filter-card {
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        background: var(--bg-card);
        box-shadow: var(--shadow-soft);
    }
    .media-filter-hint {
        font-size: 0.82rem;
        color: var(--text-secondary);
    }
    .upload-input {
        max-width: 280px;
    }
    @media (max-width: 768px) {
        .upload-input {
            max-width: 100%;
        }
    }
    body.dark-mode .media-preview {
        background: #0f172a;
    }
</style>

<div class="row g-3 mb-4 media-stats-grid">
    <!-- Storage Used -->
    <div class="col-md-4">
        <div class="media-stat-card">
            <div class="media-stat-icon" style="background-color: #eff6ff; color: #3b82f6;"><i class="fa-solid fa-hard-drive"></i></div>
            <div><div class="media-stat-value"><?= mediaFormatBytes($total_size) ?></div><div class="media-stat-label">Total Storage Used</div></div>
        </div>
    </div>
    <!-- Image Count -->
    <div class="col-md-4">
        <div class="media-stat-card">
            <div class="media-stat-icon" style="background-color: #f0fdf4; color: #16a34a;"><i class="fa-regular fa-image"></i></div>
            <div><div class="media-stat-value"><?= $image_count ?></div><div class="media-stat-label">Images</div></div>
        </div>
    </div>
    <!-- Files Count -->
    <div class="col-md-4">
        <div class="media-stat-card">
            <div class="media-stat-icon" style="background-color: #fff7ed; color: #ea580c;"><i class="fa-regular fa-file-pdf"></i></div>
            <div><div class="media-stat-value"><?= $doc_count ?></div><div class="media-stat-label">Documents</div></div>
        </div>
    </div>
</div>

<div class="media-toolbar-card p-3 p-md-4 mb-4">
<div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
    <h4 class="media-toolbar-title">Media Library</h4>
    <?php if ($canUploadMedia): ?>
        <form method="POST" enctype="multipart/form-data" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="file" name="media_files[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.svg,.pdf" class="form-control form-control-sm upload-input">
            <button type="submit" name="upload_media_submit" value="1" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-upload me-1"></i> Upload
            </button>
        </form>
    <?php endif; ?>
</div>
</div>

<div class="card mb-4 media-filter-card">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-center">
            <input type="hidden" name="page" value="media">
            <div class="col-md-4">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control" placeholder="Search file or folder...">
            </div>
            <div class="col-md-2">
                <select name="type" class="form-select">
                    <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
                    <option value="images" <?= $typeFilter === 'images' ? 'selected' : '' ?>>Images</option>
                    <option value="documents" <?= $typeFilter === 'documents' ? 'selected' : '' ?>>Documents</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="sort" class="form-select">
                    <option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>>Newest</option>
                    <option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>Oldest</option>
                    <option value="size_desc" <?= $sort === 'size_desc' ? 'selected' : '' ?>>Size: High to Low</option>
                    <option value="size_asc" <?= $sort === 'size_asc' ? 'selected' : '' ?>>Size: Low to High</option>
                    <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name A-Z</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="per_page" class="form-select">
                    <?php foreach ($perPageAllowed as $pp): ?>
                        <option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?> / page</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Apply</button>
                <a href="index.php?page=media" class="btn btn-light border w-100">Reset</a>
            </div>
        </form>
        <div class="media-filter-hint mt-2">Showing <?= count($pagedFiles) ?> of <?= $totalFiltered ?> files</div>
    </div>
</div>

<?php if (isset($_SESSION['success_msg'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($_SESSION['success_msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php unset($_SESSION['success_msg']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error_msg'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($_SESSION['error_msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php unset($_SESSION['error_msg']); ?>
<?php endif; ?>

<div class="row g-4">
    <?php if (count($pagedFiles) > 0): ?>
        <?php foreach ($pagedFiles as $file): ?>
            <div class="col-sm-6 col-md-4 col-lg-3 col-xl-2">
                <div class="media-card h-100">
                    <div class="media-preview">
                        <?php if ($file['is_img']): ?>
                            <img src="<?= htmlspecialchars($file['path']) ?>" alt="<?= htmlspecialchars($file['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <i class="fa-regular fa-file-pdf media-icon text-danger"></i>
                        <?php endif; ?>
                    </div>
                    <div class="media-info">
                        <div>
                            <div class="media-name" title="<?= htmlspecialchars($file['name']) ?>"><?= htmlspecialchars($file['name']) ?></div>
                            <?php if (!empty($file['relative_path']) && strpos($file['relative_path'], '/') !== false): ?>
                                <div class="small text-muted" style="word-break: break-all;"><?= htmlspecialchars(dirname($file['relative_path'])) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="media-meta mt-2">
                            <span><?= mediaFormatBytes($file['size']) ?></span>
                            <div class="media-actions">
                                <a href="<?= htmlspecialchars($file['path']) ?>" target="_blank" class="btn btn-sm btn-light border text-primary px-2 py-1"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                <?php if ($canDeleteMedia): ?>
                                    <form method="POST" action="api/delete-media.php" class="m-0 p-0" onsubmit="return confirm('WARNING: Are you sure you want to delete this file? Any blog posts using it will show a broken image.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="file_path" value="<?= htmlspecialchars($file['relative_path']) ?>">
                                        <button type="submit" class="btn btn-sm btn-light border text-danger px-2 py-1"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="col-12 py-5 text-center text-muted w-100">
            <i class="fa-regular fa-images fa-3x mb-3 text-secondary" style="opacity: 0.5;"></i>
            <h5>No media found</h5>
            <p>Try changing filters or upload new files.</p>
        </div>
    <?php endif; ?>
</div>

<?php if ($totalPages > 1): ?>
    <div class="d-flex justify-content-center mt-4">
        <ul class="pagination mb-0">
            <?php
            $prevPage = max(1, $page - 1);
            $nextPage = min($totalPages, $page + 1);
            ?>
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="index.php?page=media&<?= http_build_query($queryKeep + ['p' => $prevPage]) ?>">Prev</a>
            </li>
            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="index.php?page=media&<?= http_build_query($queryKeep + ['p' => $i]) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="index.php?page=media&<?= http_build_query($queryKeep + ['p' => $nextPage]) ?>">Next</a>
            </li>
        </ul>
    </div>
<?php endif; ?>
