<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-data.php';

$studentCount = (int) $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'student'")->fetch_assoc()['total'];
$instructorCount = (int) $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'instructor'")->fetch_assoc()['total'];
$essayCount = (int) $conn->query('SELECT COUNT(*) AS total FROM submissions')->fetch_assoc()['total'];
$pendingCount = (int) $conn->query("SELECT COUNT(*) AS total FROM submissions WHERE LOWER(status) = 'pending'")->fetch_assoc()['total'];

$recentSubmissions = $conn->query(
    'SELECT s.id, u.name AS student_name, a.title AS assignment_title, s.status, s.grade
     FROM submissions s
     INNER JOIN users u ON u.id = s.student_id
     INNER JOIN assignments a ON a.id = s.assignment_id
     ORDER BY s.submitted_at DESC, s.id DESC LIMIT 5'
)->fetch_all(MYSQLI_ASSOC);

$recentActivities = $conn->query(
    'SELECT admin_name, action, summary, created_at
     FROM admin_activity_logs ORDER BY created_at DESC, id DESC LIMIT 5'
)->fetch_all(MYSQLI_ASSOC);

$riskAssessments = essayiq_get_risk_assessments($conn);
$riskCounts = ['High' => 0, 'Medium' => 0, 'Low' => 0, 'Not Assessed' => 0];
foreach ($riskAssessments as $assessment) {
    $riskCounts[$assessment['risk_level']]++;
}
$riskQueue = array_values(array_filter($riskAssessments, static fn($item) => in_array($item['risk_level'], ['High', 'Medium'], true)));
$riskQueue = array_slice($riskQueue, 0, 5);
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Admin Dashboard - EssayIQ    </title>

            <link
            rel="stylesheet"
            href="/EssayIQ/assets/css/admin.css?v=4"
        >
          <link rel="stylesheet" href="/EssayIQ/assets/css/forum-entry.css">
    </head>

<body class="ieg-app">
<header class="ieg-navbar ieg-admin-navbar">
  <div class="ieg-navbar-container">
    <a class="ieg-navbar-brand" href="/EssayIQ/admin/dashboard.php">
      <svg class="ieg-admin-logo" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect x="2" y="2" width="28" height="28" rx="9" fill="url(#iegAdminLogoGradient)"/>
        <path d="M10 11h12M10 16h8M10 21h5" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
        <circle cx="23" cy="21" r="3" fill="#fff"/>
        <defs><linearGradient id="iegAdminLogoGradient" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#22d3ee"/><stop offset="1" stop-color="#8b5cf6"/></linearGradient></defs>
      </svg>
      <span class="ieg-brand-text"><strong>Essay<span>IQ</span></strong><small>Admin Control Center</small></span>
    </a>
    <div class="ieg-admin-nav-actions">
      <span class="ieg-admin-role-label">Administrator</span>
      <a class="ieg-admin-profile ieg-admin-profile-link" href="/EssayIQ/admin/profile.php" aria-label="Open Admin Profile">
        <span class="ieg-admin-avatar ieg-avatar-photo ieg-photo-clip" id="navAdminAvatar"><span id="navAdminInitials">A</span><img id="navAdminPhoto" alt="" hidden></span>
        <span class="ieg-admin-profile-info"><strong id="navAdminName"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?></strong><small>Admin Account</small></span>
      </a>
      <button type="button" class="ieg-admin-logout" id="adminLogoutBtn"><span aria-hidden="true">↪</span> Logout</button>
    </div>
  </div>
</header>
<script
  src="/EssayIQ/assets/js/admin/common.js?v=2"
  data-logout-url="/EssayIQ/auth/logout.php" data-admin-name="<?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?>" data-admin-photo="<?= htmlspecialchars($adminPhotoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
></script>
<div class="ieg-dashboard-layout">


