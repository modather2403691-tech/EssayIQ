<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

header('Content-Type: application/json; charset=utf-8');

function user_action_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function record_admin_action(mysqli $conn, string $action, int $entityId, string $summary): void
{
    $adminId = (int) $_SESSION['user_id'];
    $adminName = (string) ($_SESSION['user_name'] ?? 'Administrator');
    $entityType = 'user';
    $entityIdValue = (string) $entityId;
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare(
        'INSERT INTO admin_activity_logs (admin_id, admin_name, action, entity_type, entity_id, summary, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issssss', $adminId, $adminName, $action, $entityType, $entityIdValue, $summary, $ipAddress);
    $stmt->execute();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    user_action_response(405, ['ok' => false, 'message' => 'This action requires a POST request.']);
}

$submittedToken = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['admin_csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
    user_action_response(403, ['ok' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

$action = (string) ($_POST['action'] ?? '');
$roleMap = [
    'Student' => 'student',
    'Instructor' => 'instructor',
    'Administrator' => 'admin',
];
$statusMap = [
    'Active' => 'active',
    'Inactive' => 'suspended',
];

try {
    $conn->begin_transaction();

    if ($action === 'create') {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $roleLabel = (string) ($_POST['role'] ?? '');
        $statusLabel = (string) ($_POST['status'] ?? '');

        if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 || strlen($password) < 8 || !isset($roleMap[$roleLabel]) ||
            !isset($statusMap[$statusLabel])) {
            $conn->rollback();
            user_action_response(422, ['ok' => false, 'message' => 'Check the name, email, password, role, and status.']);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $role = $roleMap[$roleLabel];
        $status = $statusMap[$statusLabel];
        $stmt = $conn->prepare('INSERT INTO users (name, email, password, role, account_status) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('sssss', $name, $email, $passwordHash, $role, $status);
        $stmt->execute();
        $userId = (int) $conn->insert_id;
        $stmt->close();

        record_admin_action($conn, 'user_created', $userId, 'Created ' . $roleLabel . ' account for ' . $name . '.');
        $conn->commit();
        user_action_response(200, ['ok' => true, 'message' => 'User account created.']);
    }

    if (!in_array($action, ['role', 'status'], true)) {
        $conn->rollback();
        user_action_response(422, ['ok' => false, 'message' => 'Unknown user action.']);
    }

    $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    if (!$userId || $userId === (int) $_SESSION['user_id']) {
        $conn->rollback();
        user_action_response(422, ['ok' => false, 'message' => 'You cannot change your own role or account status here.']);
    }

    $stmt = $conn->prepare('SELECT id, name, role, account_status FROM users WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$target) {
        $conn->rollback();
        user_action_response(404, ['ok' => false, 'message' => 'That user account was not found.']);
    }

    if ($action === 'role') {
        $roleLabel = (string) ($_POST['role'] ?? '');
        if (!isset($roleMap[$roleLabel])) {
            $conn->rollback();
            user_action_response(422, ['ok' => false, 'message' => 'Select a valid role.']);
        }
        $newRole = $roleMap[$roleLabel];
        if ($target['role'] === 'admin' && $target['account_status'] === 'active' && $newRole !== 'admin') {
            $activeAdmins = $conn->query("SELECT id FROM users WHERE role = 'admin' AND account_status = 'active' FOR UPDATE");
            if ($activeAdmins->num_rows <= 1) {
                $conn->rollback();
                user_action_response(409, ['ok' => false, 'message' => 'The last active administrator cannot be changed to another role.']);
            }
        }
        if ($newRole === $target['role']) {
            $conn->rollback();
            user_action_response(200, ['ok' => true, 'message' => 'The account already has that role.']);
        }
        $stmt = $conn->prepare('UPDATE users SET role = ? WHERE id = ?');
        $stmt->bind_param('si', $newRole, $userId);
        $stmt->execute();
        $stmt->close();
        record_admin_action($conn, 'user_role_changed', $userId, 'Changed ' . $target['name'] . ' role from ' . $target['role'] . ' to ' . $newRole . '.');
    } else {
        $statusLabel = (string) ($_POST['status'] ?? '');
        if (!isset($statusMap[$statusLabel])) {
            $conn->rollback();
            user_action_response(422, ['ok' => false, 'message' => 'Select a valid account status.']);
        }
        $newStatus = $statusMap[$statusLabel];
        if ($target['role'] === 'admin' && $target['account_status'] === 'active' && $newStatus !== 'active') {
            $activeAdmins = $conn->query("SELECT id FROM users WHERE role = 'admin' AND account_status = 'active' FOR UPDATE");
            if ($activeAdmins->num_rows <= 1) {
                $conn->rollback();
                user_action_response(409, ['ok' => false, 'message' => 'The last active administrator cannot be suspended.']);
            }
        }
        if ($newStatus === $target['account_status']) {
            $conn->rollback();
            user_action_response(200, ['ok' => true, 'message' => 'The account already has that status.']);
        }
        $stmt = $conn->prepare('UPDATE users SET account_status = ? WHERE id = ?');
        $stmt->bind_param('si', $newStatus, $userId);
        $stmt->execute();
        $stmt->close();
        record_admin_action($conn, 'user_status_changed', $userId, 'Changed ' . $target['name'] . ' status to ' . $newStatus . '.');
    }

    $conn->commit();
    user_action_response(200, ['ok' => true, 'message' => 'User account updated.']);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    if ((int) $exception->getCode() === 1062) {
        user_action_response(409, ['ok' => false, 'message' => 'That email address is already registered.']);
    }
    error_log('EssayIQ admin user action failed: ' . $exception->getMessage());
    user_action_response(500, ['ok' => false, 'message' => 'The account could not be updated. Please try again.']);
} finally {
    $conn->close();
}
