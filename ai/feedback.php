<?php
require_once __DIR__ . '/../includes/ai-auth.php';

$availableSubmissions = essayiq_ai_list_submissions($conn);
$requestedSubmissionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$feedbackSubmission = $requestedSubmissionId ? essayiq_ai_get_submission($conn, $requestedSubmissionId) : null;
if (!$requestedSubmissionId && $availableSubmissions) {
    foreach ($availableSubmissions as $candidate) {
        if ($candidate['grading_run_id']) { $requestedSubmissionId = (int) $candidate['id']; break; }
    }
    if (!$requestedSubmissionId) $requestedSubmissionId = (int) $availableSubmissions[0]['id'];
    $feedbackSubmission = essayiq_ai_get_submission($conn, $requestedSubmissionId);
}
$feedbackCriteria = $feedbackSubmission ? essayiq_ai_get_criteria($conn, $feedbackSubmission['grading_run_id'] ? (int) $feedbackSubmission['grading_run_id'] : null) : [];
$feedbackItems = $feedbackSubmission ? essayiq_ai_get_feedback_items($conn, $feedbackSubmission['grading_run_id'] ? (int) $feedbackSubmission['grading_run_id'] : null) : [];
$essayText = (string) ($feedbackSubmission['essay_text'] ?? '');
$essayHtml = '';
$essayCursor = 0;
$categoryClasses = ['grammar' => 'ai-feedback-grammar', 'style' => 'ai-feedback-style', 'sentence structure' => 'ai-feedback-structure', 'content' => 'ai-feedback-content'];
foreach ($feedbackItems as $feedbackItem) {
    if ($feedbackItem['start_offset'] === null || $feedbackItem['end_offset'] === null) continue;
    $start = (int) $feedbackItem['start_offset'];
    $end = (int) $feedbackItem['end_offset'];
    if ($start < $essayCursor || $end <= $start || $end > strlen($essayText)) continue;
    $essayHtml .= htmlspecialchars(substr($essayText, $essayCursor, $start - $essayCursor), ENT_QUOTES, 'UTF-8');
    $category = (string) $feedbackItem['category'];
    $categoryKey = strtolower($category);
    $className = $categoryClasses[$categoryKey] ?? '';
    $feedbackText = trim($feedbackItem['explanation'] . ' ' . ($feedbackItem['suggestion'] ?? ''));
    $excerpt = substr($essayText, $start, $end - $start);
    $essayHtml .= '<button class="ai-feedback-highlight ' . $className . '" type="button" data-category="' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '" data-feedback="' . htmlspecialchars($feedbackText, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8') . '</button>';
    $essayCursor = $end;
}
$essayHtml .= htmlspecialchars(substr($essayText, $essayCursor), ENT_QUOTES, 'UTF-8');
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        AI Feedback - EssayIQ    </title>

            <link rel="stylesheet" href="/EssayIQ/assets/css/admin.css?v=4">
        <link rel="stylesheet" href="/EssayIQ/assets/css/ai.css?v=4">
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
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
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
<main class="ai-main" id="main">
  <a class="ai-back" href="/EssayIQ/ai/grading.php">← Back to AI Grading</a>
  <?php if ($feedbackSubmission): ?>
    <?php
      $feedbackScore = $feedbackSubmission['overall_score'] === null ? '—' : (string) $feedbackSubmission['overall_score'];
      $feedbackMax = $feedbackSubmission['max_score'] ? (string) $feedbackSubmission['max_score'] : '100';
      $feedbackCategories = array_values(array_unique(array_column($feedbackItems, 'category')));
      $strengths = [];
      $improvements = [];
      foreach ($feedbackCriteria as $criterion) {
          $ratio = (float) $criterion['score'] / max(0.01, (float) $criterion['max_score']);
          if ($ratio >= 0.8) $strengths[] = $criterion['criterion_name'];
          elseif ($ratio < 0.65) $improvements[] = $criterion['criterion_name'];
      }
    ?>
    <header class="ai-heading"><div><span class="ai-eyebrow">ESSAYIQ / AI FEEDBACK</span><h1>Interactive Essay Feedback</h1><p><?= htmlspecialchars($feedbackSubmission['student_name'] . ' · ' . $feedbackSubmission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></p></div><span class="ai-demo-tag">Saved Feedback</span></header>
    <section class="ai-stats ai-stats-feedback"><article class="ai-stat"><small>Overall grade</small><strong><?= htmlspecialchars($feedbackScore . '/' . $feedbackMax, ENT_QUOTES, 'UTF-8') ?></strong><p>Saved evaluation score</p></article><article class="ai-stat"><small>Feedback items</small><strong><?= count($feedbackItems) ?></strong><p>Stored feedback records</p></article></section>
    <section class="ai-two-column">
      <article class="ai-panel"><div class="ai-panel-heading"><div><span class="ai-section-label">INTERACTIVE ESSAY</span><h2>Highlighted review</h2></div><span class="ai-status <?= $feedbackSubmission['overall_score'] !== null ? 'ai-status-graded' : '' ?>"><?= $feedbackSubmission['overall_score'] !== null ? 'Reviewed' : 'Awaiting review' ?></span></div><p class="ai-muted">Select a highlighted phrase to view its saved category and suggestion.</p>
        <div class="ai-essay-text" aria-label="Essay with saved feedback highlights"><?= $essayHtml !== '' ? $essayHtml : '<span class="ai-muted">No essay text is available.</span>' ?></div>
        <div class="ai-feedback-explanation" id="ai-feedback-explanation" aria-live="polite">Select a highlighted phrase to view feedback.</div>
      </article>
      <article class="ai-panel"><span class="ai-section-label">FEEDBACK LEGEND</span><h2>Review categories</h2><div class="ai-feedback-legend">
        <?php foreach ($feedbackCategories as $category): $categoryClass = $categoryClasses[strtolower($category)] ?? ''; ?>
          <span class="<?= htmlspecialchars(str_replace('ai-feedback-', 'ai-legend-', $categoryClass), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endforeach; ?>
      </div><p class="ai-muted">Only stored feedback is shown here. Similarity and grading results remain subject to human review.</p></article>
    </section>
    <section class="ai-panel"><div class="ai-panel-heading"><div><span class="ai-section-label">SUMMARY</span><h2>Review summary</h2></div></div><div class="ai-feedback-columns"><div><h3>Stronger criteria</h3><ul><?php foreach ($strengths as $item): ?><li><?= htmlspecialchars($item, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?><?php if (!$strengths): ?><li>No saved strengths identified.</li><?php endif; ?></ul></div><div><h3>Areas to improve</h3><ul><?php foreach ($improvements as $item): ?><li><?= htmlspecialchars($item, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?><?php if (!$improvements): ?><li>No saved improvement criteria identified.</li><?php endif; ?></ul></div></div>
      <?php if ($feedbackItems): ?><div class="ai-feedback-columns"><?php foreach ($feedbackItems as $item): ?><div><h3><?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($item['explanation'], ENT_QUOTES, 'UTF-8') ?></p><?php if ($item['suggestion']): ?><p><strong>Suggestion:</strong> <?= htmlspecialchars($item['suggestion'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
    </section>
    <nav class="ai-panel ai-nav-links" aria-label="Feedback navigation"><a class="ai-action" href="/EssayIQ/ai/explainable-grading.php?id=<?= (int) $feedbackSubmission['id'] ?>">Explain this score →</a><a class="ai-action" href="/EssayIQ/ai/essay-comparison.php?id=<?= (int) $feedbackSubmission['id'] ?>">Compare before and after →</a></nav>
  <?php else: ?>
    <section class="ai-panel"><h1>Interactive Essay Feedback</h1><p class="ai-muted">No submission is available to this account yet.</p></section>
  <?php endif; ?>
</main></div></div><script src="/EssayIQ/assets/js/ai/common.js?v=1" defer></script></body></html>
