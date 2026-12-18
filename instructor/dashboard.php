
<?php
session_start();

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_role']) ||
    $_SESSION['user_role'] !== 'instructor'
) {
    header("Location: ../auth/login.php");
    exit;
}

require_once __DIR__ . "/../includes/database.php";

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$instructorId = (int) $_SESSION['user_id'];
$name = $_SESSION['user_name'] ?? 'Instructor';
$email = $_SESSION['user_email'] ?? 'Not available';

$assignmentCount = 0;
$submissionCount = 0;
$pendingReviews = 0;
$courseCount = 0;

$courses = [];
$recentAssignments = [];

// Total assignments
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM assignments
     WHERE instructor_id = ?"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $assignmentCount = (int) $row['total'];

    $stmt->close();
}

// Total submissions
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM submissions s
     INNER JOIN assignments a
     ON s.assignment_id = a.id
     WHERE a.instructor_id = ?"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $submissionCount = (int) $row['total'];

    $stmt->close();
}

// Pending reviews
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM submissions s
     INNER JOIN assignments a
     ON s.assignment_id = a.id
     WHERE a.instructor_id = ?
     AND s.status = 'Pending'"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $pendingReviews = (int) $row['total'];

    $stmt->close();
}

// Total courses
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM courses
     WHERE instructor_id = ?"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $courseCount = (int) $row['total'];

    $stmt->close();
}

// Get instructor's courses
$stmt = $conn->prepare(
    "SELECT id, course_name, course_code, description
     FROM courses
     WHERE instructor_id = ?
     ORDER BY created_at DESC
     LIMIT 5"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $courses[] = $row;
    }

    $stmt->close();
}

// Get recent assignments with their course names
$stmt = $conn->prepare(
    "SELECT
        a.id,
        a.title,
        a.due_date,
        a.created_at,
        c.course_name
     FROM assignments a
     LEFT JOIN courses c ON a.course_id = c.id
     WHERE a.instructor_id = ?
     ORDER BY a.created_at DESC
     LIMIT 5"
);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recentAssignments[] = $row;
    }

    $stmt->close();
}

