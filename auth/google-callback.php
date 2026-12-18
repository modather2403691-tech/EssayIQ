<?php
require_once __DIR__ . '/../includes/auth.php';
essayiq_start_session();
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/google-oauth.php';
require_once __DIR__ . '/../includes/two-factor.php';

function essayiq_google_redirect_error(string $error): void
{
    header('Location: login.php?error=' . rawurlencode($error));
    exit;
}

$config = essayiq_google_oauth_config();
$savedState = (string) ($_SESSION['google_oauth_state'] ?? '');
$savedVerifier = (string) ($_SESSION['google_oauth_verifier'] ?? '');
$roleForNewUser = (string) ($_SESSION['google_oauth_role'] ?? 'student');
unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_verifier'], $_SESSION['google_oauth_role']);

if ($config === null || $savedState === '' || $savedVerifier === '' ||
    !isset($_GET['state'], $_GET['code']) || !is_string($_GET['state']) || !is_string($_GET['code']) ||
    !hash_equals($savedState, $_GET['state']) || $_GET['code'] === '') {
    $conn->close();
    essayiq_google_redirect_error('google-failed');
}

try {
    $token = essayiq_google_http_request('https://oauth2.googleapis.com/token', [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $_GET['code'],
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $config['redirect_uri'],
            'grant_type' => 'authorization_code',
            'code_verifier' => $savedVerifier,
        ], '', '&', PHP_QUERY_RFC3986),
    ]);
    $accessToken = (string) ($token['access_token'] ?? '');
    if ($accessToken === '') {
        throw new RuntimeException('Google did not return an access token.');
    }

    $googleUser = essayiq_google_http_request('https://openidconnect.googleapis.com/v1/userinfo', [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
    ]);
    $googleSubject = (string) ($googleUser['sub'] ?? '');
    $email = strtolower(trim((string) ($googleUser['email'] ?? '')));
    $emailVerified = ($googleUser['email_verified'] ?? false) === true || ($googleUser['email_verified'] ?? '') === 'true';
    $name = trim((string) ($googleUser['name'] ?? ''));
    if ($googleSubject === '' || strlen($googleSubject) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$emailVerified) {
        throw new RuntimeException('Google did not return a verified email address.');
    }
    if ($name === '') {
        $name = strstr($email, '@', true) ?: 'Google user';
    }
    $name = mb_substr($name, 0, 100);

    $stmt = $conn->prepare(
        'SELECT id, name, email, password, role, account_status, google_sub,
                two_factor_secret_encrypted, two_factor_enabled_at
         FROM users WHERE google_sub = ? LIMIT 1'
    );
    $stmt->bind_param('s', $googleSubject);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        $stmt = $conn->prepare(
            'SELECT id, name, email, password, role, account_status, google_sub,
                    two_factor_secret_encrypted, two_factor_enabled_at
             FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            if (!empty($user['google_sub']) && !hash_equals((string) $user['google_sub'], $googleSubject)) {
                throw new RuntimeException('This email is already linked to a different Google account.');
            }
            if (empty($user['google_sub'])) {
                $stmt = $conn->prepare('UPDATE users SET google_sub = ? WHERE id = ? AND google_sub IS NULL');
                $stmt->bind_param('si', $googleSubject, $user['id']);
                $stmt->execute();
                $stmt->close();
                $user['google_sub'] = $googleSubject;
            }
        } else {
            if (!in_array($roleForNewUser, ['student', 'instructor'], true)) {
                $roleForNewUser = 'student';
            }
            $unusablePasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                'INSERT INTO users (name, email, password, role, google_sub)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('sssss', $name, $email, $unusablePasswordHash, $roleForNewUser, $googleSubject);
            $stmt->execute();
            $userId = (int) $stmt->insert_id;
            $stmt->close();
            $stmt = $conn->prepare(
                'SELECT id, name, email, password, role, account_status, google_sub,
                        two_factor_secret_encrypted, two_factor_enabled_at
                 FROM users WHERE id = ? LIMIT 1'
            );
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }

    if (!$user || ($user['account_status'] ?? 'active') !== 'active') {
        throw new RuntimeException('This account is not active.');
    }
    $role = strtolower(trim((string) $user['role']));
    $destinations = [
        'student' => '../student/dashboard.php',
        'instructor' => '../instructor/dashboard.php',
        'admin' => '../admin/dashboard.php',
    ];
    if (!isset($destinations[$role])) {
        throw new RuntimeException('This account role is not supported.');
    }

    if ($role === 'admin' && $user['two_factor_enabled_at'] !== null && essayiq_two_factor_is_available()) {
        session_regenerate_id(true);
        $_SESSION = [
            'admin_2fa_pending_user_id' => (int) $user['id'],
            'admin_2fa_pending_since' => time(),
            'admin_2fa_pending_csrf' => bin2hex(random_bytes(32)),
        ];
        $conn->close();
        header('Location: verify-2fa.php');
        exit;
    }

    essayiq_establish_authenticated_session($user);
    $conn->close();
    header('Location: ' . $destinations[$role]);
    exit;
} catch (Throwable $exception) {
    error_log('EssayIQ Google sign-in failed: ' . $exception->getMessage());
    $conn->close();
    essayiq_google_redirect_error('google-failed');
}