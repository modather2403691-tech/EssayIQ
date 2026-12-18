<?php
// Start the session only if another file has not started it.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}


/**
 * Connect to the EssayIQ database, create the forum tables if needed,
 * and return the open connection to the page that called this function.
 */
function forum_db(): mysqli
{
    // Let this file check query errors and show its own readable messages.
    mysqli_report(MYSQLI_REPORT_OFF);

    // Local XAMPP database connection settings.
    $db = new mysqli('localhost', 'root', '', 'essayiq');

    // Stop if PHP could not connect to the database.
    if ($db->connect_error) {
        throw new RuntimeException('Could not connect to the EssayIQ database.');
    }

    // Use UTF-8 for names and forum text.
    $db->set_charset('utf8mb4');

    // Create each forum table if it does not already exist.
    $tables = [
        // Stores the questions and discussions created by users.
        "CREATE TABLE IF NOT EXISTS forum_posts (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            category ENUM('question','discussion') NOT NULL,
            title VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_forum_posts_user (user_id),
            INDEX idx_forum_posts_created (created_at),
            CONSTRAINT fk_forum_posts_user
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Stores replies and links each reply to its post and author.
        "CREATE TABLE IF NOT EXISTS forum_replies (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            post_id INT NOT NULL,
            user_id INT NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_forum_replies_post (post_id),
            CONSTRAINT fk_forum_replies_post
                FOREIGN KEY (post_id) REFERENCES forum_posts(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_replies_user
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Stores likes on posts. The primary key prevents duplicate likes.
        "CREATE TABLE IF NOT EXISTS forum_post_likes (
            post_id INT NOT NULL,
            user_id INT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (post_id, user_id),
            CONSTRAINT fk_forum_post_likes_post
                FOREIGN KEY (post_id) REFERENCES forum_posts(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_post_likes_user
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Stores likes on replies. Its primary key also prevents duplicate likes.
        "CREATE TABLE IF NOT EXISTS forum_reply_likes (
            reply_id INT NOT NULL,
            user_id INT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (reply_id, user_id),
            CONSTRAINT fk_forum_reply_likes_reply
                FOREIGN KEY (reply_id) REFERENCES forum_replies(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_reply_likes_user
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS forum_notifications (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            recipient_user_id INT NOT NULL,
            actor_user_id INT NOT NULL,
            post_id INT NOT NULL,
            reply_id INT DEFAULT NULL,
            type ENUM('reply','post_like','reply_like') NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_forum_notifications_recipient (recipient_user_id, is_read, created_at),
            CONSTRAINT fk_forum_notifications_recipient
                FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_notifications_actor
                FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_notifications_post
                FOREIGN KEY (post_id) REFERENCES forum_posts(id) ON DELETE CASCADE,
            CONSTRAINT fk_forum_notifications_reply
                FOREIGN KEY (reply_id) REFERENCES forum_replies(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];

    // Run the table setup queries one by one.
    foreach ($tables as $sql) {
        if (!$db->query($sql)) {
            // Save the error before closing the database connection.
            $error = $db->error;
            $db->close();

            throw new RuntimeException('Could not prepare forum tables: ' . $error);
        }
    }

    return $db;
}


/**
 * Escape a value before displaying it in HTML.
 * This keeps user-submitted text from being treated as page code.
 */
function forum_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}


/**
 * Get the current user's ID from the session.
 * Return 0 if no user is signed in.
 */
function forum_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}


/**
 * Require the visitor to be signed in.
 * Send guests to login and return the user ID for signed-in users.
 */
function forum_require_user(): int
{
    $id = forum_user_id();

    if ($id < 1) {
        header('Location: ../auth/login.php');
        exit;
    }

    return $id;
}


/**
 * Create a random form security token and keep it in the session.
 */
function forum_csrf_token(): string
{
    if (empty($_SESSION['forum_csrf'])) {
        $_SESSION['forum_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['forum_csrf'];
}


/**
 * Compare the submitted form token with the token saved in the session.
 * Stop the request if the token is missing or does not match.
 */
function forum_check_csrf(): void
{
    $submitted = (string) ($_POST['csrf_token'] ?? '');
    $saved = (string) ($_SESSION['forum_csrf'] ?? '');

    if ($saved === '' || !hash_equals($saved, $submitted)) {
        http_response_code(403);
        exit('Invalid form token. Go back and try again.');
    }
}


/**
 * Return a user's name from a database row, or a fallback if it is missing.
 */
function forum_display_name(array $row): string
{
    return (string) ($row['name'] ?? 'Member');
}


/**
 * Create up to two initials for the user's avatar.
 */
function forum_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';

    // Take the first letter from the first two words in the name.
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    // Use M if the name is empty.
    return $initials !== '' ? $initials : 'M';
}


/**
 * Convert a saved date into a readable time such as "5 minutes ago".
 */
function forum_time_ago(string $date): string
{
    $time = strtotime($date);

    // Use a fallback if the date cannot be converted.
    if (!$time) {
        return 'recently';
    }

    // Calculate the number of seconds since the post or reply was created.
    $seconds = max(0, time() - $time);

    if ($seconds < 60) {
        return 'just now';
    }

    if ($seconds < 3600) {
        return floor($seconds / 60) . ' minutes ago';
    }

    if ($seconds < 86400) {
        return floor($seconds / 3600) . ' hours ago';
    }

    if ($seconds < 604800) {
        return floor($seconds / 86400) . ' days ago';
    }

    // Show the date for posts older than one week.
    return date('M j, Y', $time);
}


function forum_load_notifications(mysqli $db, int $userId): array
{
    if ($userId < 1) {
        return ['items' => [], 'unread' => 0];
    }

    $countStmt = $db->prepare('SELECT COUNT(*) AS total FROM forum_notifications WHERE recipient_user_id = ? AND is_read = 0');
    if (!$countStmt) {
        throw new RuntimeException('Could not load forum notifications.');
    }
    $countStmt->bind_param('i', $userId);
    $countStmt->execute();
    $unread = (int) $countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $stmt = $db->prepare(
        'SELECT n.id, n.type, n.post_id, n.reply_id, n.is_read, n.created_at, u.name AS actor_name
         FROM forum_notifications n
         INNER JOIN users u ON u.id = n.actor_user_id
         WHERE n.recipient_user_id = ?
         ORDER BY n.created_at DESC, n.id DESC LIMIT 8'
    );
    if (!$stmt) {
        throw new RuntimeException('Could not load forum notifications.');
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return ['items' => $items, 'unread' => $unread];
}