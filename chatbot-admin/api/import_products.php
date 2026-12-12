<?php
require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// Basic CSRF check if passed via POST body, else via header
$csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!cbVerifyCsrf($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded or upload error.']);
    exit;
}

$file = $_FILES['csv_file']['tmp_name'];
$handle = fopen($file, 'r');
if (!$handle) {
    echo json_encode(['success' => false, 'error' => 'Could not open uploaded file.']);
    exit;
}

// Read header row
$header = fgetcsv($handle, 1000, ",");
if (!$header) {
    echo json_encode(['success' => false, 'error' => 'Empty CSV file.']);
    fclose($handle);
    exit;
}

$successCount = 0;
$errorCount = 0;

try {
    $cbPdo->beginTransaction();
    $stmt = $cbPdo->prepare("INSERT INTO chatbot_products (name, price, frequency) VALUES (?, ?, ?)");

    while (($data = fgetcsv($handle, 1000, ",")) !== false) {
        $name = trim($data[0] ?? '');
        $price = (float)trim($data[1] ?? '0');
        $freq = trim($data[2] ?? 'one-time');

        if ($name !== '') {
            $stmt->execute([$name, $price, $freq]);
            $successCount++;
        } else {
            $errorCount++;
        }
    }

    $cbPdo->commit();
    echo json_encode(['success' => true, 'imported' => $successCount, 'errors' => $errorCount]);

} catch (Throwable $e) {
    $cbPdo->rollBack();
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

fclose($handle);
