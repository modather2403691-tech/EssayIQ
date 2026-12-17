<?php
require_once __DIR__ . '/../includes/ai-auth.php';

$availableSubmissions = essayiq_ai_list_submissions($conn);
$requestedSubmissionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$comparisonSubmission = $requestedSubmissionId ? essayiq_ai_get_submission($conn, $requestedSubmissionId) : null;
if (!$requestedSubmissionId && $availableSubmissions) {
    foreach ($availableSubmissions as $candidate) {
        if ($candidate['grading_run_id']) { $requestedSubmissionId = (int) $candidate['id']; break; }
    }
    if (!$requestedSubmissionId) $requestedSubmissionId = (int) $availableSubmissions[0]['id'];
    $comparisonSubmission = essayiq_ai_get_submission($conn, $requestedSubmissionId);
}
$essayRevision = null;
$beforeRun = null;
$afterRun = null;
$beforeCriteria = [];
$afterCriteria = [];
if ($comparisonSubmission) {
    $submissionId = (int) $comparisonSubmission['id'];
    $revisionQuery = $conn->prepare('SELECT id, original_text, revised_text, change_summary FROM essay_revisions WHERE submission_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $revisionQuery->bind_param('i', $submissionId);
    $revisionQuery->execute();
    $essayRevision = $revisionQuery->get_result()->fetch_assoc() ?: null;
    $revisionQuery->close();

    $beforeQuery = $conn->prepare("SELECT id, overall_score, max_score FROM grading_runs WHERE submission_id = ? AND essay_revision_id IS NULL AND status = 'completed' ORDER BY created_at DESC, id DESC LIMIT 1");
    $beforeQuery->bind_param('i', $submissionId);
    $beforeQuery->execute();
    $beforeRun = $beforeQuery->get_result()->fetch_assoc() ?: null;
    $beforeQuery->close();

    if ($essayRevision) {
        $revisionId = (int) $essayRevision['id'];
        $afterQuery = $conn->prepare("SELECT id, overall_score, max_score FROM grading_runs WHERE submission_id = ? AND essay_revision_id = ? AND status = 'completed' ORDER BY created_at DESC, id DESC LIMIT 1");
        $afterQuery->bind_param('ii', $submissionId, $revisionId);
        $afterQuery->execute();
        $afterRun = $afterQuery->get_result()->fetch_assoc() ?: null;
        $afterQuery->close();
    }
    $beforeCriteria = essayiq_ai_get_criteria($conn, $beforeRun ? (int) $beforeRun['id'] : null);
    $afterCriteria = essayiq_ai_get_criteria($conn, $afterRun ? (int) $afterRun['id'] : null);
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Essay Comparison - EssayIQ    </title>

            <link rel="stylesheet" href="/EssayIQ/assets/css/admin.css?v=4">
        <link rel="stylesheet" href="/EssayIQ/assets/css/ai.css?v=3">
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
<div class="ai-module"><div class="ai-layout">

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
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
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
<main class="ai-main" id="main">
  <?php if ($comparisonSubmission): ?>
    <?php
      $beforeMap = [];
      foreach ($beforeCriteria as $criterion) $beforeMap[$criterion['criterion_key']] = $criterion;
      $afterMap = [];
      foreach ($afterCriteria as $criterion) $afterMap[$criterion['criterion_key']] = $criterion;
      $beforePercent = $beforeRun && (float) $beforeRun['max_score'] > 0 ? ((float) $beforeRun['overall_score'] / (float) $beforeRun['max_score']) * 100 : null;
      $afterPercent = $afterRun && (float) $afterRun['max_score'] > 0 ? ((float) $afterRun['overall_score'] / (float) $afterRun['max_score']) * 100 : null;
      $overallDelta = $beforePercent !== null && $afterPercent !== null ? $afterPercent - $beforePercent : null;
      $originalText = $essayRevision['original_text'] ?? $comparisonSubmission['essay_text'];
      $revisedText = $essayRevision['revised_text'] ?? '';
    ?>
    <a class="ai-back" href="/EssayIQ/ai/feedback.php?id=<?= (int) $comparisonSubmission['id'] ?>">← Back to feedback</a>
    <header class="ai-heading"><div><span class="ai-eyebrow">ESSAYIQ / WRITING IMPROVEMENT</span><h1>Before and after comparison</h1><p><?= htmlspecialchars($comparisonSubmission['student_name'] . ' · ' . $comparisonSubmission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></p></div><span class="ai-demo-tag">Saved revision comparison</span></header>
    <?php if ($essayRevision): ?>
      <section class="ai-panel"><div class="ai-panel-heading"><div><span class="ai-section-label">ESSAY COMPARISON</span><h2>Original vs revised version</h2></div><span class="ai-muted"><?= htmlspecialchars($essayRevision['change_summary'] ?: 'Revision saved for this submission.', ENT_QUOTES, 'UTF-8') ?></span></div><div class="ai-comparison-grid"><article class="ai-comparison-card"><h3>Original version <span class="ai-change-old">Before</span></h3><p><?= nl2br(htmlspecialchars($originalText, ENT_QUOTES, 'UTF-8')) ?></p></article><article class="ai-comparison-card"><h3>Revised version <span class="ai-change-new">After</span></h3><p><?= nl2br(htmlspecialchars($revisedText, ENT_QUOTES, 'UTF-8')) ?></p></article></div></section>
      <section class="ai-panel"><div class="ai-panel-heading"><div><span class="ai-section-label">SCORE COMPARISON</span><h2>Measured improvement</h2></div><strong class="ai-improvement"><?= $overallDelta === null ? 'Awaiting both evaluations' : (($overallDelta >= 0 ? '+' : '') . number_format($overallDelta, 1) . ' percentage points') ?></strong></div>
        <div class="ai-comparison-table"><div class="ai-comparison-row ai-comparison-header"><span>Criterion</span><span>Before</span><span>After</span><span>Change</span></div>
          <?php foreach (array_unique(array_merge(array_keys($beforeMap), array_keys($afterMap))) as $key): $before = $beforeMap[$key] ?? null; $after = $afterMap[$key] ?? null; $beforeValue = $before ? (float) $before['score'] : null; $afterValue = $after ? (float) $after['score'] : null; $delta = $beforeValue !== null && $afterValue !== null ? $afterValue - $beforeValue : null; ?>
            <div class="ai-comparison-row"><strong><?= htmlspecialchars(($after['criterion_name'] ?? $before['criterion_name']), ENT_QUOTES, 'UTF-8') ?></strong><span><?= $before ? htmlspecialchars((string) $beforeValue, ENT_QUOTES, 'UTF-8') . '/' . htmlspecialchars((string) $before['max_score'], ENT_QUOTES, 'UTF-8') : '—' ?></span><span><?= $after ? htmlspecialchars((string) $afterValue, ENT_QUOTES, 'UTF-8') . '/' . htmlspecialchars((string) $after['max_score'], ENT_QUOTES, 'UTF-8') : '—' ?></span><span class="<?= $delta !== null && $delta >= 0 ? 'ai-change-positive' : '' ?>"><?= $delta === null ? '—' : (($delta >= 0 ? '+' : '') . number_format($delta, 1)) ?></span></div>
          <?php endforeach; ?>
          <div class="ai-comparison-row ai-comparison-total"><strong>Overall</strong><span><?= $beforeRun ? htmlspecialchars((string) $beforeRun['overall_score'], ENT_QUOTES, 'UTF-8') . '/' . htmlspecialchars((string) $beforeRun['max_score'], ENT_QUOTES, 'UTF-8') : '—' ?></span><span><?= $afterRun ? htmlspecialchars((string) $afterRun['overall_score'], ENT_QUOTES, 'UTF-8') . '/' . htmlspecialchars((string) $afterRun['max_score'], ENT_QUOTES, 'UTF-8') : '—' ?></span><span><?= $overallDelta === null ? '—' : (($overallDelta >= 0 ? '+' : '') . number_format($overallDelta, 1)) ?></span></div>
        </div>
      </section>
    <?php else: ?>
      <section class="ai-panel"><h2>No revision saved yet</h2><p class="ai-muted">A before-and-after comparison will appear after a revised essay is stored.</p><div class="ai-essay-text"><?= nl2br(htmlspecialchars($originalText, ENT_QUOTES, 'UTF-8')) ?></div></section>
    <?php endif; ?>
    <nav class="ai-panel ai-nav-links"><a class="ai-action" href="/EssayIQ/ai/explainable-grading.php?id=<?= (int) $comparisonSubmission['id'] ?>">View transparent grade calculation →</a><a class="ai-action" href="/EssayIQ/ai/grading.php">Return to grading dashboard →</a></nav>
  <?php else: ?>
    <section class="ai-panel"><h1>Before and After Comparison</h1><p class="ai-muted">No submission is available to this account yet.</p></section>
  <?php endif; ?>
</main></div></div></body></html>
