<?php
// Wrapper for EmailService to match Blueprint naming
require_once __DIR__ . '/EmailService.php';

class EmailSender extends EmailService {
    // Inherits sendOTP logic from EmailService
    // We can override if needed, but the logic is identical to what we have.
}
?>

