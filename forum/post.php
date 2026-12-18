<?php
// Load shared forum functions for the database, login checks, and safe output.
require_once __DIR__ . '/_common.php';


/* ---------------------------------------------------------
   1. Prepare the post data
   --------------------------------------------------------- */

// Read the discussion ID from the URL, for example post.php?id=3.
// Use 0 if the ID is missing or invalid.
$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;

// These variables will hold the post, its replies, and any error message.
$post = null;
$replies = [];
$error = '';

try {
    // Connect to the database and make sure forum tables are ready.
    $db = forum_db();


    /* ---------------------------------------------------------
       2. Handle submitted forms
       --------------------------------------------------------- */

    // Forms that add replies or likes send their data using POST.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Only signed-in users can reply or like posts.
        $userId = forum_require_user();

        // Confirm the form was submitted from this user's session.
        forum_check_csrf();

        // The hidden action field tells the page which form was submitted.
        $action = $_POST['action'] ?? '';

        if ($action === 'add_reply') {
            // Read the reply text and remove spaces around it.
            $body = trim($_POST['body'] ?? '');

            // Validate the reply length on the server before saving it.
            if (mb_strlen($body) < 2 || mb_strlen($body) > 5000) {
                $error = 'Your reply must be between 2 and 5,000 characters.';
            } else {
                $ownerStmt = $db->prepare('SELECT user_id FROM forum_posts WHERE id = ? LIMIT 1');
                $ownerStmt->bind_param('i', $postId);
                $ownerStmt->execute();
                $postOwner = $ownerStmt->get_result()->fetch_assoc();
                $ownerStmt->close();
                if (!$postOwner) {
                    throw new RuntimeException('This discussion was not found.');
                }

                // Insert the reply only if its discussion still exists.
                $stmt = $db->prepare(
                    'INSERT INTO forum_replies (post_id, user_id, body)
                     SELECT ?, ?, ?
                     WHERE EXISTS (SELECT 1 FROM forum_posts WHERE id = ?)'
                );

                if (!$stmt) {
                    throw new RuntimeException('Could not prepare your reply.');
                }

                // i = integer, i = integer, s = string, i = integer.
                // These values fill the question marks in the SQL query.
                $stmt->bind_param('iisi', $postId, $userId, $body, $postId);
                $stmt->execute();

                // If no row was inserted, the requested discussion was not found.
                if ($stmt->affected_rows < 1) {
                    throw new RuntimeException('This discussion was not found.');
                }
                $replyId = (int) $stmt->insert_id;

                $stmt->close();
                if ((int) $postOwner['user_id'] !== $userId) {
                    $notify = $db->prepare(
                        "INSERT INTO forum_notifications (recipient_user_id, actor_user_id, post_id, reply_id, type)
                         VALUES (?, ?, ?, ?, 'reply')"
                    );
                    $notify->bind_param('iiii', $postOwner['user_id'], $userId, $postId, $replyId);
                    $notify->execute();
                    $notify->close();
                }
                $db->close();

                // Return to the replies section after saving the reply.
                header('Location: post.php?id=' . $postId . '#replies');
                exit;
            }

        } elseif ($action === 'like_post') {
            // Check whether this user has already liked the discussion.
            $stmt = $db->prepare(
                'SELECT post_id FROM forum_post_likes
                 WHERE post_id = ? AND user_id = ?'
            );

            $stmt->bind_param('ii', $postId, $userId);
            $stmt->execute();

            // A matching row means the user already liked this post.
            $liked = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if ($liked) {
                // Remove the existing like when the user clicks again.
                $stmt = $db->prepare(
                    'DELETE FROM forum_post_likes
                     WHERE post_id = ? AND user_id = ?'
                );
            } else {
                // Save a new like when the user has not liked the post yet.
                $stmt = $db->prepare(
                    'INSERT INTO forum_post_likes (post_id, user_id)
                     VALUES (?, ?)'
                );
            }

            // Pass the post ID and user ID to the selected query.
            $stmt->bind_param('ii', $postId, $userId);
            $stmt->execute();
            $stmt->close();
            if (!$liked) {
                $notify = $db->prepare(
                    "INSERT INTO forum_notifications (recipient_user_id, actor_user_id, post_id, type)
                     SELECT p.user_id, ?, p.id, 'post_like'
                     FROM forum_posts p WHERE p.id = ? AND p.user_id <> ?"
                );
                $notify->bind_param('iii', $userId, $postId, $userId);
                $notify->execute();
                $notify->close();
            }
            $db->close();

            // Redirect after POST so refreshing will not repeat the action.
            header('Location: post.php?id=' . $postId);
            exit;

        } elseif ($action === 'like_reply') {
            // Read and validate the reply ID sent by the like form.
            $replyId = filter_input(INPUT_POST, 'reply_id', FILTER_VALIDATE_INT);

            if (!$replyId) {
                throw new RuntimeException('Invalid reply.');
            }

            // Check whether this user already liked this reply.
            $stmt = $db->prepare(
                'SELECT reply_id FROM forum_reply_likes
                 WHERE reply_id = ? AND user_id = ?'
            );

            $stmt->bind_param('ii', $replyId, $userId);
            $stmt->execute();

            // A matching row means the reply already has this user's like.
            $liked = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if ($liked) {
                // Remove the like, but only if the reply belongs to this discussion.
                $stmt = $db->prepare(
                    'DELETE l FROM forum_reply_likes l
                     INNER JOIN forum_replies r ON r.id = l.reply_id
                     WHERE l.reply_id = ? AND l.user_id = ? AND r.post_id = ?'
                );
            } else {
                // Add the like only when the reply belongs to this discussion.
                $stmt = $db->prepare(
                    'INSERT INTO forum_reply_likes (reply_id, user_id)
                     SELECT r.id, ?
                     FROM forum_replies r
                     WHERE r.id = ? AND r.post_id = ?'
                );
            }

            if ($liked) {
                // For DELETE, the values match reply ID, user ID, and post ID.
                $stmt->bind_param('iii', $replyId, $userId, $postId);
            } else {
                // For INSERT, the values match user ID, reply ID, and post ID.
                $stmt->bind_param('iii', $userId, $replyId, $postId);
            }

            $stmt->execute();
            $stmt->close();
            if (!$liked) {
                $notify = $db->prepare(
                    "INSERT INTO forum_notifications (recipient_user_id, actor_user_id, post_id, reply_id, type)
                     SELECT r.user_id, ?, r.post_id, r.id, 'reply_like'
                     FROM forum_replies r WHERE r.id = ? AND r.post_id = ? AND r.user_id <> ?"
                );
                $notify->bind_param('iiii', $userId, $replyId, $postId, $userId);
                $notify->execute();
                $notify->close();
            }
            $db->close();

            // Return to the replies section after liking or unliking a reply.
            header('Location: post.php?id=' . $postId . '#replies');
            exit;
        }
    }


    /* ---------------------------------------------------------
       3. Load the discussion and its replies
       --------------------------------------------------------- */

    // Get the signed-in user's ID. Visitors have ID 0.
    // The queries use it to show the correct like status.
    $userId = forum_user_id();

    // Load the requested discussion with its author and counts.
    // EXISTS checks whether this user has liked the post.
    $stmt = $db->prepare(
        "SELECT
            p.id, p.user_id AS author_id, p.category, p.title, p.body, p.created_at,
            u.name AS author_name, u.role AS author_role,
            (SELECT COUNT(*) FROM forum_replies r
             WHERE r.post_id = p.id) AS reply_count,
            (SELECT COUNT(*) FROM forum_post_likes l
             WHERE l.post_id = p.id) AS like_count,
            EXISTS(
                SELECT 1 FROM forum_post_likes ml
                WHERE ml.post_id = p.id AND ml.user_id = ?
            ) AS is_liked
         FROM forum_posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = ?
         LIMIT 1"
    );

    // Pass the current user ID and the post ID from the URL.
    $stmt->bind_param('ii', $userId, $postId);
    $stmt->execute();

    // Fetch one post row. It will be empty if that post ID does not exist.
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Only load replies if the discussion was found.
    if ($post) {
        // Load replies with author details, like counts, and this user's like status.
        $stmt = $db->prepare(
            "SELECT
                r.id, r.body, r.created_at,
                u.name AS author_name, u.role AS author_role,
                (SELECT COUNT(*) FROM forum_reply_likes l
                 WHERE l.reply_id = r.id) AS like_count,
                EXISTS(
                    SELECT 1 FROM forum_reply_likes ml
                    WHERE ml.reply_id = r.id AND ml.user_id = ?
                ) AS is_liked
             FROM forum_replies r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.post_id = ?
             ORDER BY r.created_at ASC"
        );

        // Filter replies to this discussion and calculate likes for this user.
        $stmt->bind_param('ii', $userId, $postId);
        $stmt->execute();

        // Fetch all replies as an array, in the order they were created.
        $replies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    $forumNotifications = forum_load_notifications($db, $userId);

    // Close the connection after all required data has been loaded.
    $db->close();

} catch (Throwable $e) {
    // Keep the error so it can be displayed safely on the page.
    $error = $e->getMessage();

    // Close the connection if an error happened before the normal close.
    if (isset($db) && $db instanceof mysqli) {
        $db->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- UTF-8 supports names and discussion text in different languages. -->
    <meta charset="UTF-8">

    <!-- Make the page layout adapt to phones, tablets, and desktop screens. -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Use the post title in the browser tab when a post exists. -->
    <title><?= $post ? forum_h($post['title']) : 'Discussion' ?> | EssayIQ</title>

    <!-- Reuse the styles shared by the forum pages. -->
    <link rel="stylesheet" href="../assets/css/forum.css">
</head>
<body>

<!-- Main site navigation. -->
<?php require __DIR__ . '/_navbar.php'; ?>

<main class="post-page-container">
    <!-- Return to the complete list of forum discussions. -->
    <a href="index.php" class="back-to-forum">← Back to Forum</a>

    <!-- Show a reply validation or database error, if there is one. -->
    <?php if ($error !== ''): ?>
        <p class="forum-message forum-error" role="alert">
            <?= forum_h($error) ?>
        </p>
    <?php endif; ?>

    <?php if (!$post): ?>
        <!-- This message appears if the URL's post ID does not match a database post. -->
        <section class="discussion-card">
            <h1>Discussion unavailable</h1>
            <p>Discussion not found. Open a post from the forum list.</p>
        </section>
    <?php else: ?>

        <!-- Display the selected discussion and its author. -->
        <article class="discussion-card">
            <div class="post-user">
                <!-- Create the author's avatar from their initials. -->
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

            <!-- Display the category, title, and body of the discussion. -->
            <div class="discussion-category">
                <?= forum_h(ucfirst($post['category'])) ?>
            </div>

            <h1><?= forum_h($post['title']) ?></h1>

            <!-- Escape the text before display, then preserve its line breaks. -->
            <p class="discussion-text"><?= nl2br(forum_h($post['body'])) ?></p>

            <div class="discussion-actions">
                <?php if (forum_user_id()): ?>
                    <!-- Signed-in users can toggle their like for this post. -->
                    <form method="post" action="post.php?id=<?= (int) $postId ?>"
                          class="inline-form">
                        <input type="hidden" name="csrf_token"
                               value="<?= forum_h(forum_csrf_token()) ?>">
                        <input type="hidden" name="action" value="like_post">

                        <!-- The icon and class reflect whether the user already liked it. -->
                        <button class="discussion-like-btn <?= $post['is_liked'] ? 'liked' : '' ?>"
                                type="submit">
                            <?= $post['is_liked'] ? '♥' : '♡' ?>
                            <span><?= (int) $post['like_count'] ?></span> likes
                        </button>
                    </form>
                <?php else: ?>
                    <!-- Visitors see the like count but cannot submit a like. -->
                    <span>♡ <?= (int) $post['like_count'] ?> likes</span>
                <?php endif; ?>

                <!-- This count comes from the discussion database query. -->
                <span>💬 <?= (int) $post['reply_count'] ?> replies</span>
            </div>
            <?php if (forum_user_id() === (int) $post['author_id']): ?>
                <div class="post-owner-actions">
                    <a href="edit-post.php?id=<?= (int) $postId ?>">Edit post</a>
                    <form method="post" action="delete-post.php" onsubmit="return confirm('Delete this post and its replies?');">
                        <input type="hidden" name="csrf_token" value="<?= forum_h(forum_csrf_token()) ?>">
                        <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
                        <button type="submit">Delete</button>
                    </form>
                </div>
            <?php endif; ?>
        </article>


        <!-- Show all replies belonging to this discussion. -->
        <section class="replies-section" id="replies">
            <div class="replies-header">
                <h2><?= count($replies) ?> Replies</h2>
                <span><?= forum_h(ucfirst($post['category'])) ?></span>
            </div>

            <?php if (!$replies): ?>
                <!-- Empty state shown before anyone replies. -->
                <article class="reply-card">
                    <p>No replies yet. Start the discussion below.</p>
                </article>
            <?php else: ?>

                <!-- Render each reply as its own card. -->
                <?php foreach ($replies as $reply): ?>
                    <!-- Instructor replies receive an extra class for their styling. -->
                    <article class="reply-card <?= $reply['author_role'] === 'instructor' ? 'instructor-reply' : '' ?>">
                        <div class="reply-user">
                            <!-- Instructors use a graduation icon; other users use initials. -->
                            <div class="avatar <?= $reply['author_role'] === 'instructor' ? 'instructor-avatar' : 'student-avatar' ?>">
                                <?= $reply['author_role'] === 'instructor'
                                    ? '🎓'
                                    : forum_h(forum_initials($reply['author_name'])) ?>
                            </div>

                            <div>
                                <strong><?= forum_h($reply['author_name']) ?></strong>
                                <span class="<?= $reply['author_role'] === 'instructor' ? 'instructor-label' : '' ?>">
                                    <?= forum_h(ucfirst($reply['author_role'])) ?>
                                    · <?= forum_h(forum_time_ago($reply['created_at'])) ?>
                                </span>
                            </div>
                        </div>

                        <!-- Escape reply text and preserve new lines. -->
                        <p><?= nl2br(forum_h($reply['body'])) ?></p>

                        <?php if (forum_user_id()): ?>
                            <!-- This form sends the selected reply ID to the like handler. -->
                            <form method="post"
                                  action="post.php?id=<?= (int) $postId ?>#replies"
                                  class="inline-form reply-like-form">
                                <input type="hidden" name="csrf_token"
                                       value="<?= forum_h(forum_csrf_token()) ?>">
                                <input type="hidden" name="action" value="like_reply">
                                <input type="hidden" name="reply_id"
                                       value="<?= (int) $reply['id'] ?>">

                                <!-- Show a filled heart if the current user liked the reply. -->
                                <button class="reply-like-btn <?= $reply['is_liked'] ? 'liked' : '' ?>"
                                        type="submit">
                                    <?= $reply['is_liked'] ? '♥' : '♡' ?>
                                    <span><?= (int) $reply['like_count'] ?></span>
                                </button>
                            </form>
                        <?php else: ?>
                            <!-- Visitors can see the count but cannot like the reply. -->
                            <span class="reply-like-btn">
                                ♡ <?= (int) $reply['like_count'] ?>
                            </span>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>


        <!-- Signed-in users can add a reply to the current discussion. -->
        <section class="write-reply-section">
            <h2>Join the Discussion</h2>
            <p>Share your answer or help another student.</p>

            <?php if (forum_user_id()): ?>
                <form method="post" action="post.php?id=<?= (int) $postId ?>#replies">
                    <!-- Include the security token so PHP can validate this form. -->
                    <input type="hidden" name="csrf_token"
                           value="<?= forum_h(forum_csrf_token()) ?>">

                    <!-- This value tells the PHP handler to save a reply. -->
                    <input type="hidden" name="action" value="add_reply">

                    <!-- HTML length limits help users; PHP checks the limits again on submit. -->
                    <textarea
                        id="replyInput"
                        name="body"
                        minlength="2"
                        maxlength="5000"
                        placeholder="Write your reply..."
                        required
                    ></textarea>

                    <div class="reply-form-footer">
                        <!-- forum.js can use this element to show reply-related feedback. -->
                        <span id="replyMessage"></span>

                        <button class="submit-reply-btn" type="submit">
                            Post Reply
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <!-- Visitors must sign in before they can add a reply. -->
                <p>Please <a href="../auth/login.php">log in</a> to reply.</p>
            <?php endif; ?>
        </section>

    <?php endif; ?>
</main>

<!-- Load the shared forum JavaScript. -->
<script src="../assets/js/forum.js?v=2"></script>
</body>
</html>