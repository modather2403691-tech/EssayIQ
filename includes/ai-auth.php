<?php
require_once __DIR__ . '/auth.php';
essayiq_require_role(['admin', 'instructor']);
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/ai-data.php';

$aiUserId = (int) $_SESSION['user_id'];
$aiAccountCheck = $conn->prepare('SELECT role, account_status, name, profile_image FROM users WHERE id = ? LIMIT 1');
$aiAccountCheck->bind_param('i', $aiUserId);
$aiAccountCheck->execute();
$aiAccount = $aiAccountCheck->get_result()->fetch_assoc();
$aiAccountCheck->close();

if (!$aiAccount || !in_array($aiAccount['role'], ['admin', 'instructor'], true) || $aiAccount['account_status'] !== 'active') {
    $_SESSION = [];
    session_destroy();
    http_response_code(403);
    exit('This account is not permitted to use AI review tools.');
}

$_SESSION['user_name'] = $aiAccount['name'];
$adminPhotoUrl = essayiq_admin_profile_photo_url($aiAccount['profile_image'] ?? null);
if (empty($_SESSION['ai_csrf_token'])) {
    $_SESSION['ai_csrf_token'] = bin2hex(random_bytes(32));
}
