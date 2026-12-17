<?php
/** Shared session and role checks for protected EssayIQ pages. */
function essayiq_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
        'path' => '/',
    ]);

    session_start();
}

function essayiq_establish_authenticated_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION = [];

    $role = strtolower(trim((string) $user['role']));
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_name'] = (string) $user['name'];
    $_SESSION['user_email'] = (string) $user['email'];
    $_SESSION['user_role'] = $role;
    $_SESSION['name'] = (string) $user['name'];
    $_SESSION['email'] = (string) $user['email'];
    $_SESSION['role'] = $role;
}

function essayiq_admin_profile_photo_url(?string $relativePath): string
{
    if ($relativePath === null || !preg_match('~\Aassets/uploads/admin/[a-f0-9]{32}\.(?:jpg|png|webp)\z~i', $relativePath)) {
        return '';
    }

    $projectRoot = realpath(__DIR__ . '/..');
    $uploadRoot = $projectRoot === false ? false : realpath($projectRoot . '/assets/uploads/admin');
    $imagePath = $projectRoot === false
        ? false
        : realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
    if ($uploadRoot === false || $imagePath === false || !is_file($imagePath)) {
        return '';
    }

    $uploadPrefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (stripos($imagePath, $uploadPrefix) !== 0) {
        return '';
    }

    return '/EssayIQ/' . $relativePath . '?v=' . (int) filemtime($imagePath);
}

function essayiq_require_role($allowedRoles): void
{
    essayiq_start_session();
    $allowedRoles = (array) $allowedRoles;
    $role = $_SESSION['user_role'] ?? '';

    if (!isset($_SESSION['user_id'])) {
        $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $projectRoot = rtrim(dirname(dirname($scriptPath)), '/');
        header('Location: ' . $projectRoot . '/auth/login.php');
        exit;
    }

    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to view this page.');
    }
}
