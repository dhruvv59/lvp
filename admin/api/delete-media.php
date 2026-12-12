<?php
require_once '../config.php';
checkLogin();
require_permission('media.delete', true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header("Location: ../index.php?page=media");
    exit;
}

require_csrf_token_from_post();

if (isset($_POST['file_path']) || isset($_POST['filename'])) {
    // Preferred: relative path (supports subfolders). Fallback: legacy filename.
    $relativePath = trim((string)($_POST['file_path'] ?? $_POST['filename'] ?? ''));
    $relativePath = str_replace('\\', '/', $relativePath);
    $relativePath = ltrim($relativePath, '/');

    $uploadsBase = realpath(__DIR__ . '/../../uploads');
    if ($uploadsBase === false) {
        $_SESSION['error_msg'] = "Uploads directory not found.";
        header("Location: ../index.php?page=media");
        exit;
    }

    $candidate = $uploadsBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $target = realpath($candidate);

    $baseNorm = rtrim(str_replace('\\', '/', $uploadsBase), '/');
    $targetNorm = $target ? str_replace('\\', '/', $target) : '';
    $isInsideUploads = $target && (strpos($targetNorm, $baseNorm . '/') === 0 || $targetNorm === $baseNorm);

    if ($isInsideUploads && is_file($target)) {
        unlink($target);
        $_SESSION['success_msg'] = "File deleted successfully.";
    } else {
        $_SESSION['error_msg'] = "File not found or invalid path.";
    }
}

header("Location: ../index.php?page=media");
exit;
