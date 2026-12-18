<?php
require_once __DIR__ . '/_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('This action requires a POST request.');
}

$userId = forum_require_user();
forum_check_csrf();
$postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
if (!$postId) {
    http_response_code(400);
    exit('Invalid post.');
}

$db = forum_db();
$stmt = $db->prepare('DELETE FROM forum_posts WHERE id = ? AND user_id = ?');
$stmt->bind_param('ii', $postId, $userId);
$stmt->execute();
$deleted = $stmt->affected_rows === 1;
$stmt->close();
$db->close();

if (!$deleted) {
    http_response_code(404);
    exit('Post not found.');
}

header('Location: index.php');
exit;