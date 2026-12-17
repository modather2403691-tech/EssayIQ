<?php
require_once __DIR__ . '/../includes/ai-auth.php';

$availableSubmissions = essayiq_ai_list_submissions($conn);
$requestedSubmissionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$explanationSubmission = $requestedSubmissionId ? essayiq_ai_get_submission($conn, $requestedSubmissionId) : null;
if (!$requestedSubmissionId && $availableSubmissions) {
    foreach ($availableSubmissions as $candidate) {
        if ($candidate['grading_run_id']) { $requestedSubmissionId = (int) $candidate['id']; break; }
    }
    if (!$requestedSubmissionId) $requestedSubmissionId = (int) $availableSubmissions[0]['id'];
    $explanationSubmission = essayiq_ai_get_submission($conn, $requestedSubmissionId);
}
$explanationCriteria = $explanationSubmission ? essayiq_ai_get_criteria($conn, $explanationSubmission['grading_run_id'] ? (int) $explanationSubmission['grading_run_id'] : null) : [];
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Explainable AI Grading - EssayIQ    </title>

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
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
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
<main class="ai-main" id="main">
  <?php if ($explanationSubmission): ?>
    <?php
      $score = $explanationSubmission['overall_score'] === null ? null : (float) $explanationSubmission['overall_score'];
      $maxScore = $explanationSubmission['max_score'] ? (float) $explanationSubmission['max_score'] : 100.0;
      $scorePercent = $score === null ? 0 : min(100, max(0, ($score / max(0.01, $maxScore)) * 100));
    ?>
    <a class="ai-back" href="/EssayIQ/ai/feedback.php?id=<?= (int) $explanationSubmission['id'] ?>">← Back to feedback</a>
    <header class="ai-heading"><div><span class="ai-eyebrow">ESSAYIQ / EXPLAINABLE AI</span><h1>Why this essay received <?= $score === null ? 'no score yet' : htmlspecialchars((string) $score . '/' . $maxScore, ENT_QUOTES, 'UTF-8') ?></h1><p><?= htmlspecialchars($explanationSubmission['student_name'] . ' · ' . $explanationSubmission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></p></div><span class="ai-demo-tag">Saved score explanation</span></header>
    <section class="ai-dashboard-grid">
      <article class="ai-panel"><span class="ai-section-label">OVERALL SCORE BREAKDOWN</span><div class="ai-overview-score"><div class="ai-score-ring" style="--score:<?= number_format($scorePercent, 2, '.', '') ?>"><strong><?= $score === null ? '—' : htmlspecialchars((string) $score, ENT_QUOTES, 'UTF-8') ?></strong><span>/<?= htmlspecialchars((string) $maxScore, ENT_QUOTES, 'UTF-8') ?></span></div><div><h3>Overall score</h3><p><?= htmlspecialchars($explanationSubmission['overall_explanation'] ?: 'No overall explanation is saved yet.', ENT_QUOTES, 'UTF-8') ?></p></div></div><p class="ai-muted">A score explanation shows the saved rubric reasoning. An instructor should review the result.</p></article>
      <article class="ai-panel"><span class="ai-section-label">CRITERION WEIGHTS</span><h2>How the score is calculated</h2><div class="ai-score-breakdown">
        <?php foreach ($explanationCriteria as $criterion): ?><div><span class="ai-weight"><?= htmlspecialchars($criterion['criterion_name'], ENT_QUOTES, 'UTF-8') ?></span><strong><?= htmlspecialchars((string) $criterion['weight_percent'], ENT_QUOTES, 'UTF-8') ?>%</strong></div><?php endforeach; ?>
        <?php if (!$explanationCriteria): ?><p class="ai-muted">No rubric criteria have been saved for this evaluation.</p><?php endif; ?>
      </div></article>
    </section>
    <section class="ai-panel"><div class="ai-panel-heading"><div><span class="ai-section-label">RUBRIC EXPLANATIONS</span><h2>Criterion-by-criterion reasoning</h2></div></div><div class="ai-explanation-grid">
      <?php foreach ($explanationCriteria as $criterion): $criterionMax = max(0.01, (float) $criterion['max_score']); $progress = min(100, max(0, ((float) $criterion['score'] / $criterionMax) * 100)); ?>
        <article class="ai-explanation-card"><div class="ai-criterion-heading"><strong><?= htmlspecialchars($criterion['criterion_name'], ENT_QUOTES, 'UTF-8') ?></strong><span><?= htmlspecialchars((string) $criterion['score'], ENT_QUOTES, 'UTF-8') ?>/<?= htmlspecialchars((string) $criterionMax, ENT_QUOTES, 'UTF-8') ?></span></div><div class="ai-progress"><span style="width:<?= number_format($progress, 2, '.', '') ?>%"></span></div><p><?= htmlspecialchars($criterion['explanation'], ENT_QUOTES, 'UTF-8') ?></p><?php if ($criterion['evidence']): ?><p class="ai-muted"><strong>Evidence:</strong> <?= htmlspecialchars($criterion['evidence'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?></article>
      <?php endforeach; ?>
      <?php if (!$explanationCriteria): ?><p class="ai-muted">No criterion reasoning has been saved for this essay.</p><?php endif; ?>
    </div></section>
    <nav class="ai-panel ai-nav-links"><a class="ai-action" href="/EssayIQ/ai/essay-comparison.php?id=<?= (int) $explanationSubmission['id'] ?>">Compare before and after →</a><a class="ai-action" href="/EssayIQ/ai/grading.php">Return to grading dashboard →</a></nav>
  <?php else: ?>
    <section class="ai-panel"><h1>Explainable AI Grading</h1><p class="ai-muted">No submission is available to this account yet.</p></section>
  <?php endif; ?>
</main></div></div></body></html>
