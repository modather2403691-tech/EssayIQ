<?php
require_once __DIR__ . '/_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('This action requires a POST request.');
}

$userId = forum_require_user();
forum_check_csrf();
$db = forum_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'mark_all') {
    $stmt = $db->prepare('UPDATE forum_notifications SET is_read = 1 WHERE recipient_user_id = ? AND is_read = 0');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();
    $db->close();
    header('Location: index.php');
    exit;
}

if ($action === 'open') {
    $notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
    if (!$notificationId) {
        $db->close();
        http_response_code(400);
        exit('Invalid notification.');
    }

    $stmt = $db->prepare(
        'SELECT post_id, reply_id FROM forum_notifications
         WHERE id = ? AND recipient_user_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $notificationId, $userId);
    $stmt->execute();
    $notification = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$notification) {
        $db->close();
        http_response_code(404);
        exit('Notification not found.');
    }

    $stmt = $db->prepare('UPDATE forum_notifications SET is_read = 1 WHERE id = ? AND recipient_user_id = ?');
    $stmt->bind_param('ii', $notificationId, $userId);
    $stmt->execute();
    $stmt->close();
    $db->close();

    $destination = 'post.php?id=' . (int) $notification['post_id'];
    if ($notification['reply_id'] !== null) {
        $destination .= '#replies';
    }
    header('Location: ' . $destination);
    exit;
}

$db->close();
http_response_code(400);
exit('Unknown notification action.');