<?php
class OTPManager {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->ensureOtpSchema();
    }

    private function ensureOtpSchema(): void {
        static $ready = false;
        if ($ready) {
            return;
        }

        try {
            $hasHash = $this->pdo->query("SHOW COLUMNS FROM otp_codes LIKE 'otp_hash'")->fetch();
            if (!$hasHash) {
                $this->pdo->exec("ALTER TABLE otp_codes ADD COLUMN otp_hash VARCHAR(255) DEFAULT NULL AFTER otp_code");
            }

            // Legacy schemas may still keep otp_code as NOT NULL.
            // Hashed OTP flow stores otp_hash and keeps otp_code as NULL.
            $otpCodeMeta = $this->pdo->query("SHOW COLUMNS FROM otp_codes LIKE 'otp_code'")->fetch();
            if ($otpCodeMeta && isset($otpCodeMeta['Null']) && strtoupper((string)$otpCodeMeta['Null']) === 'NO') {
                $this->pdo->exec("ALTER TABLE otp_codes MODIFY otp_code VARCHAR(10) NULL");
            }
        } catch (Throwable $e) {
            error_log('OTP schema update error: ' . $e->getMessage());
        }

        $ready = true;
    }

    public function generateOtp($email) {
        // 1. Generate 6-digit code
        $otp = (string)rand(100000, 999999);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
        
        // 2. Set Expiry (10 minutes)
        $expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        // 3. Invalidate previous unused OTPs for the same email.
        $this->pdo->prepare("UPDATE otp_codes SET used = 1 WHERE email = ? AND used = 0")
            ->execute([$email]);

        // 4. Insert hashed OTP into otp_codes table.
        $stmt = $this->pdo->prepare("INSERT INTO otp_codes (email, otp_code, otp_hash, expires_at) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$email, null, $otpHash, $expiry])) {
            return $otp;
        }
        return false;
    }

    public function verifyOtp($email, $otp) {
        // 1. Check for valid, unused, non-expired OTP entries.
        $currentTime = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("SELECT id, otp_code, otp_hash
            FROM otp_codes
            WHERE email = ? AND used = 0 AND expires_at > ?
            ORDER BY created_at DESC
            LIMIT 5");
        $stmt->execute([$email, $currentTime]);
        $records = $stmt->fetchAll();

        foreach ($records as $record) {
            $isMatch = false;
            if (!empty($record['otp_hash'])) {
                $isMatch = password_verify($otp, (string)$record['otp_hash']);
            } elseif (!empty($record['otp_code'])) {
                // Backward compatibility for old plaintext records.
                $isMatch = hash_equals((string)$record['otp_code'], (string)$otp);
            }

            if ($isMatch) {
                // 2. Mark OTP as used.
                $update = $this->pdo->prepare("UPDATE otp_codes SET used = 1 WHERE id = ?");
                $update->execute([(int)$record['id']]);
                return true;
            }
        }
        return false;
    }
}
?>

