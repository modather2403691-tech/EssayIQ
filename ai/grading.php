<?php
require_once __DIR__ . '/../includes/ai-auth.php';

$isAdminReviewer = ($_SESSION['user_role'] ?? '') === 'admin';
if ($isAdminReviewer && empty($_SESSION['admin_review_csrf_token'])) {
    $_SESSION['admin_review_csrf_token'] = bin2hex(random_bytes(32));
}

$aiSubmissions = essayiq_ai_list_submissions($conn);
$evaluatedCount = 0;
$scoreTotal = 0.0;
$confidenceValues = [];
$selectedEvaluation = null;
foreach ($aiSubmissions as &$submission) {
    $submission['criteria'] = [];
    if ($submission['grading_run_id']) {
        foreach (essayiq_ai_get_criteria($conn, (int) $submission['grading_run_id']) as $criterion) {
            $submission['criteria'][$criterion['criterion_name']] = [
                (float) $criterion['score'],
                (float) $criterion['max_score'],
                $criterion['explanation'],
            ];
        }
    }
    if ($submission['overall_score'] !== null) {
        $evaluatedCount++;
        $scoreTotal += (float) $submission['overall_score'];
        if ($submission['confidence_percent'] !== null) $confidenceValues[] = (float) $submission['confidence_percent'];
        if ($selectedEvaluation === null) $selectedEvaluation = $submission;
    }
}
unset($submission);
if ($selectedEvaluation === null && $aiSubmissions) $selectedEvaluation = $aiSubmissions[0];
$averageScore = $evaluatedCount ? $scoreTotal / $evaluatedCount : 0;
$averageConfidence = $confidenceValues ? array_sum($confidenceValues) / count($confidenceValues) : null;
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        AI Grading Dashboard - EssayIQ    </title>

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
<div class="ai-module">
  <div class="ai-layout">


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
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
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
    <main class="ai-main" id="main" data-ai-csrf="<?= htmlspecialchars($_SESSION['ai_csrf_token'], ENT_QUOTES, 'UTF-8') ?>" data-selected-submission="<?= $selectedEvaluation ? (int) $selectedEvaluation['id'] : '' ?>" data-admin-review-csrf="<?= $isAdminReviewer ? htmlspecialchars($_SESSION['admin_review_csrf_token'], ENT_QUOTES, 'UTF-8') : '' ?>">
  <header class="ai-heading">
    <div><span class="ai-eyebrow">ESSAYIQ / AI MODULE</span><h1>AI Grading Dashboard</h1><p>Review saved grading results and the criteria behind each score.</p></div>
    <span class="ai-demo-tag">Database Connected</span>
  </header>
  <section class="ai-stats" aria-label="Grading summary">
    <article class="ai-stat"><span class="ai-stat-icon ai-icon-blue" aria-hidden="true">▤</span><div><small>Evaluated essays</small><strong><?= $evaluatedCount ?></strong></div><p>Saved grading results</p></article>
    <article class="ai-stat"><span class="ai-stat-icon ai-icon-green" aria-hidden="true">✓</span><div><small>Average score</small><strong><?= $evaluatedCount ? number_format($averageScore, 1) . '/100' : '—' ?></strong></div><p>Across evaluated essays</p></article>
    <article class="ai-stat"><span class="ai-stat-icon ai-icon-purple" aria-hidden="true">◎</span><div><small>AI-reported confidence</small><strong><?= $averageConfidence === null ? '—' : number_format($averageConfidence, 1) . '%' ?></strong></div><p>Model estimate; not a calibrated probability</p></article>
    <article class="ai-stat"><span class="ai-stat-icon ai-icon-yellow" aria-hidden="true">◷</span><div><small>Submissions</small><strong><?= count($aiSubmissions) ?></strong></div><p>Available for review</p></article>
  </section>
  <section class="ai-panel" aria-labelledby="evaluation-title">
    <div class="ai-panel-heading"><div><span class="ai-section-label">AI ESSAY EVALUATION</span><h2 id="evaluation-title">Selected essay</h2></div>
      <span class="ai-status <?= $selectedEvaluation && $selectedEvaluation['overall_score'] !== null ? 'ai-status-graded' : '' ?>"><?= $selectedEvaluation && $selectedEvaluation['overall_score'] !== null ? 'Evaluated' : 'Awaiting evaluation' ?></span>
    </div>
    <?php if ($selectedEvaluation): ?>
      <?php
        $selectedScore = $selectedEvaluation['overall_score'] === null ? null : (float) $selectedEvaluation['overall_score'];
        $selectedMax = $selectedEvaluation['max_score'] ? (float) $selectedEvaluation['max_score'] : 100.0;
        $selectedDate = date('F j, Y', strtotime($selectedEvaluation['submitted_at']));
        $selectedSummary = $selectedEvaluation['overall_explanation'] ?: 'No saved evaluation explanation is available.';
      ?>
      <div class="ai-essay-meta">
        <div><small>Essay title</small><strong id="overview-title"><?= htmlspecialchars($selectedEvaluation['assignment_title'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><small>Student</small><strong id="overview-student"><?= htmlspecialchars($selectedEvaluation['student_name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><small>Course</small><strong id="overview-course">—</strong></div>
        <div><small>Assignment</small><strong id="overview-assignment"><?= htmlspecialchars($selectedEvaluation['assignment_title'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><small>Submission date</small><strong id="overview-date"><?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?></strong></div>
      </div>
      <div class="ai-evaluation-summary">
        <div class="ai-score-card"><span>Overall score</span><strong id="overview-score"><?= $selectedScore === null ? '—' : htmlspecialchars((string) $selectedScore, ENT_QUOTES, 'UTF-8') ?><small>/<?= htmlspecialchars((string) $selectedMax, ENT_QUOTES, 'UTF-8') ?></small></strong><b id="overview-letter">—</b></div>
        <div class="ai-summary-copy"><h3>Evaluation summary</h3><p id="overview-summary"><?= htmlspecialchars($selectedSummary, ENT_QUOTES, 'UTF-8') ?></p><div class="ai-confidence"><span>AI-reported confidence · not calibrated</span><strong id="overview-confidence"><?= $selectedEvaluation['confidence_percent'] === null ? '—' : htmlspecialchars((string) $selectedEvaluation['confidence_percent'], ENT_QUOTES, 'UTF-8') . '%' ?></strong><i><b style="width: <?= $selectedEvaluation['confidence_percent'] === null ? 0 : min(100, max(0, (float) $selectedEvaluation['confidence_percent'])) ?>%"></b></i></div></div>
      </div>
      <div class="ai-rubric ai-rubric-five" id="overview-criteria">
        <?php foreach ($selectedEvaluation['criteria'] as $name => $criterion): $criterionMax = max(0.01, (float) $criterion[1]); $progress = min(100, max(0, ((float) $criterion[0] / $criterionMax) * 100)); ?>
          <article class="ai-rubric-item"><div class="ai-rubric-label"><strong><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></strong><span><?= htmlspecialchars((string) $criterion[0], ENT_QUOTES, 'UTF-8') ?>/<?= htmlspecialchars((string) $criterionMax, ENT_QUOTES, 'UTF-8') ?></span></div><div class="ai-progress"><span style="width: <?= number_format($progress, 2, '.', '') ?>%"></span></div><p><?= htmlspecialchars($criterion[2], ENT_QUOTES, 'UTF-8') ?></p></article>
        <?php endforeach; ?>
        <?php if (!$selectedEvaluation['criteria']): ?><p class="ai-muted">No criterion breakdown has been saved for this submission.</p><?php endif; ?>
      </div>
      <nav class="ai-inline-actions" aria-label="Evaluation details">
        <button type="button" class="ai-primary-link" id="evaluate-essay">Evaluate with Gemini</button>
        <button type="button" class="ai-action" id="revise-essay">Create improved version</button>
        <a class="ai-primary-link" id="feedback-link" href="/EssayIQ/ai/feedback.php?id=<?= (int) $selectedEvaluation['id'] ?>">Open detailed feedback <span aria-hidden="true">→</span></a>
        <a class="ai-action" id="explanation-link" href="/EssayIQ/ai/explainable-grading.php?id=<?= (int) $selectedEvaluation['id'] ?>">View score explanation</a>
      </nav>
      <?php if ($isAdminReviewer): ?>
        <?php
          $reviewState = $selectedEvaluation['review_status'] ?? 'pending_review';
          $reviewLabels = ['pending_review' => 'Awaiting human review', 'approved' => 'Reviewed', 'changes_requested' => 'Follow-up requested'];
        ?>
        <section class="ai-review-panel" id="gradingReviewPanel" data-selected-run="<?= (int) ($selectedEvaluation['grading_run_id'] ?? 0) ?>" aria-labelledby="grading-review-title">
          <div class="ai-panel-heading">
            <div><span class="ai-section-label">ADMIN REVIEW</span><h3 id="grading-review-title">Human review record</h3></div>
          <span class="ai-status ai-review-status" id="gradingReviewStatus" data-state="<?= htmlspecialchars($reviewState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($reviewLabels[$reviewState] ?? 'Awaiting human review', ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <p class="ai-muted">The AI score is a recommendation. Recording a review decision does not change the student’s official grade.</p>
          <?php if (!empty($selectedEvaluation['reviewed_at'])): ?>
            <p class="ai-review-meta" id="gradingReviewMeta">Last reviewed by <?= htmlspecialchars($selectedEvaluation['reviewer_name'] ?: 'an administrator', ENT_QUOTES, 'UTF-8') ?> on <?= htmlspecialchars(date('M j, Y g:i A', strtotime($selectedEvaluation['reviewed_at'])), ENT_QUOTES, 'UTF-8') ?>.</p>
          <?php else: ?>
            <p class="ai-review-meta" id="gradingReviewMeta">No administrator review has been recorded.</p>
          <?php endif; ?>
          <?php if (!empty($selectedEvaluation['review_note'])): ?>
            <p class="ai-review-note" id="gradingReviewNote"><strong>Review note:</strong> <?= nl2br(htmlspecialchars($selectedEvaluation['review_note'], ENT_QUOTES, 'UTF-8')) ?></p>
          <?php else: ?>
            <p class="ai-review-note" id="gradingReviewNote" hidden></p>
          <?php endif; ?>
          <label class="ai-review-label" for="gradingReviewInput">Review note <span>(required when requesting follow-up)</span></label>
          <textarea class="ai-review-input" id="gradingReviewInput" rows="3" maxlength="2000" placeholder="Record what you checked or what needs follow-up."></textarea>
          <div class="ai-inline-actions">
            <button type="button" class="ai-primary-link" id="approveGradingReview" <?= empty($selectedEvaluation['grading_run_id']) ? 'disabled' : '' ?>>Mark as reviewed</button>
            <button type="button" class="ai-action" id="returnGradingReview" <?= empty($selectedEvaluation['grading_run_id']) ? 'disabled' : '' ?>>Request follow-up</button>
            <p class="ai-review-message" id="gradingReviewMessage" role="status" aria-live="polite"></p>
          </div>
        </section>
      <?php endif; ?>
    <?php else: ?>
      <p class="ai-muted">No submissions have been saved yet.</p>
    <?php endif; ?>
  </section>
  <section class="ai-panel" aria-labelledby="submissions-title">
    <div class="ai-panel-heading"><div><span class="ai-section-label">SUBMISSIONS</span><h2 id="submissions-title">Choose an evaluation</h2><p>Open a saved result or review a submission awaiting grading.</p></div><span id="ai-result-count" class="ai-count"><?= count($aiSubmissions) ?> essays</span></div>
    <div class="ai-toolbar"><label class="ai-search-label"><span class="ai-visually-hidden">Search essays</span><span class="ai-search-icon" aria-hidden="true">⌕</span><input type="search" id="ai-search" placeholder="Search essays..." autocomplete="off"></label><label class="ai-filter-label"><span class="ai-visually-hidden">Filter by status</span><select id="ai-status"><option value="all">All statuses</option><option value="evaluated">Evaluated</option><option value="pending">Awaiting evaluation</option></select></label><button type="button" class="ai-reset" id="ai-reset">Reset</button></div>
    <div class="ai-table-scroll"><table class="ai-table"><thead><tr><th>Essay</th><th>Student</th><th>Course</th><th>Score</th><th>Status</th><th><span class="ai-visually-hidden">Actions</span></th></tr></thead><tbody id="ai-essay-rows">
      <?php foreach ($aiSubmissions as $submission): ?>
        <?php
          $isEvaluated = $submission['overall_score'] !== null;
          $statusLabel = $isEvaluated ? 'evaluated' : 'pending';
          $reviewState = $submission['review_status'] ?? 'pending_review';
          $reviewLabels = ['pending_review' => 'Awaiting human review', 'approved' => 'Reviewed', 'changes_requested' => 'Follow-up requested'];
          $scoreValue = $isEvaluated ? (string) $submission['overall_score'] : '—';
          $maxValue = $submission['max_score'] ? (string) $submission['max_score'] : '100';
          $criteriaJson = htmlspecialchars(json_encode($submission['criteria'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
          $summaryValue = $submission['overall_explanation'] ?: 'No saved evaluation explanation is available.';
          $searchValue = htmlspecialchars(strtolower($submission['id'] . ' ' . $submission['student_name'] . ' ' . $submission['assignment_title']), ENT_QUOTES, 'UTF-8');
        ?>
        <tr data-id="<?= (int) $submission['id'] ?>" data-run-id="<?= (int) ($submission['grading_run_id'] ?? 0) ?>" data-review-status="<?= htmlspecialchars((string) ($submission['review_status'] ?? 'pending_review'), ENT_QUOTES, 'UTF-8') ?>" data-review-note="<?= htmlspecialchars((string) ($submission['review_note'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-reviewer="<?= htmlspecialchars((string) ($submission['reviewer_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-reviewed-at="<?= htmlspecialchars((string) ($submission['reviewed_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-status="<?= $statusLabel ?>" data-search="<?= $searchValue ?>" data-title="<?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?>" data-student="<?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?>" data-course="—" data-assignment="<?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?>" data-date="<?= htmlspecialchars(date('F j, Y', strtotime($submission['submitted_at'])), ENT_QUOTES, 'UTF-8') ?>" data-grade="<?= htmlspecialchars($scoreValue, ENT_QUOTES, 'UTF-8') ?>" data-max-score="<?= htmlspecialchars($maxValue, ENT_QUOTES, 'UTF-8') ?>" data-letter="—" data-confidence="<?= htmlspecialchars((string) ($submission['confidence_percent'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-summary="<?= htmlspecialchars($summaryValue, ENT_QUOTES, 'UTF-8') ?>" data-criteria="<?= $criteriaJson ?>">
          <td><span class="ai-id">#<?= (int) $submission['id'] ?></span><strong class="ai-title-cell"><?= htmlspecialchars($submission['assignment_title'], ENT_QUOTES, 'UTF-8') ?></strong></td>
          <td><?= htmlspecialchars($submission['student_name'], ENT_QUOTES, 'UTF-8') ?></td><td>—</td>
          <td class="ai-score-cell"><?= $isEvaluated ? htmlspecialchars($scoreValue . '/' . $maxValue, ENT_QUOTES, 'UTF-8') : '—' ?></td>
          <td><span class="ai-status <?= $isEvaluated ? 'ai-status-graded' : '' ?>"><?= $isEvaluated ? 'Evaluated' : 'Awaiting evaluation' ?></span><?php if ($isAdminReviewer && $isEvaluated): ?><br><span class="ai-status ai-review-status" data-state="<?= htmlspecialchars($reviewState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($reviewLabels[$reviewState] ?? 'Awaiting human review', ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></td>
          <td><button type="button" class="ai-preview" data-preview-id="<?= (int) $submission['id'] ?>">Preview <span aria-hidden="true">→</span></button></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <p id="ai-empty" class="ai-empty" hidden>No essays match your search.</p>
  </section>
</main>
  </div>
</div>
<script src="/EssayIQ/assets/js/ai/grading.js?v=3" defer></script>
</body>
</html>
