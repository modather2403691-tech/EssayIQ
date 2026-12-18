<?php
require_once __DIR__ . '/_common.php';
$userId = forum_require_user();
$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT) ?: 0;
$title = '';
$body = '';
$category = 'question';
$error = '';
$post = null;

try {
    $db = forum_db();
    $stmt = $db->prepare('SELECT id, user_id, title, body, category FROM forum_posts WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$post || (int) $post['user_id'] !== $userId) {
        $db->close();
        http_response_code(404);
        exit('Post not found.');
    }

    $title = (string) $post['title'];
    $body = (string) $post['body'];
    $category = (string) $post['category'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        forum_check_csrf();
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        $category = (string) ($_POST['category'] ?? '');
        if (!in_array($category, ['question', 'discussion'], true)) {
            $error = 'Choose Question or Discussion.';
        } elseif (mb_strlen($title) < 5 || mb_strlen($title) > 200) {
            $error = 'The title must be between 5 and 200 characters.';
        } elseif (mb_strlen($body) < 10 || mb_strlen($body) > 10000) {
            $error = 'The post must be between 10 and 10,000 characters.';
        } else {
            $stmt = $db->prepare(
                'UPDATE forum_posts SET category = ?, title = ?, body = ? WHERE id = ? AND user_id = ?'
            );
            $stmt->bind_param('sssii', $category, $title, $body, $postId, $userId);
            $stmt->execute();
            $stmt->close();
            $db->close();
            header('Location: post.php?id=' . $postId);
            exit;
        }
    }

    $forumNotifications = forum_load_notifications($db, $userId);
    $db->close();
} catch (Throwable $exception) {
    $error = 'The post could not be loaded or updated.';
    if (isset($db) && $db instanceof mysqli) {
        $db->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Post | EssayIQ</title>
    <link rel="stylesheet" href="../assets/css/forum.css">
</head>
<body class="create-post-page">
<?php require __DIR__ . '/_navbar.php'; ?>
<main class="post-page-container">
    <a href="post.php?id=<?= (int) $postId ?>" class="back-to-forum">Back to post</a>
    <section class="write-reply-section create-post-card">
        <h1>Edit your post</h1>
        <p>Update the title, category, or discussion text.</p>
        <?php if ($error !== ''): ?><p class="forum-message forum-error" role="alert"><?= forum_h($error) ?></p><?php endif; ?>
        <form method="post" action="edit-post.php?id=<?= (int) $postId ?>" class="create-post-form">
            <input type="hidden" name="csrf_token" value="<?= forum_h(forum_csrf_token()) ?>">
            <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
            <label for="post-title">Title</label>
            <input id="post-title" name="title" type="text" minlength="5" maxlength="200" value="<?= forum_h($title) ?>" required>
            <label for="post-category">Category</label>
            <select id="post-category" name="category" required>
                <option value="question" <?= $category === 'question' ? 'selected' : '' ?>>Question</option>
                <option value="discussion" <?= $category === 'discussion' ? 'selected' : '' ?>>Discussion</option>
            </select>
            <label for="post-body">Post</label>
            <textarea id="post-body" name="body" minlength="10" maxlength="10000" required><?= forum_h($body) ?></textarea>
            <button class="new-post-btn" type="submit">Save changes</button>
            <a class="forum-cancel" href="post.php?id=<?= (int) $postId ?>">Cancel</a>
        </form>
    </section>
</main>
</body>
</html>