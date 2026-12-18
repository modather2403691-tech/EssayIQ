<?php

const ESSAYIQ_TWO_FACTOR_MAX_ATTEMPTS = 5;

function essayiq_two_factor_is_available(): bool
{
    $configuredKey = getenv('ESSAYIQ_2FA_ENCRYPTION_KEY') ?: '';
    return preg_match('/\A[a-f0-9]{64}\z/i', $configuredKey) === 1
        && function_exists('openssl_encrypt')
        && function_exists('openssl_decrypt');
}

function essayiq_two_factor_master_key(): string
{
    $configuredKey = getenv('ESSAYIQ_2FA_ENCRYPTION_KEY') ?: '';
    if (!preg_match('/\A[a-f0-9]{64}\z/i', $configuredKey)) {
        throw new RuntimeException('Configure ESSAYIQ_2FA_ENCRYPTION_KEY as a 64-character hexadecimal value before using administrator 2FA.');
    }

    $key = hex2bin($configuredKey);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('The administrator 2FA encryption key is invalid.');
    }

    return $key;
}

function essayiq_two_factor_derived_key(string $purpose): string
{
    return hash_hmac('sha256', 'EssayIQ/two-factor/' . $purpose . '/v1', essayiq_two_factor_master_key(), true);
}

function essayiq_totp_base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $encoded = '';
    $buffer = 0;
    $bits = 0;

    for ($index = 0, $length = strlen($bytes); $index < $length; $index++) {
        $buffer = ($buffer << 8) | ord($bytes[$index]);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $encoded .= $alphabet[($buffer >> $bits) & 31];
        }
        $buffer &= (1 << $bits) - 1;
    }

    if ($bits > 0) {
        $encoded .= $alphabet[($buffer << (5 - $bits)) & 31];
    }

    return $encoded;
}

function essayiq_totp_base32_decode(string $encoded): ?string
{
    $encoded = strtoupper(str_replace([' ', '=', '-'], '', $encoded));
    if ($encoded === '' || !preg_match('/\A[A-Z2-7]+\z/', $encoded)) {
        return null;
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $decoded = '';
    $buffer = 0;
    $bits = 0;

    for ($index = 0, $length = strlen($encoded); $index < $length; $index++) {
        $value = strpos($alphabet, $encoded[$index]);
        if ($value === false) {
            return null;
        }
        $buffer = ($buffer << 5) | $value;
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $decoded .= chr(($buffer >> $bits) & 255);
        }
        $buffer &= (1 << $bits) - 1;
    }

    return $decoded === '' ? null : $decoded;
}

function essayiq_totp_code_from_bytes(string $secret, int $timestamp): string
{
    $counter = intdiv($timestamp, 30);
    $message = pack('N2', intdiv($counter, 4294967296), $counter % 4294967296);
    $hash = hash_hmac('sha1', $message, $secret, true);
    $offset = ord($hash[strlen($hash) - 1]) & 15;
    $binary = ord($hash[$offset]) & 127;
    for ($index = 1; $index < 4; $index++) {
        $binary = ($binary << 8) | ord($hash[$offset + $index]);
    }

    return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
}

function essayiq_totp_generate_code(string $base32Secret, ?int $timestamp = null): string
{
    $secret = essayiq_totp_base32_decode($base32Secret);
    if ($secret === null) {
        throw new RuntimeException('The authenticator secret is invalid.');
    }

    return essayiq_totp_code_from_bytes($secret, $timestamp ?? time());
}

function essayiq_totp_verify_code(string $base32Secret, string $code, ?int $timestamp = null, int $window = 1): bool
{
    if (!preg_match('/\A[0-9]{6}\z/', $code) || $window < 0 || $window > 2) {
        return false;
    }

    $secret = essayiq_totp_base32_decode($base32Secret);
    if ($secret === null) {
        return false;
    }

    $timestamp = $timestamp ?? time();
    for ($offset = -$window; $offset <= $window; $offset++) {
        if (hash_equals(essayiq_totp_code_from_bytes($secret, $timestamp + ($offset * 30)), $code)) {
            return true;
        }
    }

    return false;
}

function essayiq_totp_encrypt_secret(string $base32Secret, int $userId): string
{
    $secret = essayiq_totp_base32_decode($base32Secret);
    if ($userId <= 0 || $secret === null || !function_exists('openssl_encrypt')) {
        throw new RuntimeException('The authenticator secret could not be protected on this server.');
    }

    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $base32Secret,
        'aes-256-gcm',
        essayiq_two_factor_derived_key('totp-encryption'),
        OPENSSL_RAW_DATA,
        $nonce,
        $tag,
        'EssayIQ/admin-totp/v1/' . $userId
    );
    if ($ciphertext === false || strlen($tag) !== 16) {
        throw new RuntimeException('The authenticator secret could not be protected on this server.');
    }

    return base64_encode("\x01" . $nonce . $tag . $ciphertext);
}

