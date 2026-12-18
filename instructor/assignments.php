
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

require_once __DIR__ . '/../includes/database.php';

$db = $conn;
if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$instructorId = (int) $_SESSION['user_id'];
$name = $_SESSION['user_name'] ?? 'Instructor';
$email = $_SESSION['user_email'] ?? 'Not available';

$assignments = [];
$error = "";

$sql = "SELECT
            a.id,
            a.title,
            a.description,
            a.instructions,
            a.due_date,
            a.max_score,
            a.created_at,
            COUNT(s.id) AS submission_count
        FROM assignments a
        LEFT JOIN submissions s ON s.assignment_id = a.id
        WHERE a.instructor_id = ?
        GROUP BY
            a.id,
            a.title,
            a.description,
            a.instructions,
            a.due_date,
            a.max_score,
            a.created_at
        ORDER BY a.created_at DESC";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("i", $instructorId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $assignments[] = $row;
    }

    $stmt->close();
} else {
    $error = "Could not load assignments. Please try again.";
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

    <title>My Assignments | EssayIQ</title>

    <link rel="stylesheet" href="../assets/css/instructor.css">

    <style>
        .assignments-page {
            width: min(1200px, 92%);
            margin: 0 auto;
            padding: 40px 0 60px;
        }

        .assignments-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .assignments-heading h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .gradient-text {
            background: linear-gradient(
                90deg, var(--cyan), var(--blue), var(--violet)
            );
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .assignments-heading p {
            color: var(--muted);
            line-height: 1.7;
        }

        .create-link {
            display: inline-block;
            padding: 12px 22px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--blue), var(--violet));
            color: white;
            font-weight: 600;
            text-decoration: none;
            transition: .25s;
        }

        .create-link:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(99, 102, 241, .3);
        }

        .assignment-summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .assignment-card,
        .assignment-panel {
            padding: 25px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            backdrop-filter: blur(14px);
            box-shadow: 0 20px 50px rgba(0, 0, 0, .25);
        }

        .assignment-card p {
            color: var(--muted);
            margin-bottom: 12px;
        }

        .assignment-card .number {
            color: var(--cyan);
            font-size: 2rem;
            font-weight: 700;
        }

        .assignment-panel h2 {
            margin-bottom: 22px;
            font-size: 1.3rem;
        }

        .assignment-item {
            padding: 22px 0;
            border-bottom: 1px solid var(--glass-border);
        }

        .assignment-item:last-child {
            border-bottom: none;
        }

        .assignment-item h3 {
            font-size: 1.15rem;
            margin-bottom: 10px;
            overflow-wrap: anywhere;
        }

        .assignment-item p {
            color: var(--muted);
            line-height: 1.7;
            margin-bottom: 8px;
            overflow-wrap: anywhere;
        }

        .assignment-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 15px;
        }

        .assignment-meta span {
            padding: 6px 11px;
            border: 1px solid rgba(34, 211, 238, .2);
            border-radius: 999px;
            background: rgba(34, 211, 238, .08);
            color: var(--cyan);
            font-size: .8rem;
        }

        .assignment-details {
            margin-top: 15px;
        }

        .assignment-details summary {
            cursor: pointer;
            color: var(--cyan);
            font-weight: 600;
        }

        .assignment-details p {
            margin-top: 12px;
            white-space: pre-wrap;
        }

        .assignment-message {
            padding: 20px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            color: var(--muted);
        }

        .assignment-empty {
            text-align: center;
            padding: 40px 20px;
        }

        .assignment-empty h2 {
            margin: 15px 0;
        }

        .assignment-empty p {
            color: var(--muted);
            margin-bottom: 25px;
        }

        @media (max-width: 650px) {
            .assignments-heading h1 {
                font-size: 2rem;
            }

            .assignment-summary {
                grid-template-columns: 1fr;
            }

            .assignment-card,
            .assignment-panel {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/navbar.php'; ?>

<aside class="sidebar" id="sidebar">

    <a href="../index.php" class="logo">
        <svg class="logo-icon" viewBox="0 0 32 32" fill="none">
            <rect x="2" y="2" width="28" height="28" rx="9"
                  fill="url(#sideGradient)"/>
            <path d="M10 11h12M10 16h8M10 21h5"
                  stroke="#fff" stroke-width="2" stroke-linecap="round"/>
            <circle cx="23" cy="21" r="3" fill="#fff"/>
            <defs>
                <linearGradient id="sideGradient" x1="0" y1="0" x2="32" y2="32">
                    <stop stop-color="#22d3ee"/>
                    <stop offset="1" stop-color="#8b5cf6"/>
                </linearGradient>
            </defs>
        </svg>

        <span class="logo-name">Essay<b>IQ</b></span>
    </a>

    <nav class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="create-assignment.php">Create Assignment</a>
        <a href="assignments.php" class="active">My Assignments</a>
        <a href="submissions.php">Submissions</a>
        <a href="../auth/logout.php">Logout</a>
    </nav>

    <div class="tagline">
        Smart grading.<br>
        Better learning.
    </div>

</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<main class="main-content">

    <header class="topbar">

        <button class="menu" id="menuButton" type="button"
                aria-label="Toggle menu" aria-expanded="false">
            ☰
        </button>

        <div class="topbar-brand">
            <a href="../index.php" class="topbar-logo">
                <svg class="logo-icon" viewBox="0 0 32 32" fill="none">
                    <rect x="2" y="2" width="28" height="28" rx="9"
                          fill="url(#topGradient)"/>
                    <path d="M10 11h12M10 16h8M10 21h5"
                          stroke="#fff" stroke-width="2"
                          stroke-linecap="round"/>
                    <circle cx="23" cy="21" r="3" fill="#fff"/>
                    <defs>
                        <linearGradient id="topGradient" x1="0" y1="0" x2="32" y2="32">
                            <stop stop-color="#22d3ee"/>
                            <stop offset="1" stop-color="#8b5cf6"/>
                        </linearGradient>
                    </defs>
                </svg>

                <span class="logo-name">Essay<b>IQ</b></span>
            </a>

            <h1>My Assignments</h1>
        </div>

        <div class="account-menu">

            <button class="account-button" id="accountButton"
                    type="button" aria-expanded="false">

                <span class="account-avatar">
                    <?= e(strtoupper(substr($name, 0, 1))) ?>
                </span>

                <span class="account-name"><?= e($name) ?></span>

                <span class="account-arrow">▼</span>
            </button>

            <div class="account-dropdown" id="accountDropdown">

                <h3>Account Details</h3>

                <div class="account-detail">
                    <span>Name</span>
                    <strong><?= e($name) ?></strong>
                </div>

                <div class="account-detail">
                    <span>Email</span>
                    <strong><?= e($email) ?></strong>
                </div>

                <a href="../auth/logout.php" class="account-logout">
                    Logout
                </a>

            </div>

        </div>

    </header>

    <section class="content">

        <div class="assignments-page">

            <div class="assignments-heading">

                <div>
                    <h1>My <span class="gradient-text">Assignments</span></h1>
                    <p>View and manage the assignments you have created.</p>
                </div>

                <a href="create-assignment.php" class="create-link">
                    + Create Assignment
                </a>

            </div>

            <section class="assignment-summary">

                <div class="assignment-card">
                    <p>Total Assignments</p>
                    <div class="number"><?= count($assignments) ?></div>
                </div>

                <div class="assignment-card">
                    <p>Total Submissions</p>

                    <div class="number">
                        <?php
                        $totalSubmissions = 0;

                        foreach ($assignments as $assignment) {
                            $totalSubmissions += (int)$assignment['submission_count'];
                        }

                        echo $totalSubmissions;
                        ?>
                    </div>
                </div>

            </section>

            <?php if ($error !== ''): ?>

                <div class="assignment-message">
                    <?= e($error) ?>
                </div>

            <?php elseif (empty($assignments)): ?>

                <div class="assignment-panel assignment-empty">
                    <h2>No assignments yet</h2>

                    <p>
                        Your created assignments will appear here.
                    </p>

                    <a href="create-assignment.php" class="create-link">
                        Create Your First Assignment
                    </a>
                </div>

            <?php else: ?>

                <section class="assignment-panel">

                    <h2>All Assignments</h2>

                    <?php foreach ($assignments as $assignment): ?>

                        <article class="assignment-item">

                            <h3><?= e($assignment['title']) ?></h3>

                            <p>
                                <?= e($assignment['description']) ?>
                            </p>

                            <div class="assignment-meta">

                                <span>
                                    Max Score:
                                    <?= e($assignment['max_score']) ?>
                                </span>

                                <span>
                                    Submissions:
                                    <?= (int)$assignment['submission_count'] ?>
                                </span>

                                <span>
                                    Due:
                                    <?= $assignment['due_date']
                                        ? e(date('M d, Y H:i', strtotime($assignment['due_date'])))
                                        : 'No due date' ?>
                                </span>

                            </div>

                            <?php if (!empty($assignment['instructions'])): ?>

                                <details class="assignment-details">

                                    <summary>View Instructions</summary>

                                    <p><?= e($assignment['instructions']) ?></p>

                                </details>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

        </div>

    </section>

</main>

<script>
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
const menuButton = document.getElementById('menuButton');
const accountButton = document.getElementById('accountButton');
const accountDropdown = document.getElementById('accountDropdown');

menuButton.addEventListener('click', () => {
    const isOpen = sidebar.classList.toggle('open');

    overlay.classList.toggle('show', isOpen);

    menuButton.setAttribute('aria-expanded', isOpen);
});

overlay.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
    menuButton.setAttribute('aria-expanded', 'false');
});

accountButton.addEventListener('click', (event) => {
    event.stopPropagation();

    const isOpen = accountDropdown.classList.toggle('show');

    accountButton.setAttribute('aria-expanded', isOpen);
});

document.addEventListener('click', (event) => {
    if (!event.target.closest('.account-menu')) {
        accountDropdown.classList.remove('show');
        accountButton.setAttribute('aria-expanded', 'false');
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
        accountDropdown.classList.remove('show');

        menuButton.setAttribute('aria-expanded', 'false');
        accountButton.setAttribute('aria-expanded', 'false');
    }
});
</script>

</body>
</html>
