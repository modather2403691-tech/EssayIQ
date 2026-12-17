<?php
require_once __DIR__ . '/../includes/admin-auth.php';

header('Content-Type: application/json; charset=utf-8');

function profile_action_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function record_profile_action(mysqli $conn, string $action, string $summary): void
{
    $adminId = (int) $_SESSION['user_id'];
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
    profile_action_response(405, ['ok' => false, 'message' => 'This action requires a POST request.']);
}

$sessionToken = (string) ($_SESSION['admin_csrf_token'] ?? '');
$submittedToken = (string) ($_POST['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
    profile_action_response(403, ['ok' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

$action = (string) ($_POST['action'] ?? '');
$adminId = (int) $_SESSION['user_id'];
$uploadedPath = null;

try {
    $conn->begin_transaction();

    if ($action === 'save_profile') {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $department = trim((string) ($_POST['department'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 || $department === '' || mb_strlen($department) > 120) {
            $conn->rollback();
            profile_action_response(422, ['ok' => false, 'message' => 'Enter a valid name, email, and department.']);
        }

        $stmt = $conn->prepare('UPDATE users SET name = ?, email = ?, department = ? WHERE id = ?');
        $stmt->bind_param('sssi', $name, $email, $department, $adminId);
        $stmt->execute();
        $stmt->close();
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['name'] = $name;
        $_SESSION['email'] = $email;
        record_profile_action($conn, 'admin_profile_updated', 'Updated administrator profile details.');
        $conn->commit();
        profile_action_response(200, ['ok' => true, 'message' => 'Profile updated.']);
    }

    if ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        if (strlen($newPassword) < 8 || $newPassword !== $confirmPassword) {
            $conn->rollback();
            profile_action_response(422, ['ok' => false, 'message' => 'Use at least 8 characters and make both new passwords match.']);
        }
        $stmt = $conn->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || !password_verify($currentPassword, $account['password'])) {
            $conn->rollback();
            profile_action_response(403, ['ok' => false, 'message' => 'The current password is incorrect.']);
        }
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->bind_param('si', $passwordHash, $adminId);
        $stmt->execute();
        $stmt->close();
        record_profile_action($conn, 'admin_password_changed', 'Changed administrator password.');
        $conn->commit();
        profile_action_response(200, ['ok' => true, 'message' => 'Password changed.']);
    }

    if ($action === 'upload_photo') {
        $file = $_FILES['photo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            $conn->rollback();
            profile_action_response(422, ['ok' => false, 'message' => 'Choose an image smaller than 2 MB.']);
        }
        $imageInfo = getimagesize($file['tmp_name']);
        $extensions = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
        $mime = $imageInfo['mime'] ?? '';
        if (!$imageInfo || !isset($extensions[$mime])) {
            $conn->rollback();
            profile_action_response(422, ['ok' => false, 'message' => 'Choose a valid JPG, PNG, or WebP image.']);
        }

        $uploadDirectory = __DIR__ . '/../assets/uploads/admin';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $conn->rollback();
            profile_action_response(500, ['ok' => false, 'message' => 'The profile photo folder could not be created.']);
        }
        $fileName = bin2hex(random_bytes(16)) . $extensions[$mime];
        $uploadedPath = 'assets/uploads/admin/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . '/' . $fileName)) {
            $conn->rollback();
            profile_action_response(500, ['ok' => false, 'message' => 'The photo could not be saved.']);
        }
        $stmt = $conn->prepare('UPDATE users SET profile_image = ? WHERE id = ?');
        $stmt->bind_param('si', $uploadedPath, $adminId);
        $stmt->execute();
        $stmt->close();
        record_profile_action($conn, 'admin_profile_photo_changed', 'Updated administrator profile photo.');
        $conn->commit();
        profile_action_response(200, [
            'ok' => true,
            'photo_url' => essayiq_admin_profile_photo_url($uploadedPath),
        ]);
    }

    if ($action === 'remove_photo') {
        $stmt = $conn->prepare('UPDATE users SET profile_image = NULL WHERE id = ?');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $stmt->close();
        record_profile_action($conn, 'admin_profile_photo_removed', 'Removed administrator profile photo.');
        $conn->commit();
        profile_action_response(200, ['ok' => true, 'message' => 'Profile photo removed.']);
    }

    $conn->rollback();
    profile_action_response(422, ['ok' => false, 'message' => 'Unknown profile action.']);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    if ($uploadedPath !== null) {
        $uploadedFile = __DIR__ . '/../' . $uploadedPath;
        if (is_file($uploadedFile)) unlink($uploadedFile);
    }
    if ((int) $exception->getCode() === 1062) {
        profile_action_response(409, ['ok' => false, 'message' => 'That email address is already registered.']);
    }
    error_log('EssayIQ admin profile action failed: ' . $exception->getMessage());
    profile_action_response(500, ['ok' => false, 'message' => 'The profile could not be updated. Please try again.']);
} finally {
    $conn->close();
}