function essayiq_totp_decrypt_secret(string $encryptedSecret, int $userId): string
{
    $packed = base64_decode($encryptedSecret, true);
    if ($userId <= 0 || $packed === false || strlen($packed) < 30 || $packed[0] !== "\x01" || !function_exists('openssl_decrypt')) {
        throw new RuntimeException('The saved authenticator secret could not be read.');
    }

    $secret = openssl_decrypt(
        substr($packed, 29),
        'aes-256-gcm',
        essayiq_two_factor_derived_key('totp-encryption'),
        OPENSSL_RAW_DATA,
        substr($packed, 1, 12),
        substr($packed, 13, 16),
        'EssayIQ/admin-totp/v1/' . $userId
    );
    if ($secret === false || essayiq_totp_base32_decode($secret) === null) {
        throw new RuntimeException('The saved authenticator secret could not be read.');
    }

    return $secret;
}

function essayiq_totp_create_recovery_codes(int $userId, int $count = 10): array
{
    if ($userId <= 0 || $count < 1 || $count > 20) {
        throw new InvalidArgumentException('Invalid recovery-code request.');
    }

    $codes = [];
    $hashes = [];
    $pepper = essayiq_two_factor_derived_key('recovery-codes');

    for ($index = 0; $index < $count; $index++) {
        $hex = strtoupper(bin2hex(random_bytes(16)));
        $codes[] = implode('-', str_split($hex, 8));
        $hashes[] = hash_hmac('sha256', $userId . ':' . $hex, $pepper);
    }

    return ['codes' => $codes, 'hashes' => $hashes];
}

function essayiq_totp_consume_recovery_code(mysqli $conn, int $userId, string $submittedCode): bool
{
    $normalized = strtoupper(preg_replace('/[\s-]/', '', $submittedCode));
    if (!preg_match('/\A[A-F0-9]{32}\z/', $normalized)) {
        return false;
    }

    $submittedHash = hash_hmac('sha256', $userId . ':' . $normalized, essayiq_two_factor_derived_key('recovery-codes'));
    $stmt = $conn->prepare(
        'SELECT id, code_hash FROM admin_two_factor_recovery_codes
         WHERE user_id = ? AND used_at IS NULL'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $codes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($codes as $recoveryCode) {
        if (!hash_equals($recoveryCode['code_hash'], $submittedHash)) {
            continue;
        }
        $id = (int) $recoveryCode['id'];
        $consume = $conn->prepare(
            'UPDATE admin_two_factor_recovery_codes SET used_at = NOW()
             WHERE id = ? AND user_id = ? AND used_at IS NULL'
        );
        $consume->bind_param('ii', $id, $userId);
        $consume->execute();
        $consumed = $consume->affected_rows === 1;
        $consume->close();

        return $consumed;
    }

    return false;
}

function essayiq_two_factor_is_rate_limited(mysqli $conn, int $userId, string $purpose): bool
{
    if (!in_array($purpose, ['login', 'setup', 'disable'], true)) {
        throw new InvalidArgumentException('Invalid two-factor rate-limit purpose.');
    }

    $stmt = $conn->prepare(
        'SELECT (COALESCE(locked_until > NOW(), 0)
                 OR (attempts >= ? AND window_started_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE))) AS rate_limited
         FROM admin_two_factor_attempts WHERE user_id = ? AND purpose = ? LIMIT 1'
    );
    $maxAttempts = ESSAYIQ_TWO_FACTOR_MAX_ATTEMPTS;
    $stmt->bind_param('iis', $maxAttempts, $userId, $purpose);
    $stmt->execute();
    $attempt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $attempt !== null && (bool) $attempt['rate_limited'];
}

function essayiq_two_factor_record_failure(mysqli $conn, int $userId, string $purpose): void
{
    if (!in_array($purpose, ['login', 'setup', 'disable'], true)) {
        throw new InvalidArgumentException('Invalid two-factor rate-limit purpose.');
    }

    $stmt = $conn->prepare(
        'INSERT INTO admin_two_factor_attempts (user_id, purpose, attempts, window_started_at)
         VALUES (?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE
            attempts = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), 1, attempts + 1),
            locked_until = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), NULL,
                IF(attempts >= ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), locked_until)),
            window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), NOW(), window_started_at)'
    );
    $maxAttempts = ESSAYIQ_TWO_FACTOR_MAX_ATTEMPTS;
    $stmt->bind_param('isi', $userId, $purpose, $maxAttempts);
    $stmt->execute();
    $stmt->close();
}

function essayiq_two_factor_clear_attempts(mysqli $conn, int $userId, string $purpose): void
{
    $stmt = $conn->prepare('DELETE FROM admin_two_factor_attempts WHERE user_id = ? AND purpose = ?');
    $stmt->bind_param('is', $userId, $purpose);
    $stmt->execute();
    $stmt->close();
}
