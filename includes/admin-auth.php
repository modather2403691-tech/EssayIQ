<?php
require_once __DIR__ . '/auth.php';
essayiq_require_role('admin');
require_once __DIR__ . '/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminCheck = $conn->prepare("SELECT role, account_status, name, profile_image FROM users WHERE id = ? LIMIT 1");
$adminCheck->bind_param('i', $adminId);
$adminCheck->execute();
$currentAdmin = $adminCheck->get_result()->fetch_assoc();
$adminCheck->close();

if (!$currentAdmin || $currentAdmin['role'] !== 'admin' || $currentAdmin['account_status'] !== 'active') {
    $_SESSION = [];
    session_destroy();
    http_response_code(403);
    exit('This administrator account is no longer active.');
}

$_SESSION['user_name'] = $currentAdmin['name'];
$adminPhotoUrl = essayiq_admin_profile_photo_url($currentAdmin['profile_image'] ?? null);
