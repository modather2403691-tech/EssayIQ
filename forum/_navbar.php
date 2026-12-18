<?php
$forumNotifications = $forumNotifications ?? ['items' => [], 'unread' => 0];
$forumRole = (string) ($_SESSION['user_role'] ?? '');
$forumRole = in_array($forumRole, ['student', 'instructor', 'admin'], true) ? $forumRole : '';
?>
<nav class="forum-navbar<?= $forumRole === 'instructor' ? ' forum-navbar-instructor' : '' ?>" aria-label="Forum navigation">
    <a class="forum-brand" href="index.php" aria-label="EssayIQ forum home">
        <img src="../assets/images/EssayIQ AI Grading Logo.png" alt="EssayIQ" class="forum-brand-logo">
    </a>
        <details class="forum-menu">
            <summary aria-label="Open forum menu"><span aria-hidden="true">&#9776;</span><span class="forum-menu-label">Menu</span></summary>
            <div class="forum-nav-links">
        <?php if ($forumRole !== ''): ?>
            <a href="../<?= forum_h($forumRole) ?>/dashboard.php">Dashboard</a>
        <?php endif; ?>
        <?php if ($forumRole === 'instructor'): ?>
            <a href="../instructor/courses.php">Courses</a>
            <a href="../instructor/create-assignment.php">Assignments</a>
            <a href="../instructor/submissions.php">Submissions</a>
            <a href="../instructor/analytics.php">Analytics</a>
            <a href="../instructor/grading-criteria.php">Grading Criteria</a>
            <a href="../instructor/profile.php">Profile</a>
        <?php endif; ?>
        <a href="index.php" class="active">Forum</a>
        <?php if (forum_user_id()): ?>
            <details class="forum-notifications">
                <summary aria-label="Notifications, <?= (int) $forumNotifications['unread'] ?> unread">
                    <span aria-hidden="true">&#128276;</span> Notifications
                    <?php if ($forumNotifications['unread'] > 0): ?>
                        <span class="notification-count"><?= (int) $forumNotifications['unread'] ?></span>
                    <?php endif; ?>
                </summary>
                <div class="notification-panel">
                    <div class="notification-panel-heading">
                        <strong>Notifications</strong>
                        <?php if ($forumNotifications['unread'] > 0): ?>
                            <form method="post" action="notifications.php">
                                <input type="hidden" name="csrf_token" value="<?= forum_h(forum_csrf_token()) ?>">
                                <input type="hidden" name="action" value="mark_all">
                                <button type="submit">Mark all read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if (!$forumNotifications['items']): ?>
                        <p class="notification-empty">You’re all caught up.</p>
                    <?php else: ?>
                        <div class="notification-list">
                            <?php foreach ($forumNotifications['items'] as $notification): ?>
                                <?php
                                $eventText = match ($notification['type']) {
                                    'reply' => 'replied to your post',
                                    'reply_like' => 'liked your reply',
                                    default => 'liked your post',
                                };
                                ?>
                                <form method="post" action="notifications.php" class="notification-form">
                                    <input type="hidden" name="csrf_token" value="<?= forum_h(forum_csrf_token()) ?>">
                                    <input type="hidden" name="action" value="open">
                                    <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                    <button type="submit" class="notification-item<?= $notification['is_read'] ? '' : ' unread' ?>">
                                        <span class="notification-dot" aria-hidden="true"></span>
                                        <span class="notification-copy"><strong><?= forum_h($notification['actor_name']) ?> <?= forum_h($eventText) ?></strong><small><?= forum_h(forum_time_ago($notification['created_at'])) ?></small></span>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
            <a href="../auth/logout.php">Logout</a>
        <?php else: ?>
            <a href="../auth/login.php">Login</a>
        <?php endif; ?>
            </div>
        </details>
</nav>