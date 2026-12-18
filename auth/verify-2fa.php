<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/two-factor.php';

essayiq_start_session();
header('Cache-Control: no-store, private');

$twoFactorAvailable = essayiq_two_factor_is_available();
$pendingUserId = (int) ($_SESSION['admin_2fa_pending_user_id'] ?? 0);
$pendingAt = (int) ($_SESSION['admin_2fa_pending_since'] ?? 0);
if (!$twoFactorAvailable && $pendingUserId > 0) {
    unset($_SESSION['admin_2fa_pending_user_id'], $_SESSION['admin_2fa_pending_since'], $_SESSION['admin_2fa_pending_csrf']);
    $conn->close();
    header('Location: login.php?error=two-factor-unavailable');
    exit;
}
if ($pendingUserId <= 0 || $pendingAt <= 0 || time() - $pendingAt > 600) {
    unset($_SESSION['admin_2fa_pending_user_id'], $_SESSION['admin_2fa_pending_since'], $_SESSION['admin_2fa_pending_csrf']);
    $conn->close();
    header('Location: login.php?error=two-factor-expired');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_SESSION['admin_2fa_pending_csrf'] ?? '');
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if ($csrfToken === '' || !hash_equals($csrfToken, $submittedToken)) {
        $error = 'Your verification session expired. Refresh and try again.';
    } elseif (essayiq_two_factor_is_rate_limited($conn, $pendingUserId, 'login')) {
        $error = 'Too many verification attempts. Try again in 15 minutes.';
    } else {
        $stmt = $conn->prepare(
            'SELECT id, name, email, role, account_status, two_factor_secret_encrypted, two_factor_enabled_at
             FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $pendingUserId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || $user['role'] !== 'admin' || $user['account_status'] !== 'active'
            || $user['two_factor_enabled_at'] === null || empty($user['two_factor_secret_encrypted'])) {
            $error = 'This sign-in challenge is no longer valid. Return to login and try again.';
        } else {
            try {
                $secret = essayiq_totp_decrypt_secret($user['two_factor_secret_encrypted'], $pendingUserId);
                $submittedCode = trim((string) ($_POST['code'] ?? ''));
                $verified = essayiq_totp_verify_code($secret, $submittedCode);
                if (!$verified) {
                    $verified = essayiq_totp_consume_recovery_code($conn, $pendingUserId, $submittedCode);
                }

                if (!$verified) {
                    essayiq_two_factor_record_failure($conn, $pendingUserId, 'login');
                    $error = 'The authenticator or recovery code is incorrect.';
                } else {
                    essayiq_two_factor_clear_attempts($conn, $pendingUserId, 'login');
                    $stmt = $conn->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
                    $stmt->bind_param('i', $pendingUserId);
                    $stmt->execute();
                    $stmt->close();

                    essayiq_establish_authenticated_session($user);
                    $conn->close();
                    header('Location: ../admin/dashboard.php');
                    exit;
                }
            } catch (RuntimeException $exception) {
                error_log('EssayIQ administrator 2FA login could not verify the saved secret: ' . $exception->getMessage());
                $error = 'Two-factor verification is temporarily unavailable. Contact an administrator.';
            }
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Verify administrator sign-in | EssayIQ</title>
    <link rel="stylesheet" href="../assets/css/auth.css?v=1">
    <style>
        .two-factor-card { max-width: 470px; }
        .two-factor-card .login-input input { letter-spacing: .12em; }
        .two-factor-help { color: #9aadd0; line-height: 1.6; margin-bottom: 20px; }
    </style>
</head>
<body>
<div class="login-page">
    <div class="login-decoration login-decoration-top"></div>
    <div class="login-decoration login-decoration-bottom"></div>
    <div class="login-dots"></div>
    <main class="login-card two-factor-card">
        <p class="login-subtitle">ADMINISTRATOR SECURITY</p>
        <h1>Verify your sign-in</h1>
        <p class="two-factor-help">Enter the six-digit code from your authenticator app. You may enter a one-time recovery code instead.</p>
        <?php if ($error !== ''): ?>
            <div class="login-message login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <label for="code">Authenticator or recovery code</label>
            <div class="login-input">
                <span aria-hidden="true">⌑</span>
                <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus required>
            </div>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) $_SESSION['admin_2fa_pending_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="login-button"><span>→</span> Verify and continue</button>
        </form>
        <p class="login-footer"><a href="logout.php">Cancel and return to login</a></p>
    </main>
</div>
</body>
</html>
