<?php
require_once __DIR__ . '/config.php';

// Log the logout before destroying session
ActivityLogger::log('logout', 'Auth', 'Admin logged out');

clear_admin_session();
header("Location: login.php");
exit;

