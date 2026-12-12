<?php
require_once __DIR__ . '/config.php';
cbCheckLogin();
if (!empty($_SESSION['cb_admin_id'])) {
    $cbPdo->prepare("UPDATE chatbot_admin_users SET remember_token = NULL WHERE id = ?")->execute([(int)$_SESSION['cb_admin_id']]);
}
cbClearSession();
header("Location: login.php?logged_out=1");
exit;
