<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/two-factor.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function two_factor_action_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function record_two_factor_activity(mysqli $conn, int $adminId, string $action, string $summary): void
{
    $adminName = (string) ($_SESSION['user_name'] ?? 'Administrator');
    $entityType = 'admin_profile';
    $entityId = (string) $adminId;
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare(
        'INSERT INTO admin_activity_logs (admin_id, admin_name, action, entity_type, entity_id, summary, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issssss', $adminId, $adminName, $action, $entityType, $entityId, $summary, $ipAddress);
    $stmt->execute();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    two_factor_action_response(405, ['ok' => false, 'message' => 'This action requires a POST request.']);
}

$csrfToken = (string) ($_SESSION['admin_csrf_token'] ?? '');
$submittedToken = (string) ($_POST['csrf_token'] ?? '');
if ($csrfToken === '' || !hash_equals($csrfToken, $submittedToken)) {
    two_factor_action_response(403, ['ok' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

$action = (string) ($_POST['action'] ?? '');
$adminId = (int) $_SESSION['user_id'];
$transactionStarted = false;

if (!essayiq_two_factor_is_available()) {
    two_factor_action_response(503, ['ok' => false, 'message' => 'Two-factor authentication is unavailable on this host because a persistent encryption key is not configured.']);
}

try {
    if ($action === 'start') {
        if (essayiq_two_factor_is_rate_limited($conn, $adminId, 'setup')) {
            two_factor_action_response(429, ['ok' => false, 'message' => 'Too many setup attempts. Try again in 15 minutes.']);
        }

        $stmt = $conn->prepare('SELECT password, two_factor_enabled_at FROM users WHERE id = ? AND role = \'admin\' LIMIT 1');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || $account['two_factor_enabled_at'] !== null) {
            two_factor_action_response(409, ['ok' => false, 'message' => 'Two-factor authentication is already enabled or the account is unavailable.']);
        }

        $currentPassword = (string) ($_POST['current_password'] ?? '');
        if (!password_verify($currentPassword, $account['password'])) {
            essayiq_two_factor_record_failure($conn, $adminId, 'setup');
            two_factor_action_response(403, ['ok' => false, 'message' => 'The current password is incorrect.']);
        }

        essayiq_two_factor_master_key();
        $secret = essayiq_totp_base32_encode(random_bytes(20));
        $_SESSION['admin_2fa_setup_secret'] = essayiq_totp_encrypt_secret($secret, $adminId);
        $_SESSION['admin_2fa_setup_expires'] = time() + 600;
        two_factor_action_response(200, ['ok' => true, 'manual_key' => $secret]);
    }

    if ($action === 'cancel_setup') {
        unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_setup_expires']);
        two_factor_action_response(200, ['ok' => true]);
    }

    if ($action === 'confirm') {
        $encryptedPendingSecret = (string) ($_SESSION['admin_2fa_setup_secret'] ?? '');
        $expiresAt = (int) ($_SESSION['admin_2fa_setup_expires'] ?? 0);
        if ($encryptedPendingSecret === '' || $expiresAt < time()) {
            unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_setup_expires']);
            two_factor_action_response(410, ['ok' => false, 'message' => 'Setup expired. Start again to get a new authenticator key.']);
        }
        if (essayiq_two_factor_is_rate_limited($conn, $adminId, 'setup')) {
            two_factor_action_response(429, ['ok' => false, 'message' => 'Too many setup attempts. Try again in 15 minutes.']);
        }

        $secret = essayiq_totp_decrypt_secret($encryptedPendingSecret, $adminId);
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!essayiq_totp_verify_code($secret, $code)) {
            essayiq_two_factor_record_failure($conn, $adminId, 'setup');
            two_factor_action_response(422, ['ok' => false, 'message' => 'That authenticator code is invalid. Check your device clock and try again.']);
        }

        $encryptedSecret = essayiq_totp_encrypt_secret($secret, $adminId);
        $recoveryCodes = essayiq_totp_create_recovery_codes($adminId);
        $conn->begin_transaction();
        $transactionStarted = true;

        $stmt = $conn->prepare(
            'UPDATE users SET two_factor_secret_encrypted = ?, two_factor_enabled_at = NOW()
             WHERE id = ? AND role = \'admin\' AND two_factor_enabled_at IS NULL'
        );
        $stmt->bind_param('si', $encryptedSecret, $adminId);
        $stmt->execute();
        $enabled = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$enabled) {
            $conn->rollback();
            $transactionStarted = false;
            two_factor_action_response(409, ['ok' => false, 'message' => 'Two-factor authentication is already enabled or the account is unavailable.']);
        }

        $insertCode = $conn->prepare(
            'INSERT INTO admin_two_factor_recovery_codes (user_id, code_hash) VALUES (?, ?)'
        );
        foreach ($recoveryCodes['hashes'] as $codeHash) {
            $insertCode->bind_param('is', $adminId, $codeHash);
            $insertCode->execute();
        }
        $insertCode->close();
        essayiq_two_factor_clear_attempts($conn, $adminId, 'setup');
        record_two_factor_activity($conn, $adminId, 'admin_two_factor_enabled', 'Enabled authenticator-app two-factor authentication.');
        $conn->commit();
        $transactionStarted = false;

        unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_setup_expires']);
        two_factor_action_response(200, [
            'ok' => true,
            'message' => 'Two-factor authentication is enabled.',
            'recovery_codes' => $recoveryCodes['codes'],
        ]);
    }

    if ($action === 'disable') {
        if (essayiq_two_factor_is_rate_limited($conn, $adminId, 'disable')) {
            two_factor_action_response(429, ['ok' => false, 'message' => 'Too many attempts. Try again in 15 minutes.']);
        }

        $stmt = $conn->prepare(
            'SELECT password, two_factor_secret_encrypted, two_factor_enabled_at
             FROM users WHERE id = ? AND role = \'admin\' LIMIT 1'
        );
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || $account['two_factor_enabled_at'] === null || empty($account['two_factor_secret_encrypted'])) {
            two_factor_action_response(409, ['ok' => false, 'message' => 'Two-factor authentication is not enabled.']);
        }

        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!password_verify($currentPassword, $account['password'])) {
            essayiq_two_factor_record_failure($conn, $adminId, 'disable');
            two_factor_action_response(403, ['ok' => false, 'message' => 'The password or authenticator code is incorrect.']);
        }

        $secret = essayiq_totp_decrypt_secret($account['two_factor_secret_encrypted'], $adminId);
        if (!essayiq_totp_verify_code($secret, $code)) {
            essayiq_two_factor_record_failure($conn, $adminId, 'disable');
            two_factor_action_response(403, ['ok' => false, 'message' => 'The password or authenticator code is incorrect.']);
        }

        $conn->begin_transaction();
        $transactionStarted = true;
        $stmt = $conn->prepare(
            'UPDATE users SET two_factor_secret_encrypted = NULL, two_factor_enabled_at = NULL
             WHERE id = ? AND role = \'admin\' AND two_factor_enabled_at IS NOT NULL'
        );
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $disabled = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$disabled) {
            $conn->rollback();
            $transactionStarted = false;
            two_factor_action_response(409, ['ok' => false, 'message' => 'Two-factor authentication is no longer enabled.']);
        }
        $stmt = $conn->prepare('DELETE FROM admin_two_factor_recovery_codes WHERE user_id = ?');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $stmt->close();
        essayiq_two_factor_clear_attempts($conn, $adminId, 'disable');
        essayiq_two_factor_clear_attempts($conn, $adminId, 'login');
        record_two_factor_activity($conn, $adminId, 'admin_two_factor_disabled', 'Disabled authenticator-app two-factor authentication.');
        $conn->commit();
        $transactionStarted = false;

        unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_setup_expires']);
        two_factor_action_response(200, ['ok' => true, 'message' => 'Two-factor authentication is disabled.']);
    }

    two_factor_action_response(422, ['ok' => false, 'message' => 'Unknown two-factor action.']);
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted) {
        try {
            $conn->rollback();
        } catch (mysqli_sql_exception $rollbackException) {
            error_log('EssayIQ administrator 2FA rollback failed: ' . $rollbackException->getMessage());
        }
    }
    error_log('EssayIQ administrator 2FA action failed: ' . $exception->getMessage());
    two_factor_action_response(500, ['ok' => false, 'message' => 'The two-factor setting could not be updated. Please try again.']);
} catch (RuntimeException $exception) {
    two_factor_action_response(503, ['ok' => false, 'message' => $exception->getMessage()]);
} finally {
    $conn->close();
}
