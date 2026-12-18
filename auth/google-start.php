<?php
require_once __DIR__ . '/../includes/auth.php';
essayiq_start_session();
require_once __DIR__ . '/../includes/google-oauth.php';

$config = essayiq_google_oauth_config();
if ($config === null) {
    header('Location: login.php?error=google-unavailable');
    exit;
}

$role = (string) ($_GET['role'] ?? 'student');
if (!in_array($role, ['student', 'instructor'], true)) {
    header('Location: register.php?error=google-role');
    exit;
}

$state = bin2hex(random_bytes(32));
$verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
$_SESSION['google_oauth_state'] = $state;
$_SESSION['google_oauth_verifier'] = $verifier;
$_SESSION['google_oauth_role'] = $role;

$parameters = [
    'client_id' => $config['client_id'],
    'redirect_uri' => $config['redirect_uri'],
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'code_challenge' => $challenge,
    'code_challenge_method' => 'S256',
    'prompt' => 'select_account',
];
header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
exit;