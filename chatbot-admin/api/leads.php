<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

header('Content-Type: application/json; charset=utf-8');

// ─── GET: Live Search ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    handleGetSearch();
    // handleGetSearch() always exits internally
}

// ─── POST: Mutating Actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = (string)($input['action']      ?? '');
$csrf   = (string)($input['csrf_token']  ?? '');

if (!cbVerifyCsrf($csrf)) {
    jsonError('Invalid CSRF token', 403);
}

$id = (int)($input['id'] ?? 0);

// Actions that do NOT need a valid lead ID up-front
$noIdActions = ['add_lead', 'delete_extra', 'delete_product', 'delete_lead'];

if (!in_array($action, $noIdActions, true) && $id <= 0) {
    jsonError('Invalid lead ID');
}

// ─── Dispatch table ───────────────────────────────────────────────────────────
// Each handler is a closure that calls jsonOk() / jsonError() and exits.
$dispatch = [
    'add_lead'       => fn() => actionAddLead($input),
    'delete_extra'   => fn() => actionDeleteExtra($input),
    'delete_product' => fn() => actionDeleteProduct($input),
    'delete_lead'    => fn() => actionDeleteLead($input),
    'close'          => fn() => actionClose($id, $input),
    'reopen'         => fn() => actionReopen($id),
    'star'           => fn() => actionStar($id, $input),
    'stage'          => fn() => actionStage($id, $input),
    'edit_lead'      => fn() => actionEditLead($id, $input),
    'add_extra'      => fn() => actionAddExtra($id, $input),
    'add_product'    => fn() => actionAddProduct($id, $input),
    'send_reply'     => fn() => actionSendReply($id, $input),
];

if (!array_key_exists($action, $dispatch)) {
    jsonError('Unknown action');
}

try {
    ($dispatch[$action])();
} catch (Throwable $e) {
    error_log("Leads API [{$action}]: " . $e->getMessage());
    jsonError('Server error: ' . $e->getMessage());
}

// ══════════════════════════════════════════════════════════════════════════════
// OUTPUT HELPERS
// ══════════════════════════════════════════════════════════════════════════════

