<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-data.php';

$analyticsRows = essayiq_get_risk_assessments($conn, 10000);
$riskTotals = ['High' => 0, 'Medium' => 0, 'Low' => 0, 'Not Assessed' => 0];
$gradeValues = [];
$similarityValues = [];

foreach ($analyticsRows as $row) {
    $riskTotals[$row['risk_level']]++;

    if ($row['grade'] !== null) {
        $gradeValues[] = $row['grade'];
    }

    if ($row['similarity'] !== null) {
        $similarityValues[] = $row['similarity'];
    }
}

$analyticsTotal = count($analyticsRows);
$averageGrade = $gradeValues ? array_sum($gradeValues) / count($gradeValues) : 0;
$averageSimilarity = $similarityValues
    ? array_sum($similarityValues) / count($similarityValues)
    : null;
$gradedTotal = count($gradeValues);
$similarityReportTotal = count($similarityValues);
$completionRate = $analyticsTotal ? ($gradedTotal / $analyticsTotal) * 100 : 0;

$gradeBuckets = [
    '0–59%' => 0,
    '60–69%' => 0,
    '70–79%' => 0,
    '80–89%' => 0,
    '90–100%' => 0
];

foreach ($gradeValues as $grade) {
    if ($grade < 60) {
        $gradeBuckets['0–59%']++;
    } elseif ($grade < 70) {
        $gradeBuckets['60–69%']++;
    } elseif ($grade < 80) {
        $gradeBuckets['70–79%']++;
    } elseif ($grade < 90) {
        $gradeBuckets['80–89%']++;
    } else {
        $gradeBuckets['90–100%']++;
    }
}

$roleCounts = ['student' => 0, 'instructor' => 0, 'admin' => 0];
$roleRows = $conn->query(
    'SELECT role, COUNT(*) AS total FROM users GROUP BY role'
)->fetch_all(MYSQLI_ASSOC);

foreach ($roleRows as $roleCount) {
    if (isset($roleCounts[$roleCount['role']])) {
        $roleCounts[$roleCount['role']] = (int) $roleCount['total'];
    }
}

$monthlySubmissions = $conn->query(
    "SELECT DATE_FORMAT(submitted_at, '%b %Y') AS label, COUNT(*) AS total
     FROM submissions
     WHERE submitted_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
     GROUP BY YEAR(submitted_at), MONTH(submitted_at), DATE_FORMAT(submitted_at, '%b %Y')
     ORDER BY YEAR(submitted_at), MONTH(submitted_at)"
)->fetch_all(MYSQLI_ASSOC);

$monthMax = max(1, (int) max(array_column($monthlySubmissions, 'total') ?: [0]));
$bucketMax = max(1, max($gradeBuckets));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Analytics - EssayIQ</title>
    <link rel="stylesheet" href="/EssayIQ/assets/css/admin.css?v=4">
</head>

<body class="ieg-app">
<header class="ieg-navbar ieg-admin-navbar">
    <div class="ieg-navbar-container">
        <a class="ieg-navbar-brand" href="/EssayIQ/admin/dashboard.php">
            <svg class="ieg-admin-logo" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <rect x="2" y="2" width="28" height="28" rx="9" fill="url(#iegAdminLogoGradient)"/>
                <path d="M10 11h12M10 16h8M10 21h5" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
                <circle cx="23" cy="21" r="3" fill="#fff"/>
                <defs>
                    <linearGradient id="iegAdminLogoGradient" x1="0" y1="0" x2="32" y2="32">
                        <stop stop-color="#22d3ee"/>
                        <stop offset="1" stop-color="#8b5cf6"/>
                    </linearGradient>
                </defs>
            </svg>
            <span class="ieg-brand-text"><strong>Essay<span>IQ</span></strong><small>Admin Control Center</small></span>
        </a>

        <div class="ieg-admin-nav-actions">
            <span class="ieg-admin-role-label">Administrator</span>
            <a class="ieg-admin-profile ieg-admin-profile-link" href="/EssayIQ/admin/profile.php" aria-label="Open Admin Profile">
                <span class="ieg-admin-avatar ieg-avatar-photo ieg-photo-clip" id="navAdminAvatar">
                    <span id="navAdminInitials">A</span>
                    <img id="navAdminPhoto" alt="" hidden>
                </span>
                <span class="ieg-admin-profile-info">
                    <strong id="navAdminName"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?></strong>
                    <small>Admin Account</small>
                </span>
            </a>
            <button type="button" class="ieg-admin-logout" id="adminLogoutBtn">
                <span aria-hidden="true">↪</span> Logout
            </button>
        </div>
    </div>