<aside class="ieg-sidebar" aria-label="Module navigation">


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                Admin            </h2>



                <a
                    href="/EssayIQ/admin/dashboard.php"
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
                    Dashboard                </a>



                <a
                    href="/EssayIQ/admin/users.php"
                    class="ieg-sidebar-link"
                                    >
                    Users                </a>



                <a
                    href="/EssayIQ/admin/submissions.php"
                    class="ieg-sidebar-link"
                                    >
                    Submissions                </a>



                <a
                    href="/EssayIQ/admin/analytics.php"
                    class="ieg-sidebar-link"
                                    >
                    Analytics                </a>



                <a
                    href="/EssayIQ/admin/profile.php"
                    class="ieg-sidebar-link"
                                    >
                    Profile                </a>



                <a
                    href="/EssayIQ/admin/activity-logs.php"
                    class="ieg-sidebar-link"
                                    >
                    Activity Logs                </a>



                <a
                    href="/EssayIQ/admin/risk-monitor.php"
                    class="ieg-sidebar-link"
                                    >
                    Risk Monitor                </a>


        </div>


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                AI Grading            </h2>



                <a
                    href="/EssayIQ/ai/grading.php"
                    class="ieg-sidebar-link"
                                    >
                    Grading                </a>



                <a
                    href="/EssayIQ/ai/feedback.php"
                    class="ieg-sidebar-link"
                                    >
                    Feedback                </a>



                <a
                    href="/EssayIQ/ai/explainable-grading.php"
                    class="ieg-sidebar-link"
                                    >
                    Explainable Grading                </a>



                <a
                    href="/EssayIQ/ai/essay-comparison.php"
                    class="ieg-sidebar-link"
                                    >
                    Essay Comparison                </a>


        </div>


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                Plagiarism            </h2>



                <a
                    href="/EssayIQ/plagiarism/report.php"
                    class="ieg-sidebar-link"
                                    >
                    Similarity Report                </a>


        </div>


