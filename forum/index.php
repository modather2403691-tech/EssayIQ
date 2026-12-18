<?php
// Load shared forum functions, including the database connection and security helpers.
require_once __DIR__ . '/_common.php';


/* ---------------------------------------------------------
   1. Prepare values used by the page
   --------------------------------------------------------- */

// Posts loaded from the database will be stored here.
$posts = [];

// Holds an error message if a database operation fails.
$error = '';


/* ---------------------------------------------------------
   2. Handle submitted forms
   --------------------------------------------------------- */

try {
    // Connect to the database and make sure the forum tables exist.
    $db = forum_db();

    // The like form uses POST, so handle it before loading the page.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Only signed-in users are allowed to like a post.
        $userId = forum_require_user();

        // Confirm that this form was submitted from this user's session.
        forum_check_csrf();

        // Read the hidden form value that tells us which action was requested.
        $action = $_POST['action'] ?? '';

        if ($action === 'like_post') {
            // Read the post ID and reject it if it is not a valid integer.
            $postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);

            if (!$postId) {
                throw new RuntimeException('Invalid post.');
            }

            // Check whether this user already has a like on this post.
            $stmt = $db->prepare(
                'SELECT post_id
                 FROM forum_post_likes
                 WHERE post_id = ? AND user_id = ?'
            );

            if (!$stmt) {
                throw new RuntimeException('Could not check the post like.');
            }

            // Both values are IDs, so bind them as integers.
            $stmt->bind_param('ii', $postId, $userId);
            $stmt->execute();

            // A matching row means this user has already liked the post.
            $alreadyLiked = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if ($alreadyLiked) {
                // If the like exists, clicking again removes it.
                $stmt = $db->prepare(
                    'DELETE FROM forum_post_likes
                     WHERE post_id = ? AND user_id = ?'
                );
            } else {
                // If there is no like yet, save one for this user and post.
                $stmt = $db->prepare(
                    'INSERT INTO forum_post_likes (post_id, user_id)
                     VALUES (?, ?)'
                );
            }

            if (!$stmt) {
                throw new RuntimeException('Could not update the post like.');
            }

            // Run the insert or delete query using the selected post and user IDs.
            $stmt->bind_param('ii', $postId, $userId);
            $stmt->execute();
            $stmt->close();
            if (!$alreadyLiked) {
                $notify = $db->prepare(
                    "INSERT INTO forum_notifications (recipient_user_id, actor_user_id, post_id, type)
                     SELECT p.user_id, ?, p.id, 'post_like'
                     FROM forum_posts p WHERE p.id = ? AND p.user_id <> ?"
                );
                if (!$notify) {
                    throw new RuntimeException('Could not create a post notification.');
                }
                $notify->bind_param('iii', $userId, $postId, $userId);
                $notify->execute();
                $notify->close();
            }
            $db->close();

            // Redirect after POST so refreshing does not repeat the like action.
            header('Location: index.php');
            exit;
        }
    }


    /* ---------------------------------------------------------
       3. Load posts and their related information
       --------------------------------------------------------- */

    // Get the signed-in user's ID. Visitors have ID 0.
    // The query uses it to show whether the user liked each post.
    $currentUserId = forum_user_id();

    // Load each post with its author, reply count, like count, and like status.
    $stmt = $db->prepare(
        "SELECT
            p.id,
            p.user_id AS author_id,
            p.category,
            p.title,
            p.body,
            p.created_at,
            u.name AS author_name,
            u.role AS author_role,
            (SELECT COUNT(*)
             FROM forum_replies r
             WHERE r.post_id = p.id) AS reply_count,
            (SELECT COUNT(*)
             FROM forum_post_likes l
             WHERE l.post_id = p.id) AS like_count,
            EXISTS(
                SELECT 1
                FROM forum_post_likes mylike
                WHERE mylike.post_id = p.id
                  AND mylike.user_id = ?
            ) AS is_liked
         FROM forum_posts p
         INNER JOIN users u ON u.id = p.user_id
         ORDER BY p.created_at DESC"
    );

    if (!$stmt) {
        throw new RuntimeException('Could not load forum posts.');
    }

    // Replace the SQL question mark with the current user's ID.
    $stmt->bind_param('i', $currentUserId);
    $stmt->execute();

    // Fetch all matching rows as an array, using column names as array keys.
    $posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $forumNotifications = forum_load_notifications($db, $currentUserId);

    // Close the query and database connection after loading the data.
    $stmt->close();
    $db->close();

} catch (Throwable $e) {
    // Save the error so the page can display a readable message.
    $error = $e->getMessage();

    // If an error happened before the normal close, close the connection here.
    if (isset($db) && $db instanceof mysqli) {
        $db->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Use UTF-8 so names and post text display correctly. -->
    <meta charset="UTF-8">

    <!-- Make the page fit phone, tablet, and desktop screens. -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>EssayIQ - Forum</title>

    <!-- Load the shared forum styles. -->
    <link rel="stylesheet" href="../assets/css/forum.css">
</head>
<body>

<!-- Main navigation links for the forum pages. -->
<?php require __DIR__ . '/_navbar.php'; ?>

<main class="forum-container">

    <!-- Page title and link to the separate post creation page. -->
    <section class="forum-header">
        <div>
            <h1>Discussion <span>Forum</span></h1>
            <p>Ask questions, share ideas, and improve your writing together.</p>
        </div>

        <!-- create-post.php displays and saves the new post form. -->
        <a class="new-post-btn" href="create-post.php">+ New Post</a>
    </section>

    <!-- Display an error message if loading or updating the forum failed. -->
    <?php if ($error !== ''): ?>
        <p class="forum-message forum-error" role="alert">
            <?= forum_h($error) ?>
        </p>
    <?php endif; ?>

    <!-- forum.js uses these controls to search and filter the posts below. -->
    <section class="forum-tools">
        <input type="text" id="searchPosts" placeholder="Search discussions...">

        <select id="postFilter">
            <option value="all">All Posts</option>
            <option value="question">Questions</option>
            <option value="discussion">Discussions</option>
        </select>
    </section>


    <!-- Show an empty-state message or the posts returned by the database. -->
    <section class="posts-list" id="postsList">
        <?php if (!$posts): ?>
            <article class="forum-post">
                <h2>No discussions yet</h2>
                <p>Be the first to start a discussion.</p>
            </article>
        <?php else: ?>

            <!-- Loop through the posts so each one gets its own card. -->
            <?php foreach ($posts as $post): ?>

                <!-- forum.js reads data-type to filter posts by category. -->
                <article class="forum-post" data-type="<?= forum_h($post['category']) ?>">

                    <!-- Show the author's initials, name, role, and post time. -->
                    <div class="post-user">
                        <div class="avatar student-avatar">
                            <?= forum_h(forum_initials($post['author_name'])) ?>
                        </div>

                        <div>
                            <strong><?= forum_h($post['author_name']) ?></strong>
                            <span>
                                <?= forum_h(ucfirst($post['author_role'])) ?>
                                · <?= forum_h(forum_time_ago($post['created_at'])) ?>
                            </span>
                        </div>
                    </div>

                    <!-- Show the post category, title, and content. -->
                    <div class="post-content">
                        <div class="post-top">
                            <!-- Add the discussion style when this post is a discussion. -->
                            <span class="post-category <?= $post['category'] === 'discussion' ? 'discussion' : '' ?>">
                                <?= forum_h(ucfirst($post['category'])) ?>
                            </span>
                        </div>

                        <!-- Escape database text before placing it in the page. -->
                        <h2><?= forum_h($post['title']) ?></h2>
                        <p><?= nl2br(forum_h($post['body'])) ?></p>
                    </div>

                    <!-- Show the replies link and the like control for this post. -->
                    <div class="post-footer">

                        <!-- Pass the post ID so post.php knows which discussion to open. -->
                        <a class="post-action"
                           href="post.php?id=<?= (int) $post['id'] ?>">
                            💬 <?= (int) $post['reply_count'] ?> replies
                        </a>

                        <?php if (forum_user_id()): ?>
                            <!-- Signed-in users can add or remove their like. -->
                            <form method="post" action="index.php" class="inline-form">

                                <!-- Send the session security token with the form. -->
                                <input type="hidden" name="csrf_token"
                                       value="<?= forum_h(forum_csrf_token()) ?>">

                                <!-- Tell the PHP handler that this form is for liking a post. -->
                                <input type="hidden" name="action" value="like_post">

                                <!-- Tell the PHP handler which post received the click. -->
                                <input type="hidden" name="post_id"
                                       value="<?= (int) $post['id'] ?>">

                                <!-- Show a filled heart if this user already liked the post. -->
                                <button class="like-btn <?= $post['is_liked'] ? 'liked' : '' ?>"
                                        type="submit">
                                    <?= $post['is_liked'] ? '♥' : '♡' ?>
                                    <span><?= (int) $post['like_count'] ?></span> likes
                                </button>
                            </form>
                        <?php else: ?>
                            <!-- Visitors can see how many likes a post has but cannot like it. -->
                            <span class="post-action">
                                ♡ <?= (int) $post['like_count'] ?> likes
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if (forum_user_id() === (int) $post['author_id']): ?>
                        <div class="post-owner-actions">
                            <a href="edit-post.php?id=<?= (int) $post['id'] ?>">Edit post</a>
                            <form method="post" action="delete-post.php" onsubmit="return confirm('Delete this post and its replies?');">
                                <input type="hidden" name="csrf_token" value="<?= forum_h(forum_csrf_token()) ?>">
                                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                                <button type="submit">Delete</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</main>

<!-- Load the JavaScript for searching and filtering forum posts. -->
<script src="../assets/js/forum.js?v=2"></script>
</body>
</html>