</header>

<script
    src="/EssayIQ/assets/js/admin/common.js?v=2"
    data-logout-url="/EssayIQ/auth/logout.php"
    data-admin-name="<?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?>"
    data-admin-photo="<?= htmlspecialchars($adminPhotoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
></script>

<div class="ieg-dashboard-layout">
    <aside class="ieg-sidebar" aria-label="Module navigation">
        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">Admin</h2>
            <a href="/EssayIQ/admin/dashboard.php" class="ieg-sidebar-link">Dashboard</a>
            <a href="/EssayIQ/admin/users.php" class="ieg-sidebar-link">Users</a>
            <a href="/EssayIQ/admin/submissions.php" class="ieg-sidebar-link">Submissions</a>
            <a href="/EssayIQ/admin/analytics.php" class="ieg-sidebar-link ieg-sidebar-active" aria-current="page">Analytics</a>
            <a href="/EssayIQ/admin/profile.php" class="ieg-sidebar-link">Profile</a>
            <a href="/EssayIQ/admin/activity-logs.php" class="ieg-sidebar-link">Activity Logs</a>
            <a href="/EssayIQ/admin/risk-monitor.php" class="ieg-sidebar-link">Risk Monitor</a>
        </div>

        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">AI Grading</h2>
            <a href="/EssayIQ/ai/grading.php" class="ieg-sidebar-link">Grading</a>
            <a href="/EssayIQ/ai/feedback.php" class="ieg-sidebar-link">Feedback</a>
            <a href="/EssayIQ/ai/explainable-grading.php" class="ieg-sidebar-link">Explainable Grading</a>
            <a href="/EssayIQ/ai/essay-comparison.php" class="ieg-sidebar-link">Essay Comparison</a>
        </div>

        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">Plagiarism</h2>
            <a href="/EssayIQ/plagiarism/report.php" class="ieg-sidebar-link">Similarity Report</a>
        </div>
    </aside>

    <main class="ieg-dashboard-content" id="main">
        <div class="ieg-dashboard-heading">
            <div>
                <h1 class="ieg-page-title">Advanced Analytics</h1>
                <p class="ieg-page-description">Live summaries based on saved users, submissions, grades, and similarity reports.</p>
            </div>
        </div>

        <section class="ieg-stats-grid" aria-label="EssayIQ analytics summary">
            <div class="ieg-card">
                <p>Total Submissions</p>
                <div class="ieg-stat-number"><?= $analyticsTotal ?></div>
                <span class="ieg-analytics-caption">Recorded essays</span>
            </div>
            <div class="ieg-card">
                <p>Average Grade</p>
                <div class="ieg-stat-number"><?= number_format($averageGrade, 1) ?>%</div>
                <span class="ieg-analytics-caption">Across <?= $gradedTotal ?> graded essays</span>
            </div>
            <div class="ieg-card">
                <p>Grading Completion</p>
                <div class="ieg-stat-number"><?= number_format($completionRate, 1) ?>%</div>
                <span class="ieg-analytics-caption">Essays with a saved grade</span>
            </div>
            <div class="ieg-card">
                <p>Average Similarity</p>
                <div class="ieg-stat-number">
                    <?= $averageSimilarity === null ? '—' : number_format($averageSimilarity, 1) . '%' ?>
                </div>
                <span class="ieg-analytics-caption">
                    <?= $similarityReportTotal === 0
                        ? 'No completed reports yet'
                        : 'Across ' . $similarityReportTotal . ' completed reports' ?>
                </span>
            </div>
        </section>

        <section class="ieg-analytics-grid">
            <div class="ieg-card">
                <h2 class="ieg-card-title">Submissions by Month</h2>
                <p class="ieg-analytics-caption">Last six months</p>
                <?php if (!$monthlySubmissions): ?>
                    <p class="ieg-muted-note">No submissions recorded in this period.</p>
                <?php endif; ?>

                <?php foreach ($monthlySubmissions as $month):
                    $width = ((int) $month['total'] / $monthMax) * 100;
                ?>
                    <div class="ieg-chart-item">
                        <div class="ieg-chart-label">
                            <span><?= htmlspecialchars($month['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= (int) $month['total'] ?></strong>
                        </div>
                        <div class="ieg-chart-track" role="meter" aria-valuemin="0" aria-valuemax="<?= $monthMax ?>" aria-valuenow="<?= (int) $month['total'] ?>">
                            <div class="ieg-chart-fill ieg-bar-success" style="width: <?= number_format($width, 2, '.', '') ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="ieg-card">
                <h2 class="ieg-card-title">Grade Distribution</h2>
                <p class="ieg-analytics-caption">Saved scores across all graded essays</p>
                <?php foreach ($gradeBuckets as $label => $total):
                    $width = ($total / $bucketMax) * 100;
                ?>
                    <div class="ieg-chart-item">
                        <div class="ieg-chart-label">
                            <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= $total ?></strong>
                        </div>
                        <div class="ieg-chart-track" role="meter" aria-valuemin="0" aria-valuemax="<?= $bucketMax ?>" aria-valuenow="<?= $total ?>">
                            <div class="ieg-chart-fill ieg-bar-success" style="width: <?= number_format($width, 2, '.', '') ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="ieg-card">
                <h2 class="ieg-card-title">Academic Review Priorities</h2>
                <p class="ieg-analytics-caption">Rule-based review queue, not misconduct findings</p>
                <?php
                $riskMax = max(1, max($riskTotals));
                foreach (['High', 'Medium', 'Low', 'Not Assessed'] as $level):
                    $total = $riskTotals[$level];
                    $width = ($total / $riskMax) * 100;
                ?>
                    <div class="ieg-chart-item">
                        <div class="ieg-chart-label">
                            <span><?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= $total ?></strong>
                        </div>
                        <div class="ieg-chart-track" role="meter" aria-valuemin="0" aria-valuemax="<?= $riskMax ?>" aria-valuenow="<?= $total ?>">
                            <div class="ieg-chart-fill <?= $level === 'High' ? 'ieg-bar-danger' : ($level === 'Medium' ? 'ieg-bar-warning' : 'ieg-bar-success') ?>" style="width: <?= number_format($width, 2, '.', '') ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a class="ieg-btn ieg-btn-outline" href="risk-monitor.php">Open Risk Monitor</a>
            </div>

            <div class="ieg-card">
                <h2 class="ieg-card-title">User Accounts by Role</h2>
                <?php
                $roleMax = max(1, max($roleCounts));
                foreach (['student' => 'Students', 'instructor' => 'Instructors', 'admin' => 'Administrators'] as $role => $label):
                    $total = $roleCounts[$role];
                    $width = ($total / $roleMax) * 100;
                ?>
                    <div class="ieg-chart-item">
                        <div class="ieg-chart-label">
                            <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= $total ?></strong>
                        </div>
                        <div class="ieg-chart-track" role="meter" aria-valuemin="0" aria-valuemax="<?= $roleMax ?>" aria-valuenow="<?= $total ?>">
                            <div class="ieg-chart-fill ieg-bar-success" style="width: <?= number_format($width, 2, '.', '') ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a class="ieg-btn ieg-btn-outline" href="users.php">Manage Users</a>
            </div>
        </section>
    </main>
</div>
</body>
</html>