</aside>
  <main class="ieg-dashboard-content" id="main">
    <div class="ieg-dashboard-heading">
      <div><h1 class="ieg-page-title">Admin Dashboard</h1><p class="ieg-page-description">Monitor users, essays and system activities.</p></div>
    </div>

    <section class="ieg-stats-grid" aria-label="System statistics">
              <div class="ieg-card"><p>Total Students</p><div class="ieg-stat-number"><?= $studentCount ?></div></div>
              <div class="ieg-card"><p>Total Instructors</p><div class="ieg-stat-number"><?= $instructorCount ?></div></div>
              <div class="ieg-card"><p>Total Essays</p><div class="ieg-stat-number"><?= $essayCount ?></div></div>
              <div class="ieg-card"><p>Pending Reviews</p><div class="ieg-stat-number"><?= $pendingCount ?></div></div>
          </section>

    <section class="ieg-card ieg-dashboard-section" aria-labelledby="riskOverviewHeading">
  <div class="ieg-dashboard-heading" style="margin-bottom:18px;">
    <div>
      <h2 class="ieg-card-title" id="riskOverviewHeading">Academic Risk Overview</h2>
      <p class="ieg-page-description">Review priorities use the latest available grade and similarity results.</p>
    </div>
    <a class="ieg-btn ieg-btn-primary" href="risk-monitor.php">View Risk Monitor</a>
  </div>
  <div class="ieg-stats-grid" aria-label="Risk level statistics">
    <?php foreach (['High' => 'High Priority', 'Medium' => 'Medium Priority', 'Low' => 'Low Priority', 'Not Assessed' => 'Not Assessed'] as $level => $label): ?>
      <div class="ieg-card"><p><?= $label ?></p><div class="ieg-stat-number"><?= $riskCounts[$level] ?></div></div>
    <?php endforeach; ?>
  </div>
  <h3 class="ieg-card-title" style="margin-top:24px;">Priority Review Queue</h3>
  <div class="ieg-table-wrapper">
    <table class="ieg-table">
      <thead><tr><th scope="col">Essay ID</th><th scope="col">Student</th><th scope="col">Essay</th><th scope="col">Grade</th><th scope="col">Similarity</th><th scope="col">Risk Level</th><th scope="col">Why Flagged?</th></tr></thead>
      <tbody>
      <?php foreach ($riskQueue as $item): ?>
        <?php $riskClass = $item['risk_level'] === 'High' ? 'ieg-badge-danger' : 'ieg-badge-warning'; ?>
        <tr>
          <td>#<?= (int) $item['id'] ?></td>
          <td><?= htmlspecialchars($item['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
          <td><?= htmlspecialchars($item['assignment_title'], ENT_QUOTES, 'UTF-8') ?></td>
          <td><?= $item['grade'] === null ? '—' : htmlspecialchars((string) $item['grade'], ENT_QUOTES, 'UTF-8') . '%' ?></td>
          <td><?= $item['similarity'] === null ? '—' : htmlspecialchars((string) $item['similarity'], ENT_QUOTES, 'UTF-8') . '%' ?></td>
          <td><span class="ieg-badge <?= $riskClass ?>"><?= htmlspecialchars($item['risk_level'], ENT_QUOTES, 'UTF-8') ?></span></td>
          <td><?= htmlspecialchars($item['risk_reasons'] ? implode('; ', $item['risk_reasons']) : 'Review using available results.', ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$riskQueue): ?><tr><td colspan="7">No submissions currently meet the review thresholds.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

    <section class="ieg-card ieg-dashboard-section">
  <h2 class="ieg-card-title">Recent Submissions</h2>
  <div class="ieg-table-wrapper"><table class="ieg-table">
    <thead><tr><th scope="col">ID</th><th scope="col">Student</th><th scope="col">Assignment</th><th scope="col">Status</th><th scope="col">Grade</th></tr></thead>
    <tbody>
    <?php foreach ($recentSubmissions as $submission): ?>
      <?php $submissionStatus = (string) $submission['status']; $statusClass = strtolower($submissionStatus) === 'graded' ? 'ieg-badge-success' : 'ieg-badge-warning'; ?>
      <tr>
        <td>#<?= (int) $submission['id'] ?></td>
        <td><?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><span class="ieg-badge <?= $statusClass ?>"><?= htmlspecialchars($submissionStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
        <td><?= $submission['grade'] === null ? '—' : htmlspecialchars((string) $submission['grade'], ENT_QUOTES, 'UTF-8') . '%' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recentSubmissions): ?><tr><td colspan="5">No essays have been submitted yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

    <section class="ieg-card ieg-dashboard-section">
  <h2 class="ieg-card-title">Recent Activities</h2>
  <?php foreach ($recentActivities as $activity): ?>
    <div class="ieg-activity-item">
      <div><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $activity['action'])), ENT_QUOTES, 'UTF-8') ?></strong><p><?= htmlspecialchars($activity['summary'], ENT_QUOTES, 'UTF-8') ?></p></div>
      <span><?= htmlspecialchars(date('M j, g:i A', strtotime($activity['created_at'])), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
  <?php endforeach; ?>
  <?php if (!$recentActivities): ?><p class="ieg-muted-note">No administrative activity recorded yet.</p><?php endif; ?>
</section>

    <section class="ieg-card ieg-dashboard-section">
      <h2 class="ieg-card-title">Quick Actions</h2>
      <div class="ieg-quick-actions">
        <a class="ieg-btn ieg-btn-primary" href="users.php">Manage Users</a>
        <a class="ieg-btn ieg-btn-outline" href="submissions.php">View Submissions</a>
        <a class="ieg-btn ieg-btn-outline" href="analytics.php">View Analytics</a>
        <a class="ieg-btn ieg-btn-outline" href="risk-monitor.php">Risk Monitor</a>
        <a class="forum-entry-3d" href="/EssayIQ/forum/index.php">
          <span class="forum-entry-icon" aria-hidden="true">&#128172;</span>
          <span><strong>EssayIQ Community Forum</strong><small>Join the academic conversation.</small></span>
          <span class="forum-entry-arrow" aria-hidden="true">&#8594;</span>
        </a>
      </div>
    </section>
  </main>
</div>
</body>
</html>
