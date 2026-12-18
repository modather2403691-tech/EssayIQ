<?php
require_once __DIR__ . '/auth.php';
essayiq_require_role(['student', 'instructor']);
require_once __DIR__ . '/database.php';

function profile_action_redirect(string $role, string $message, string $type = 'success'): void
{
    $_SESSION['profile_flash'] = ['message' => $message, 'type' => $type];
    header('Location: ../' . $role . '/profile.php');
    exit;
}

function profile_remove_photo_file(?string $relativePath, string $role): void
{
    $pattern = '~\Aassets/uploads/profiles/' . preg_quote($role, '~') . '/[a-f0-9]{32}\.(?:jpg|png|webp)\z~i';
    if ($relativePath === null || !preg_match($pattern, $relativePath)) {
        return;
    }

    $projectRoot = realpath(__DIR__ . '/..');
    $uploadRoot = $projectRoot === false ? false : realpath($projectRoot . '/assets/uploads/profiles/' . $role);
    $filePath = $projectRoot === false
        ? false
        : realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
    if ($uploadRoot === false || $filePath === false || !is_file($filePath)) {
        return;
    }

    $prefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (stripos($filePath, $prefix) === 0) {
        unlink($filePath);
    }
}

function profile_current_account(mysqli $conn, int $userId, string $role): ?array
{
    $stmt = $conn->prepare('SELECT password, profile_image FROM users WHERE id = ? AND role = ? AND account_status = \'active\' LIMIT 1');
    $stmt->bind_param('is', $userId, $role);
    $stmt->execute();
    $account = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $account ?: null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('This action requires a POST request.');
}

$role = (string) ($_SESSION['user_role'] ?? '');
$userId = (int) $_SESSION['user_id'];
$sessionToken = (string) ($_SESSION['profile_csrf'] ?? '');
$submittedToken = (string) ($_POST['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
    profile_action_redirect($role, 'Your session expired. Refresh the page and try again.', 'error');
}

$account = profile_current_account($conn, $userId, $role);
if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../auth/login.php');
    exit;
}

$action = (string) ($_POST['action'] ?? '');
try {
    if ($action === 'save_details') {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $department = trim((string) ($_POST['department'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 || mb_strlen($department) > 120) {
            profile_action_redirect($role, 'Enter a valid name, email, and department or program.', 'error');
        }

        $stmt = $conn->prepare('UPDATE users SET name = ?, email = ?, department = ? WHERE id = ? AND role = ?');
        $stmt->bind_param('sssis', $name, $email, $department, $userId, $role);
        $stmt->execute();
        $stmt->close();
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['name'] = $name;
        $_SESSION['email'] = $email;
        profile_action_redirect($role, 'Your profile details were saved.');
    }

    if ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        if (strlen($newPassword) < 8 || strlen($newPassword) > 128 || $newPassword !== $confirmPassword) {
            profile_action_redirect($role, 'Use 8 to 128 characters and make both new passwords match.', 'error');
        }
        if (!password_verify($currentPassword, (string) $account['password'])) {
            profile_action_redirect($role, 'The current password is incorrect.', 'error');
        }

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ? AND role = ?');
        $stmt->bind_param('sis', $passwordHash, $userId, $role);
        $stmt->execute();
        $stmt->close();
        profile_action_redirect($role, 'Your password was changed.');
    }

    if ($action === 'upload_photo') {
        $file = $_FILES['photo'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $file['size'] > 2 * 1024 * 1024) {
            profile_action_redirect($role, 'Choose an image smaller than 2 MB.', 'error');
        }
        $imageInfo = getimagesize($file['tmp_name']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extensions = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
        if (!$imageInfo || !isset($extensions[$mime]) || ($imageInfo['mime'] ?? '') !== $mime ||
            $imageInfo[0] > 6000 || $imageInfo[1] > 6000) {
            profile_action_redirect($role, 'Choose a valid JPG, PNG, or WebP image up to 6000 by 6000 pixels.', 'error');
        }

        $uploadDirectory = __DIR__ . '/../assets/uploads/profiles/' . $role;
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            profile_action_redirect($role, 'The profile photo folder could not be created.', 'error');
        }
        $fileName = bin2hex(random_bytes(16)) . $extensions[$mime];
        $relativePath = 'assets/uploads/profiles/' . $role . '/' . $fileName;
        $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
            profile_action_redirect($role, 'The photo could not be saved.', 'error');
        }

        try {
            $stmt = $conn->prepare('UPDATE users SET profile_image = ? WHERE id = ? AND role = ?');
            $stmt->bind_param('sis', $relativePath, $userId, $role);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $exception) {
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
            throw $exception;
        }
        profile_remove_photo_file($account['profile_image'] ?? null, $role);
        profile_action_redirect($role, 'Your profile photo was updated.');
    }

    if ($action === 'remove_photo') {
        $stmt = $conn->prepare('UPDATE users SET profile_image = NULL WHERE id = ? AND role = ?');
        $stmt->bind_param('is', $userId, $role);
        $stmt->execute();
        $stmt->close();
        profile_remove_photo_file($account['profile_image'] ?? null, $role);
        profile_action_redirect($role, 'Your profile photo was removed.');
    }

    profile_action_redirect($role, 'Unknown profile action.', 'error');
} catch (mysqli_sql_exception $exception) {
    if ((int) $exception->getCode() === 1062) {
        profile_action_redirect($role, 'That email address is already registered.', 'error');
    }
    error_log('EssayIQ user profile action failed: ' . $exception->getMessage());
    profile_action_redirect($role, 'The profile could not be updated. Please try again.', 'error');
}