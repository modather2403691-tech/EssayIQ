<?php
// Get the current page's filename to highlight its link in the navbar.
$current_page = basename($_SERVER['PHP_SELF']);

// Check if the current page is inside the forum folder.
$is_forum_page = strpos($_SERVER['PHP_SELF'], '/forum/') !== false;
?>

<nav class="navbar">
    <div class="brand">
        <a href="../index.php" class="brand-link">
            <img
                src="../assets/images/EssayIQ AI Grading Logo.png"
                alt="EssayIQ Logo"
                class="brand-logo"
            >
        </a>
    </div>

    <div class="nav-links">
        <a href="dashboard.php"
           class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            Dashboard
        </a>

        <a href="courses.php"
           class="<?php echo $current_page === 'courses.php' ? 'active' : ''; ?>">
            Courses
        </a>

        <a href="create-assignment.php"
           class="<?php echo $current_page === 'create-assignment.php' ? 'active' : ''; ?>">
            Assignments
        </a>

        <a href="submissions.php"
           class="<?php echo $current_page === 'submissions.php' ? 'active' : ''; ?>">
            Submissions
        </a>

        <a href="analytics.php"
           class="<?php echo $current_page === 'analytics.php' ? 'active' : ''; ?>">
            Analytics
        </a>

        <a href="../forum/index.php"
           class="<?php echo $is_forum_page ? 'active' : ''; ?>">
            Forum
        </a>

        <a href="grading-criteria.php"
           class="<?php echo $current_page === 'grading-criteria.php' ? 'active' : ''; ?>">
            Grading Criteria
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>
    </div>
</nav>