$conn->close();

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>EssayIQ | Dashboard</title>

    <link rel="stylesheet" href="../assets/css/instructor.css">
    <link rel="stylesheet" href="../assets/css/forum-entry.css">

    <style>
        .dashboard-sections {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            margin-top: 28px;
        }

        .dashboard-section {
            min-width: 0;
            padding: 24px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            backdrop-filter: blur(14px);
        }

        .dashboard-section h2 {
            margin-bottom: 20px;
        }

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 20px;
        }

        .section-heading h2 {
            margin: 0;
        }

        .section-link {
            color: var(--cyan);
            text-decoration: none;
            font-size: .9rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .section-link:hover {
            text-decoration: underline;
        }

        .dashboard-item {
            padding: 16px 0;
            border-bottom: 1px solid var(--glass-border);
        }

        .dashboard-item:first-child {
            padding-top: 0;
        }

        .dashboard-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .dashboard-item h3 {
            margin: 0 0 7px;
            font-size: 1rem;
        }

        .dashboard-item h3 a {
            color: var(--text);
            text-decoration: none;
        }

        .dashboard-item h3 a:hover {
            color: var(--cyan);
        }

        .dashboard-item p {
            margin: 5px 0 0;
            color: var(--muted);
            font-size: .9rem;
            line-height: 1.6;
        }

        .item-code {
            display: inline-block;
            margin-top: 5px;
            padding: 4px 9px;
            border-radius: 20px;
            background: rgba(34, 211, 238, .1);
            color: var(--cyan);
            font-size: .78rem;
        }

        .empty-state {
            padding: 20px 0;
            color: var(--muted);
            line-height: 1.7;
        }

        .empty-state a {
            color: var(--cyan);
            text-decoration: none;
            font-weight: 600;
        }

        .dashboard-quick-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 24px;
        }

        .dashboard-quick-actions .action {
            flex: 1;
            min-width: 180px;
        }

        @media (max-width: 850px) {
            .dashboard-sections {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .dashboard-section {
                padding: 18px;
            }

            .section-heading {
                align-items: flex-start;
            }

            .dashboard-quick-actions {
                flex-direction: column;
            }
        }
    </style>

</head>

<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="main-content">

    <header class="topbar">

        <button class="menu" id="menuButton" type="button"
                aria-label="Toggle sidebar" aria-expanded="false">
            ☰
        </button>

        <a href="../index.php" class="topbar-logo" aria-label="EssayIQ home">

            <svg class="logo-icon" viewBox="0 0 32 32"
                 fill="none" aria-hidden="true">

                <rect x="2" y="2" width="28" height="28" rx="9"
                      fill="url(#lg)"/>

                <path d="M10 11h12M10 16h8M10 21h5"
                      stroke="#fff" stroke-width="2"
                      stroke-linecap="round"/>

                <circle cx="23" cy="21" r="3" fill="#fff"/>

                <defs>
                    <linearGradient id="lg" x1="0" y1="0" x2="32" y2="32">
                        <stop stop-color="#22d3ee"/>
                        <stop offset="1" stop-color="#8b5cf6"/>
                    </linearGradient>
                </defs>

            </svg>

            <span class="logo-name">Essay<b>IQ</b></span>

        </a>

        <div class="account-menu">

            <button type="button" class="account-button"
                    id="accountButton" aria-expanded="false">

                <span class="account-avatar">
                    <?= e(strtoupper(substr($name, 0, 1))) ?>
                </span>

                <span class="account-name">
                    <?= e($name) ?>
                </span>

                <span class="account-arrow">⌄</span>

            </button>

            <div class="account-dropdown" id="accountDropdown">

                <h3>My Account</h3>

                <div class="account-detail">
                    <span>Name</span>
                    <strong><?= e($name) ?></strong>
                </div>

                <div class="account-detail">
                    <span>Email</span>
                    <strong><?= e($email) ?></strong>
                </div>

                <div class="account-detail">
                    <span>Role</span>
                    <strong>Instructor</strong>
                </div>

                <a href="../auth/logout.php" class="account-logout">
                    Logout
                </a>

            </div>

        </div>

    </header>

    <section class="content">

        <div class="welcome" id="welcomeMessage">

            <h2>Welcome back, <?= e($name) ?>!</h2>

        </div>

        <!-- Dashboard Statistics -->

        <div class="stats-grid">

            <a href="assignments.php" class="stat-card assignment-link">

                <span class="stat-icon">📝</span>

                <h3>Total Assignments</h3>

                <div class="number">
                    <?= $assignmentCount ?>
                </div>

            </a>

            <a href="submissions.php" class="stat-card assignment-link">

                <span class="stat-icon">📄</span>

                <h3>Total Submissions</h3>

                <div class="number">
                    <?= $submissionCount ?>
                </div>

            </a>

            <a href="courses.php" class="stat-card assignment-link">

                <span class="stat-icon">📚</span>

                <h3>Courses</h3>

                <div class="number">
                    <?= $courseCount ?>
                </div>

            </a>

            <a href="submissions.php" class="stat-card assignment-link">

                <span class="stat-icon">✓</span>

                <h3>Pending Reviews</h3>

                <div class="number">
                    <?= $pendingReviews ?>
                </div>

            </a>

        </div>

        <!-- Quick Actions -->

        <section class="panel" style="margin-top: 28px;">

            <h2>Quick Actions</h2>

            <div class="dashboard-quick-actions">

                <a href="create-course.php" class="action">
                    + Create a New Course
                </a>

                <a href="courses.php" class="action">
                    View My Courses →
                </a>

                <a href="create-assignment.php" class="action">
                    + Create a New Assignment
                </a>

                <a href="assignments.php" class="action">
                    View My Assignments →
                </a>

                <a href="submissions.php" class="action">
                    View Submissions →
                </a>

                <a href="../forum/index.php" class="forum-entry-3d">
                    <span class="forum-entry-icon" aria-hidden="true">&#128172;</span>
                    <span><strong>EssayIQ Community Forum</strong><small>Connect with students and instructors.</small></span>
                    <span class="forum-entry-arrow" aria-hidden="true">&#8594;</span>
                </a>

            </div>

        </section>

        <!-- Courses and Recent Assignments -->

        <div class="dashboard-sections">

            <section class="dashboard-section">

                <div class="section-heading">

                    <h2>My Courses</h2>

                    <a href="courses.php" class="section-link">
                        View All →
                    </a>

                </div>

                <?php if (count($courses) > 0): ?>

                    <?php foreach ($courses as $course): ?>

                        <div class="dashboard-item">

                            <h3>
                                <a href="course.php?id=<?= (int)$course['id'] ?>">
                                    <?= e($course['course_name']) ?>
                                </a>
                            </h3>

                            <?php if (!empty($course['course_code'])): ?>

                                <span class="item-code">
                                    <?= e($course['course_code']) ?>
                                </span>

                            <?php endif; ?>

                            <?php if (!empty($course['description'])): ?>

                                <p>
                                    <?= e($course['description']) ?>
                                </p>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-state">

                        <p>You haven't created any courses yet.</p>

                        <a href="create-course.php">
                            + Create your first course
                        </a>

                    </div>

                <?php endif; ?>

            </section>

            <section class="dashboard-section">

                <div class="section-heading">

                    <h2>Recent Assignments</h2>

                    <a href="assignments.php" class="section-link">
                        View All →
                    </a>

                </div>

                <?php if (count($recentAssignments) > 0): ?>

                    <?php foreach ($recentAssignments as $assignment): ?>

                        <div class="dashboard-item">

                            <h3>
                                <?= e($assignment['title']) ?>
                            </h3>

                            <p>
                                Course:
                                <?= e($assignment['course_name'] ?? 'No course assigned') ?>
                            </p>

                            <p>
                                <?php if (!empty($assignment['due_date'])): ?>

                                    Due:
                                    <?= e(date('M d, Y - h:i A', strtotime($assignment['due_date']))) ?>

                                <?php else: ?>

                                    No due date

                                <?php endif; ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-state">

                        <p>You haven't created any assignments yet.</p>

                        <a href="create-assignment.php">
                            + Create your first assignment
                        </a>

                    </div>

                <?php endif; ?>

            </section>

        </div>

        <!-- Getting Started -->

        <section class="panel" style="margin-top: 28px;">

            <h2>Getting Started</h2>

            <p>
                Manage your courses, create assignments,
                and track your students' submissions from your dashboard.
            </p>

            <p class="getting-started-count">
                You currently have <?= $courseCount ?> course(s)
                and <?= $assignmentCount ?> assignment(s).
            </p>

        </section>

    </section>

</main>

<script>
const accountButton = document.getElementById("accountButton");
const accountDropdown = document.getElementById("accountDropdown");
const welcomeMessage = document.getElementById("welcomeMessage");

const menuButton = document.getElementById("menuButton");
const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("overlay");

function closeSidebar() {
    if (!sidebar || !overlay || !menuButton) return;

    sidebar.classList.remove("open");
    overlay.classList.remove("show");
    menuButton.setAttribute("aria-expanded", "false");
}

if (menuButton && sidebar && overlay) {

    menuButton.addEventListener("click", function () {

        const isOpen = sidebar.classList.toggle("open");

        overlay.classList.toggle("show", isOpen);

        menuButton.setAttribute("aria-expanded", isOpen);

        hideWelcome();
    });

    overlay.addEventListener("click", closeSidebar);
}

accountButton.addEventListener("click", function (event) {

    event.stopPropagation();

    const isOpen = accountDropdown.classList.toggle("show");

    accountButton.setAttribute("aria-expanded", isOpen);

    hideWelcome();
});

function hideWelcome() {
    welcomeMessage.classList.add("hide-welcome");
}

document.addEventListener("click", function (event) {

    if (!event.target.closest(".account-menu")) {

        accountDropdown.classList.remove("show");

        accountButton.setAttribute("aria-expanded", "false");
    }

    if (event.target.closest("a, .stat-card, .action")) {
        hideWelcome();
    }

});

document.addEventListener("keydown", function (event) {

    if (event.key === "Escape") {

        closeSidebar();

        accountDropdown.classList.remove("show");

        accountButton.setAttribute("aria-expanded", "false");
    }

});
</script>

</body>
</html>
