<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-data.php';

$riskAssessments = essayiq_get_risk_assessments($conn);
$riskCounts = ['High' => 0, 'Medium' => 0, 'Low' => 0, 'Not Assessed' => 0];

foreach ($riskAssessments as $assessment) {
    $riskCounts[$assessment['risk_level']]++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Risk Monitor - EssayIQ</title>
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
            <button type="button" class="ieg-admin-logout" id="adminLogoutBtn"><span aria-hidden="true">↪</span> Logout</button>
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
            <a href="/EssayIQ/admin/analytics.php" class="ieg-sidebar-link">Analytics</a>
            <a href="/EssayIQ/admin/profile.php" class="ieg-sidebar-link">Profile</a>
            <a href="/EssayIQ/admin/activity-logs.php" class="ieg-sidebar-link">Activity Logs</a>
            <a href="/EssayIQ/admin/risk-monitor.php" class="ieg-sidebar-link ieg-sidebar-active" aria-current="page">Risk Monitor</a>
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
                <h1 class="ieg-page-title">Intelligent Academic Risk Monitor</h1>
                <p class="ieg-page-description">Explainable, rule-based triage for submissions that may need human review.</p>
            </div>
        </div>

        <section class="ieg-stats-grid" aria-label="Risk summary">
            <div class="ieg-card"><p>High Priority</p><div class="ieg-stat-number"><?= $riskCounts['High'] ?></div></div>
            <div class="ieg-card"><p>Medium Priority</p><div class="ieg-stat-number"><?= $riskCounts['Medium'] ?></div></div>
            <div class="ieg-card"><p>Low Priority</p><div class="ieg-stat-number"><?= $riskCounts['Low'] ?></div></div>
            <div class="ieg-card"><p>Not Assessed</p><div class="ieg-stat-number"><?= $riskCounts['Not Assessed'] ?></div></div>
        </section>

        <section class="ieg-card ieg-dashboard-section">
            <h2 class="ieg-card-title">Risk Assessment Queue</h2>
            <p class="ieg-risk-intro">Risk is a review priority, not a verdict. A similarity percentage alone does not prove plagiarism.</p>

            <div class="ieg-risk-controls">
                <input class="ieg-input" type="search" id="riskSearch" placeholder="Search student, essay or course..." aria-label="Search submissions">
                <select class="ieg-select" id="riskFilter" aria-label="Filter risk level">
                    <option value="All">All Risk Levels</option>
                    <option value="High">High</option>
                    <option value="Medium">Medium</option>
                    <option value="Low">Low</option>
                    <option value="Not Assessed">Not Assessed</option>
                </select>
            </div>

            <div class="ieg-table-wrapper">
                <table class="ieg-table" id="riskTable">
                    <thead>
                        <tr>
                            <th>ID</th><th>Student</th><th>Essay / Course</th><th>Grade</th>
                            <th>Similarity</th><th>Status</th><th>Risk</th><th>Explanation</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($riskAssessments as $item): ?>
                        <?php
                        $riskClass = $item['risk_level'] === 'High'
                            ? 'ieg-risk-high'
                            : ($item['risk_level'] === 'Medium'
                                ? 'ieg-risk-medium'
                                : ($item['risk_level'] === 'Low' ? 'ieg-risk-low' : 'ieg-risk-pending'));

                        $reasons = $item['risk_reasons'];

                        if (!$reasons) {
                            $reasons[] = 'No risk threshold was triggered.';
                        }
                        if ($item['grade'] === null) {
                            $reasons[] = 'A completed grading result is not available yet.';
                        }
                        if ($item['similarity'] === null) {
                            $reasons[] = 'A completed similarity report is not available yet.';
                        }

                        if ($item['risk_level'] === 'Not Assessed') {
                            $recommendation = 'Wait for grading and similarity results before making a risk assessment.';
                        } elseif ($item['similarity'] === null) {
                            $recommendation = 'Review the available grade and feedback. A similarity report is not available yet.';
                        } elseif ($item['grade'] === null) {
                            $recommendation = 'Review the available similarity report. A grading result is not available yet.';
                        } else {
                            $recommendation = 'Prioritize a human review of the grade, feedback, and source matches.';
                        }

                        $details = [
                            'student' => $item['student_name'],
                            'title' => $item['assignment_title'],
                            'level' => $item['risk_level'],
                            'reasons' => $reasons,
                            'recommendation' => $recommendation,
                        ];

                        $detailsJson = htmlspecialchars(
                            json_encode($details, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        $searchText = htmlspecialchars(
                            strtolower($item['student_name'] . ' ' . $item['assignment_title'] . ' ' . $item['status']),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                        <tr data-risk="<?= htmlspecialchars($item['risk_level'], ENT_QUOTES, 'UTF-8') ?>" data-search="<?= $searchText ?>">
                            <td>#<?= (int) $item['id'] ?></td>
                            <td><?= htmlspecialchars($item['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><strong><?= htmlspecialchars($item['assignment_title'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= $item['grade'] === null ? '—' : htmlspecialchars((string) $item['grade'], ENT_QUOTES, 'UTF-8') . '%' ?></td>
                            <td><?= $item['similarity'] === null ? '—' : htmlspecialchars((string) $item['similarity'], ENT_QUOTES, 'UTF-8') . '%' ?></td>
                            <td><?= htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="ieg-risk-pill <?= $riskClass ?>"><?= htmlspecialchars($item['risk_level'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><button type="button" class="ieg-btn ieg-btn-outline ieg-risk-details-btn" data-details="<?= $detailsJson ?>">Why?</button></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$riskAssessments): ?>
                        <tr><td colspan="8">No submissions to assess yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <p class="ieg-muted-note" id="riskEmpty" hidden>No submissions match the selected filters.</p>
            </div>
        </section>

        <section class="ieg-card ieg-dashboard-section">
            <h2 class="ieg-card-title">How Risk Levels Are Calculated</h2>
            <div class="ieg-risk-rules">
                <div><strong>Grade</strong><p>Below 65%: high priority. 65–74%: medium priority.</p></div>
                <div><strong>Similarity</strong><p>70% or higher: high priority. 40–69%: medium priority.</p></div>
                <div><strong>Combined signals</strong><p>If either available signal crosses a threshold, the higher priority applies.</p></div>
                <div><strong>Not assessed</strong><p>Submissions without a completed grade or similarity report await assessment.</p></div>
            </div>
            <p class="ieg-muted-note">These rules prioritize review; they do not establish misconduct. A reviewer must inspect context, rubric, and source matches.</p>
        </section>
    </main>
</div>

<div class="ieg-modal" id="riskModal" hidden>
    <div class="ieg-modal-content" role="dialog" aria-modal="true" aria-labelledby="riskModalTitle">
        <div class="ieg-modal-header">
            <h2 id="riskModalTitle">Risk Explanation</h2>
            <button class="ieg-modal-close" type="button" id="riskClose" aria-label="Close explanation">&times;</button>
        </div>
        <div class="ieg-modal-info">
            <p><strong>Student:</strong> <span id="riskStudent"></span></p>
            <p><strong>Essay:</strong> <span id="riskEssay"></span></p>
            <p><strong>Risk Level:</strong> <span id="riskLevel"></span></p>
            <strong>Risk Rules and Data Availability</strong>
            <ul id="riskReasons"></ul>
            <p><strong>Suggested Next Step:</strong> <span id="riskRecommendation"></span></p>
        </div>
        <button type="button" class="ieg-btn ieg-btn-primary" id="riskDone">Done</button>
    </div>
</div>

<script src="/EssayIQ/assets/js/admin/risk-monitor.js?v=2"></script>
</body>
</html>