function jsonOk(array $extra = []): never
{
    echo json_encode(['success' => true] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonError(string $message, int $httpCode = 200): never
{
    if ($httpCode !== 200) {
        http_response_code($httpCode);
    }
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

// ══════════════════════════════════════════════════════════════════════════════
// GET HANDLER — Live Search
// ══════════════════════════════════════════════════════════════════════════════

function handleGetSearch(): never
{
    global $cbPdo;

    $action = trim((string)($_GET['action'] ?? ''));
    if ($action !== 'search') {
        jsonError('Unknown GET action');
    }

    $q         = trim((string)($_GET['q']      ?? ''));
    $statusFlt = trim((string)($_GET['status'] ?? 'open')); // open | closed | all
    $limit     = max(1, min(200, (int)($_GET['limit'] ?? 100)));

    $where  = [];
    $params = [];

    // ── Status filter ──────────────────────────────────────────────────────
    if ($statusFlt === 'open') {
        $where[] = "status != 'closed'";
    } elseif ($statusFlt === 'closed') {
        $where[] = "status = 'closed'";
    }
    // 'all' → no status clause

    // ── Full-text search ───────────────────────────────────────────────────
    if ($q !== '') {
        $like    = '%' . $q . '%';
        $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ? OR interest LIKE ? OR address LIKE ? OR path_taken LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    try {
        // ── Data rows ──────────────────────────────────────────────────────
        $stmt = $cbPdo->prepare(
            "SELECT id, name, email, phone, interest, path_taken, CONCAT_WS(', ', street, eircode) as address,
                    status, stage, is_read, is_starred, created_at, updated_at
             FROM   chatbot_leads {$whereSql}
             ORDER  BY created_at DESC
             LIMIT  {$limit}"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // ── Total count — same params re-bound via prepared statement ──────
        // FIX: was using query() which skips param binding → SQL injection risk
        $countStmt = $cbPdo->prepare("SELECT COUNT(*) FROM chatbot_leads {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        echo json_encode([
            'success' => true,
            'rows'    => $rows,
            'total'   => $total,
            'q'       => $q,
        ], JSON_UNESCAPED_UNICODE);
        exit;

    } catch (Throwable $e) {
        jsonError($e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════════════════
// ACTION HANDLERS — one function per action, typed params, no side effects
// ══════════════════════════════════════════════════════════════════════════════

function actionAddLead(array $input): never
{
    global $cbPdo;

    $firstName = trim((string)($input['first_name'] ?? ''));
    $lastName  = trim((string)($input['last_name'] ?? ''));
    $name      = trim($firstName . ' ' . $lastName);
    $email     = trim((string)($input['email'] ?? ''));
    $phone     = trim((string)($input['phone'] ?? ''));
    
    // Fallback if name is empty but they provided an email
    if ($name === '' && $email !== '') {
        $name = explode('@', $email)[0];
    } elseif ($name === '' && $phone !== '') {
        $name = 'New Contact';
    }

    if ($name === '' && $email === '' && $phone === '') {
        jsonError('Please provide at least a name, email, or phone number');
    }

    $interest = trim((string)($input['interest'] ?? ''));
    $stage    = trim((string)($input['stage'] ?? 'New Enquiries'));
    $assigned = (int)($input['assigned'] ?? 0);
    $date     = trim((string)($input['date'] ?? ''));
    $notes    = trim((string)($input['notes'] ?? ''));

    if (!$date) {
        $date = date('Y-m-d');
    }
    // We append current time to the selected date to make it a valid datetime
    $createdAt = $date . ' ' . date('H:i:s');

    $stmt = $cbPdo->prepare(
        "INSERT INTO chatbot_leads (name, email, phone, interest, path_taken, status, stage, assigned_to, created_at)
         VALUES (?, ?, ?, ?, ?, 'open', ?, ?, ?)"
    );
    $assignedTo = $assigned > 0 ? $assigned : null;
    $stmt->execute([$name, $email, $phone, $interest, $interest, $stage, $assignedTo, $createdAt]);
    $newId = (int)$cbPdo->lastInsertId();

    if ($notes !== '') {
        $user = cbCurrentUser();
        $authorName = $user['name'] ?? 'Admin';
        $authorId = $user['id'] ?? 1;
        $noteStmt = $cbPdo->prepare("INSERT INTO chatbot_lead_notes (lead_id, author_id, author_name, note_text) VALUES (?, ?, ?, ?)");
        $noteStmt->execute([$newId, $authorId, $authorName, $notes]);
    }

    cbLogActivity($cbPdo, $newId, 'lead_created', 'Manually created lead from drawer');
    jsonOk(['id' => $newId]);
}

function actionDeleteExtra(array $input): never
{
    global $cbPdo;

    $leiId = (int)($input['lei_id'] ?? 0);
    if ($leiId > 0) {
        $cbPdo->prepare("DELETE FROM chatbot_lead_extra_info WHERE id = ?")
              ->execute([$leiId]);
    }
    jsonOk();
}

function actionDeleteProduct(array $input): never
{
    global $cbPdo;

    $lpId = (int)($input['lp_id'] ?? 0);
    if ($lpId > 0) {
        $cbPdo->prepare("DELETE FROM chatbot_lead_products WHERE id = ?")
              ->execute([$lpId]);
    }
    jsonOk();
}

function actionDeleteLead(array $input): never
{
    global $cbPdo;

    // FIX: was nested inside else{} block — now a clean top-level handler
    $id = (int)($input['id'] ?? 0);
    if ($id <= 0) {
        jsonError('Invalid lead ID');
    }

    $cbPdo->prepare("DELETE FROM chatbot_leads WHERE id = ?")
          ->execute([$id]);
    jsonOk();
}

function actionClose(int $id, array $input): never
{
    global $cbPdo;

    $reason = trim((string)($input['lost_reason'] ?? ''));

    $cbPdo->prepare(
        "UPDATE chatbot_leads SET status = 'closed', stage = 'Lost', lost_reason = ?, updated_at = NOW() WHERE id = ?"
    )->execute([$reason ?: null, $id]);

    cbLogActivity($cbPdo, $id, 'status_change', 'Closed enquiry' . ($reason ? " (Reason: $reason)" : ''));
    jsonOk();
}

function actionReopen(int $id): never
{
    global $cbPdo;

    $cbPdo->prepare(
        "UPDATE chatbot_leads SET status = 'open', updated_at = NOW() WHERE id = ?"
    )->execute([$id]);

    cbLogActivity($cbPdo, $id, 'status_change', 'Reopened enquiry');
    jsonOk();
}

function actionStar(int $id, array $input): never
{
    global $cbPdo;

    $starred = !empty($input['starred']) ? 1 : 0;

    $cbPdo->prepare("UPDATE chatbot_leads SET is_starred = ? WHERE id = ?")
          ->execute([$starred, $id]);
    jsonOk();
}

function actionStage(int $id, array $input): never
{
    global $cbPdo;

    $stage = trim((string)($input['stage'] ?? ''));
    if ($stage === '') {
        jsonError('Stage is required');
    }

    $reason = trim((string)($input['lost_reason'] ?? ''));

    $cbPdo->prepare("UPDATE chatbot_leads SET stage = ?, lost_reason = ? WHERE id = ?")
          ->execute([$stage, $reason ?: null, $id]);

    cbLogActivity($cbPdo, $id, 'stage_change', "Moved to {$stage}" . ($reason ? " (Reason: $reason)" : ''));
    jsonOk();
}

function actionEditLead(int $id, array $input): never
{
    global $cbPdo;

    $name = trim((string)($input['name'] ?? ''));
    if ($name !== '') {
        $cbPdo->prepare(
            "UPDATE chatbot_leads SET name = ?, updated_at = NOW() WHERE id = ?"
        )->execute([$name, $id]);

        cbLogActivity($cbPdo, $id, 'lead_update', "Updated name to: {$name}");
    }
    jsonOk();
}

function actionAddExtra(int $id, array $input): never
{
    global $cbPdo;

    $fieldId = (int)($input['field_id'] ?? 0);
    $val     = trim((string)($input['value'] ?? ''));

    if ($fieldId > 0 && $val !== '') {
        $cbPdo->prepare(
            "INSERT INTO chatbot_lead_extra_info (lead_id, field_id, field_value) VALUES (?, ?, ?)"
        )->execute([$id, $fieldId, $val]);

        cbLogActivity($cbPdo, $id, 'extra_info_added', 'Added extra info');
    }
    jsonOk();
}

function actionAddProduct(int $id, array $input): never
{
    global $cbPdo;

    $prodId = (int)($input['product_id'] ?? 0);
    $qty    = max(1, (int)($input['quantity'] ?? 1));

    if ($prodId > 0) {
        $cbPdo->prepare(
            "INSERT INTO chatbot_lead_products (lead_id, product_id, quantity) VALUES (?, ?, ?)"
        )->execute([$id, $prodId, $qty]);

        cbLogActivity($cbPdo, $id, 'product_added', "Attached product ID {$prodId}");
    }
    jsonOk();
}

function actionSendReply(int $id, array $input): never
{
    global $cbPdo;

    $msg = trim((string)($input['message'] ?? ''));
    if ($msg !== '') {
        cbLogActivity($cbPdo, $id, 'email_sent', 'Sent reply: ' . substr($msg, 0, 50) . '…');
        // TODO: Real SMTP via Microsoft Graph (CLIENT_ID / TENANT_ID defined in config)
    }
    jsonOk();
}
