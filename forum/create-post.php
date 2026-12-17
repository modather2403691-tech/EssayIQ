<?php
// Load shared forum functions for database access, login checks, and form security.
require_once __DIR__ . '/_common.php';

// Keep form values so they can be shown again if validation fails.
$title = '';
$body = '';
$category = 'question';
$error = '';

try {
    // Connect to the database and make sure the forum tables exist.
    $db = forum_db();

    // Process the form only after it is submitted.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Get the signed-in user's ID; guests are redirected to login.
        $userId = forum_require_user();

        // Verify that the form was submitted from this user's session.
        forum_check_csrf();

        // Read the submitted fields and trim spaces around the text.
        $title = trim($_POST['title'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $category = $_POST['category'] ?? 'question';

        // Check the category and text lengths before saving.
        if (!in_array($category, ['question', 'discussion'], true)) {
            $error = 'Choose Question or Discussion.';
        } elseif (mb_strlen($title) < 5 || mb_strlen($title) > 200) {
            $error = 'The title must be between 5 and 200 characters.';
        } elseif (mb_strlen($body) < 10 || mb_strlen($body) > 10000) {
            $error = 'The post must be between 10 and 10,000 characters.';
        } else {
            // Prepared statements keep submitted values separate from SQL.
            $stmt = $db->prepare(
                'INSERT INTO forum_posts (user_id, category, title, body)
                 VALUES (?, ?, ?, ?)'
            );

            if (!$stmt) {
                throw new RuntimeException('Could not prepare your post.');
            }

            // Bind the user ID as an integer and the other values as strings.
            $stmt->bind_param('isss', $userId, $category, $title, $body);
            $stmt->execute();

            // Save the new ID so the browser can open this post.
            $newPostId = $stmt->insert_id;

            $stmt->close();
            $db->close();

            // Redirect after saving to prevent resubmitting the form on refresh.
            header('Location: post.php?id=' . (int) $newPostId);
            exit;
        }
    }

    // Close the connection after loading the form or handling invalid input.
    $db->close();
} catch (Throwable $e) {
    // Keep the error so the page can display it safely.
    $error = $e->getMessage();

    // Close the connection if an error happened before its normal close.
    if (isset($db) && $db instanceof mysqli) {
        $db->close();
    }
}

// Escape text before displaying it in HTML.
function create_post_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Post | EssayIQ</title>

    <!-- The version number asks the browser to load the latest stylesheet. -->
    <link rel="stylesheet" href="../assets/css/forum.css?v=2">
</head>
<body class="create-post-page">

<nav class="forum-navbar">
    <div class="forum-brand">
        <img src="../assets/images/EssayIQ AI Grading Logo.png"
             alt="EssayIQ Logo" class="forum-brand-logo">
    </div>

    <div class="forum-nav-links">
        <a href="../index.php">Home</a>
        <a href="index.php" class="active">Forum</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<main class="post-page-container">
    <a href="index.php" class="back-to-forum">← Back to Forum</a>

    <!-- These classes connect this page to its create-post styles in forum.css. -->
    <section class="write-reply-section create-post-card">
        <h1>Create a New Post</h1>
        <p>Ask a question or start a discussion with the community.</p>

        <?php if (!forum_user_id()): ?>
            <p>Please <a href="../auth/login.php">log in</a> to create a post.</p>
        <?php else: ?>

            <?php if ($error !== ''): ?>
                <p class="forum-message forum-error" role="alert">
                    <?= create_post_h($error) ?>
                </p>
            <?php endif; ?>

            <form method="post" action="create-post.php" class="create-post-form">
                <!-- Send the session security token for server-side verification. -->
                <input type="hidden" name="csrf_token"
                       value="<?= create_post_h(forum_csrf_token()) ?>">

                <label for="post-title">Title</label>
                <input
                    id="post-title"
                    name="title"
                    type="text"
                    minlength="5"
                    maxlength="200"
                    value="<?= create_post_h($title) ?>"
                    required
                >

                <label for="post-category">Category</label>
                <select id="post-category" name="category" required>
                    <option value="question"
                        <?= $category === 'question' ? 'selected' : '' ?>>
                        Question
                    </option>
                    <option value="discussion"
                        <?= $category === 'discussion' ? 'selected' : '' ?>>
                        Discussion
                    </option>
                </select>

                <label for="post-body">Post</label>
                <textarea
                    id="post-body"
                    name="body"
                    minlength="10"
                    maxlength="10000"
                    required
                ><?= create_post_h($body) ?></textarea>

                <button class="new-post-btn" type="submit">Publish Post</button>
                <a class="forum-cancel" href="index.php">Cancel</a>
            </form>
        <?php endif; ?>
    </section>
</main>

</body>
</html>