<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-data.php';

$submissionRows = $conn->query(
    'SELECT s.id, u.name AS student_name, a.title AS assignment_title, s.submitted_at, s.status,
        COALESCE(
            (SELECT gr.overall_score FROM grading_runs gr WHERE gr.submission_id = s.id AND gr.status = \'completed\'
             ORDER BY gr.created_at DESC, gr.id DESC LIMIT 1), s.grade
        ) AS grade,
        (SELECT sr.overall_similarity_percent FROM similarity_reports sr WHERE sr.submission_id = s.id AND sr.status = \'completed\'
         ORDER BY sr.created_at DESC, sr.id DESC LIMIT 1) AS similarity
     FROM submissions s
     INNER JOIN users u ON u.id = s.student_id
     INNER JOIN assignments a ON a.id = s.assignment_id
     ORDER BY s.submitted_at DESC, s.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$submissionCounts = ['All' => count($submissionRows), 'Graded' => 0, 'Pending' => 0, 'Flagged' => 0];
$riskById = [];
foreach (essayiq_get_risk_assessments($conn, max(1, count($submissionRows))) as $riskRow) {
    $riskById[(int) $riskRow['id']] = $riskRow['risk_level'];
}
foreach ($submissionRows as &$submission) {
    $riskLevel = $riskById[(int) $submission['id']] ?? 'Not Assessed';
    $submission['display_status'] = strtolower((string) $submission['status']) === 'flagged' || in_array($riskLevel, ['High', 'Medium'], true)
        ? 'Flagged'
        : ($submission['grade'] !== null ? 'Graded' : 'Pending');
    $submissionCounts[$submission['display_status']]++;
}
unset($submission);
?>



<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Submission Management - EssayIQ    </title>

            <link
            rel="stylesheet"
            href="/EssayIQ/assets/css/admin.css?v=4"
        >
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
                    class="ieg-sidebar-link"
                                    >
                    Dashboard                </a>



                <a
                    href="/EssayIQ/admin/users.php"
                    class="ieg-sidebar-link"
                                    >
                    Users                </a>



                <a
                    href="/EssayIQ/admin/submissions.php"
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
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

        <!-- PAGE HEADING -->
        <div class="ieg-dashboard-heading">
            <div>
                <h1 class="ieg-page-title">
                    Submission Management
                </h1>

                <p class="ieg-page-description">
                    Monitor essay submissions, grading results,
                    and similarity reports.
                </p>
            </div>
        </div>

        <!-- STATISTICS -->
        <section class="ieg-stats-grid">

            <div class="ieg-card">
                <p>Total Submissions</p>
                <div class="ieg-stat-number">
                    <?= $submissionCounts['All'] ?>
                </div>
            </div>

            <div class="ieg-card">
                <p>Graded</p>
                <div class="ieg-stat-number">
                    <?= $submissionCounts['Graded'] ?>
                </div>
            </div>

            <div class="ieg-card">
                <p>Pending</p>
                <div class="ieg-stat-number">
                    <?= $submissionCounts['Pending'] ?>
                </div>
            </div>

            <div class="ieg-card">
                <p>Flagged</p>
                <div class="ieg-stat-number">
                    <?= $submissionCounts['Flagged'] ?>
                </div>
            </div>

        </section>

        <!-- SUBMISSIONS TABLE -->
        <section class="ieg-card ieg-dashboard-section">

            <h2 class="ieg-card-title">
                All Submissions
            </h2>

            <!-- SEARCH AND FILTER -->
            <div class="ieg-quick-actions" style="margin-bottom: 20px;">

                <input
                    type="search"
                    id="submissionSearch"
                    class="ieg-input"
                    placeholder="Search by student or essay title..."
                    aria-label="Search submissions"
                    style="max-width: 330px;"
                >

                <select
                    id="submissionStatusFilter"
                    class="ieg-select"
                    aria-label="Filter by status"
                    style="max-width: 190px;"
                >
                    <option value="All">All Statuses</option>
                    <option value="Graded">Graded</option>
                    <option value="Pending">Pending</option>
                    <option value="Flagged">Flagged</option>
                </select>

            </div>

            <!-- TABLE -->
            <div class="ieg-table-wrapper">

                <table class="ieg-table" id="submissionsTable">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student</th>
                            <th>Essay Title</th>
                            <th>Course</th>
                            <th>Date</th>
                            <th>AI Grade</th>
                            <th>Similarity</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
<?php foreach ($submissionRows as $submission): ?>
<?php
    $displayStatus = $submission['display_status'];
    $statusClass = $displayStatus === 'Graded' ? 'ieg-badge-success' : ($displayStatus === 'Flagged' ? 'ieg-badge-danger' : 'ieg-badge-warning');
    $submissionDate = date('Y-m-d', strtotime($submission['submitted_at']));
    $gradeLabel = $submission['grade'] === null ? '—' : (string) $submission['grade'] . '%';
    $similarityLabel = $submission['similarity'] === null ? '—' : (string) $submission['similarity'] . '%';
    $note = $displayStatus === 'Flagged' ? 'Review the latest grade and similarity results.' : ($displayStatus === 'Pending' ? 'Awaiting completed grading and similarity results.' : 'Latest saved grading result.');
?>
<tr id="submission-<?= (int) $submission['id'] ?>" data-status="<?= htmlspecialchars($displayStatus, ENT_QUOTES, 'UTF-8') ?>" data-student="<?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?>">
    <td>#<?= (int) $submission['id'] ?></td>
    <td><?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
    <td><?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></td>
    <td>—</td>
    <td><?= htmlspecialchars($submissionDate, ENT_QUOTES, 'UTF-8') ?></td>
    <td><?= htmlspecialchars($gradeLabel, ENT_QUOTES, 'UTF-8') ?></td>
    <td><?= htmlspecialchars($similarityLabel, ENT_QUOTES, 'UTF-8') ?></td>
    <td><span class="ieg-badge <?= $statusClass ?>"><?= htmlspecialchars($displayStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
    <td><button type="button" class="ieg-btn ieg-btn-outline view-submission-btn"
        data-id="<?= (int) $submission['id'] ?>"
        data-student="<?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?>"
        data-title="<?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?>"
        data-course="—"
        data-date="<?= htmlspecialchars($submissionDate, ENT_QUOTES, 'UTF-8') ?>"
        data-grade="<?= htmlspecialchars($gradeLabel, ENT_QUOTES, 'UTF-8') ?>"
        data-similarity="<?= htmlspecialchars($similarityLabel, ENT_QUOTES, 'UTF-8') ?>"
        data-status="<?= htmlspecialchars($displayStatus, ENT_QUOTES, 'UTF-8') ?>"
        data-note="<?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?>">View Details</button></td>
</tr>
<?php endforeach; ?>
<?php if (!$submissionRows): ?><tr><td colspan="9">No submissions have been recorded yet.</td></tr><?php endif; ?>
</tbody>
                </table>

                <p
                    id="noSubmissionsMessage"
                    class="ieg-muted-note"
                    style="display: none;"
                >
                    No submissions match your search.
                </p>

            </div>

        </section>

    </main>
</div>

<!-- SUBMISSION DETAILS MODAL -->
<div id="submissionModal" class="ieg-modal" hidden>

    <div
        class="ieg-modal-content"
        role="dialog"
        aria-modal="true"
        aria-labelledby="submissionModalTitle"
    >

        <div class="ieg-modal-header">

            <h2 id="submissionModalTitle">
                Submission Details
            </h2>

            <button
                type="button"
                id="closeSubmissionModal"
                class="ieg-modal-close"
                aria-label="Close submission details"
            >
                &times;
            </button>

        </div>

        <div class="ieg-modal-info">

            <p><strong>ID:</strong> <span id="detailSubmissionId"></span></p>

            <p><strong>Student:</strong> <span id="detailStudent"></span></p>

            <p><strong>Essay:</strong> <span id="detailTitle"></span></p>

            <p><strong>Course:</strong> <span id="detailCourse"></span></p>

            <p><strong>Date:</strong> <span id="detailDate"></span></p>

            <p><strong>AI Grade:</strong> <span id="detailGrade"></span></p>

            <p><strong>Similarity:</strong> <span id="detailSimilarity"></span></p>

            <p><strong>Status:</strong> <span id="detailStatus"></span></p>

            <p><strong>Review Note:</strong> <span id="detailNote"></span></p>

        </div>

        <button
            type="button"
            id="submissionModalDone"
            class="ieg-btn ieg-btn-primary"
        >
            Done
        </button>

    </div>
</div>

<script src="../assets/js/admin/submissions.js"></script>

</body>
</html>
