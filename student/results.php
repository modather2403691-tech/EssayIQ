<?php
$pageTitle  = 'Essay results';
$pageDesc   = 'Your score, explanations for every criterion, feedback and an improved version of your essay.';
$activePage = 'progress';
require_once __DIR__ . '/../includes/_data.php';
require_once __DIR__ . '/../includes/gemini.php';
require_once __DIR__ . '/../includes/grading-service.php';

$submissionId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$sub = $submissionId ? student_get_submission($conn, $studentId, $submissionId) : null;

// Pick the newest submission when no id is given.
if (!$sub && !$submissionId) {
    $all = student_submissions($conn, $studentId);
    if ($all) { header('Location: results.php?id=' . (int) $all[0]['id']); exit; }
}
if (!$sub) {
    http_response_code(404);
    require __DIR__ . '/../includes/_header.php';
    echo '<div class="empty"><h3>No essay results yet</h3><p>Submit an essay to see your evaluation here. <a href="assignments.php">View assignments</a></p></div>';
    require __DIR__ . '/../includes/_footer.php';
    exit;
}

$flash = $_SESSION['student_flash'] ?? null;
unset($_SESSION['student_flash']);

// Actions: (re)run the AI evaluation, or generate an improved version.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    student_check_csrf();
    set_time_limit(240);
    $action = (string) ($_POST['action'] ?? '');
    try {
        if (!in_array($action, ['evaluate', 'revise'], true)) throw new RuntimeException('Unknown action.');
        if ($action === 'evaluate' && $sub['run_id']) throw new RuntimeException('This essay has already been evaluated.');
        if ($action === 'revise' && !$sub['run_id']) throw new RuntimeException('Evaluate the essay before requesting an improved version.');
        $payload = [
            'id' => $submissionId, 'essay_text' => $sub['essay_text'], 'assignment_title' => $sub['assignment_title'],
            'assignment_description' => $sub['assignment_description'], 'assignment_instructions' => $sub['assignment_instructions'],
            'max_score' => (float) $sub['assignment_max'],
        ];
        $previous = $action === 'revise' ? student_feedback_items($conn, (int) $sub['run_id']) : [];
        $result = essayiq_gemini_evaluate($payload, $action === 'revise', $previous);
        essayiq_ai_persist_evaluation($conn, $payload, $result, $action, $studentId);
        if ($action === 'evaluate') {
            $upd = $conn->prepare("UPDATE submissions SET status = 'AI Evaluated' WHERE id = ?");
            $upd->bind_param('i', $submissionId);
            $upd->execute();
            $upd->close();
        }
        $_SESSION['student_flash'] = ['type' => 'ok', 'text' => $action === 'evaluate' ? 'Your essay has been evaluated.' : 'An improved version was generated. Your original essay was not changed.'];
    } catch (Throwable $ex) {
        error_log('EssayIQ student AI action failed: ' . $ex->getMessage());
        $_SESSION['student_flash'] = ['type' => 'error', 'text' => $ex instanceof RuntimeException ? $ex->getMessage() : 'The request could not be completed.'];
    }
    header('Location: results.php?id=' . $submissionId);
    exit;
}

$criteria = student_criteria($conn, $sub['run_id'] ? (int) $sub['run_id'] : null);
$feedback = student_feedback_items($conn, $sub['run_id'] ? (int) $sub['run_id'] : null);
$revision = $sub['run_id'] ? student_latest_revision($conn, $submissionId) : null;
$otherSubs = array_filter(student_submissions($conn, $studentId), fn($r) => (int) $r['id'] !== $submissionId && $r['score'] !== null);
$percent = $sub['percent'];
require __DIR__ . '/../includes/_header.php';
?>

<div class="page-head reveal">
  <div><h1>Essay results</h1><p>Understand your score, see where marks were gained or lost, and plan your next draft.</p></div>
  <div class="actions"><a href="assignments.php" class="btn btn-ghost">All assignments</a><a href="progress.php" class="btn btn-primary">View progress</a></div>
</div>

<?php if ($flash): ?>
  <div class="alert alert-<?php echo $flash['type'] === 'ok' ? 'ok' : ($flash['type'] === 'info' ? 'info' : 'error'); ?>" role="status"><?php echo e($flash['text']); ?></div>
<?php endif; ?>

<section class="result-overview glass reveal" aria-labelledby="resultTitle">
  <div>
    <span class="course"><?php echo e($sub['course_name'] ?? 'General'); ?></span>
    <h2 id="resultTitle"><?php echo e($sub['assignment_title']); ?></h2>
    <p class="sub">Submitted <?php echo e(date('M j, Y', strtotime($sub['submitted_at']))); ?> &middot; <?php echo (int) $sub['words']; ?> words</p>
    <?php if ($sub['run_id']): ?><span class="review-note"><?php echo e(student_review_label($sub['review_status'])); ?></span><?php endif; ?>
  </div>
  <?php if ($sub['score'] !== null): ?>
    <div class="result-score" aria-label="Score <?php echo e(student_num($sub['score'])); ?> out of <?php echo e(student_num($sub['max'])); ?>"><strong><?php echo e(student_num($sub['score'])); ?></strong><span>/ <?php echo e(student_num($sub['max'])); ?></span></div>
    <div class="result-grade"><span class="muted-note">Grade</span><strong><?php echo e(student_letter_grade($percent)); ?></strong></div>
  <?php else: ?>
    <div class="result-grade"><span class="muted-note">Status</span><strong>Not evaluated yet</strong></div>
  <?php endif; ?>
</section>

<?php if (!$sub['run_id']): ?>
  <section class="glass panel reveal panel-spaced">
    <h2>Evaluation pending</h2>
    <p class="sub">Your essay is saved. The AI evaluation has not run yet (it may have been unavailable when you submitted).</p>
    <form method="post" action="results.php" class="form-actions-inline">
      <input type="hidden" name="csrf_token" value="<?php echo e($studentCsrf); ?>">
      <input type="hidden" name="id" value="<?php echo (int) $submissionId; ?>">
      <input type="hidden" name="action" value="evaluate">
      <button type="submit" class="btn btn-primary">Run AI evaluation now</button>
      <span class="hint">This can take up to a minute.</span>
    </form>
  </section>
<?php else: ?>
  <div class="grid-2 panel-spaced">
    <section class="glass panel reveal" aria-labelledby="rubricTitle">
      <div class="panel-head"><div><h2 id="rubricTitle">Why you received this score</h2><p class="sub">Each criterion is worth 20 points</p></div></div>
      <div class="result-bars">
        <?php foreach ($criteria as $c): ?>
          <div class="crit" style="--v: <?php echo (int) $c['percent']; ?>">
            <div class="crit-row"><span><?php echo e($c['criterion_name']); ?></span><b><?php echo e(student_num($c['score'])); ?> / <?php echo e(student_num($c['max_score'])); ?></b></div>
            <div class="bar" role="progressbar" aria-label="<?php echo e($c['criterion_name']); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $c['percent']; ?>"><i></i></div>
            <p class="crit-why"><?php echo e($c['explanation']); ?></p>
            <?php if (trim((string) $c['evidence']) !== ''): ?><p class="crit-evidence">From your essay: &ldquo;<?php echo e($c['evidence']); ?>&rdquo;</p><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="glass panel reveal" aria-labelledby="overallTitle">
      <h2 id="overallTitle">Overall explanation</h2>
      <p class="tip"><?php echo e($sub['overall_explanation']); ?></p>
      <?php if ($sub['confidence_percent'] !== null): ?><p class="muted-note">AI confidence: <?php echo e(student_num($sub['confidence_percent'])); ?>%. AI evaluation is a guide, not a final grade.</p><?php endif; ?>
      <?php if (!empty($sub['review_note'])): ?><h3 class="next-step-title">Reviewer note<?php echo $sub['reviewer_name'] ? ' from ' . e($sub['reviewer_name']) : ''; ?></h3><p class="tip"><?php echo e($sub['review_note']); ?></p><?php endif; ?>
      <?php if ($sub['grade'] !== null && $sub['overall_score'] !== null && (float) $sub['grade'] !== (float) $sub['overall_score']): ?><p class="muted-note">Instructor-recorded grade: <b><?php echo e(student_num($sub['grade'])); ?></b></p><?php endif; ?>
    </section>
  </div>

  <section class="glass panel reveal panel-spaced" aria-labelledby="fbTitle">
    <div class="panel-head"><div><h2 id="fbTitle">Your essay with feedback</h2><p class="sub">Highlighted passages match the numbered notes below. This is your original text.</p></div></div>
    <div class="essay-view"><?php echo student_highlight_essay((string) $sub['essay_text'], $feedback); ?></div>
  </section>

  <?php if ($feedback): ?>
  <section class="glass panel reveal panel-spaced" aria-labelledby="fbListTitle">
    <h2 id="fbListTitle">Mistakes and suggestions</h2>
    <ol class="fb-list">
      <?php foreach ($feedback as $i => $f): ?>
        <li class="fb-item" id="fb-<?php echo $i + 1; ?>">
          <header><span class="pill <?php echo $f['severity'] === 'issue' ? 'pill-submitted' : 'pill-open'; ?>">#<?php echo $i + 1; ?> &middot; <?php echo e($f['category']); ?></span><small class="muted-note"><?php echo e(ucfirst($f['severity'])); ?></small></header>
          <?php if (trim((string) $f['excerpt']) !== ''): ?><blockquote><?php echo e($f['excerpt']); ?></blockquote><?php endif; ?>
          <p><?php echo e($f['explanation']); ?></p>
          <?php if (trim((string) $f['suggestion']) !== ''): ?><p class="fix"><b>Try:</b> <?php echo e($f['suggestion']); ?></p><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>

  <section class="glass panel reveal panel-spaced" aria-labelledby="cmpTitle">
    <div class="panel-head"><div><h2 id="cmpTitle">Original vs improved version</h2><p class="sub">The AI can suggest an improved draft. Your original essay is never replaced.</p></div></div>
    <?php if ($revision): ?>
      <p class="muted-note"><?php echo e($revision['change_summary'] ?: 'AI-suggested improvements.'); ?>
        <?php if ($revision['overall_score'] !== null): ?> Improved version scored <b><?php echo e(student_num($revision['overall_score'])); ?> / <?php echo e(student_num($revision['max_score'])); ?></b> by the same rubric.<?php endif; ?></p>
      <h3 class="next-step-title">What changed <small class="muted-note">(<del>removed</del> / <ins>added</ins>)</small></h3>
      <div class="diff-box"><?php echo student_word_diff_html((string) $sub['essay_text'], (string) $revision['revised_text']); ?></div>
      <h3 class="next-step-title">Improved version</h3>
      <div class="essay-view"><?php echo nl2br(e($revision['revised_text']), false); ?></div>
      <p class="hint">Use this as a model for learning. Rewrite passages in your own words rather than copying them.</p>
    <?php endif; ?>
    <form method="post" action="results.php" class="form-actions-inline">
      <input type="hidden" name="csrf_token" value="<?php echo e($studentCsrf); ?>">
      <input type="hidden" name="id" value="<?php echo (int) $submissionId; ?>">
      <input type="hidden" name="action" value="revise">
      <button type="submit" class="btn btn-ghost"><?php echo $revision ? 'Generate a new improved version' : 'Generate an improved version'; ?></button>
      <span class="hint">Takes up to a minute.</span>
    </form>
  </section>
<?php endif; ?>

<?php if ($otherSubs): ?>
<section class="glass panel reveal panel-spaced" aria-labelledby="otherResultsTitle">
  <div class="panel-head"><div><h2 id="otherResultsTitle">Other evaluated essays</h2></div></div>
  <div class="rows">
    <?php foreach ($otherSubs as $o): ?>
      <a class="row" href="results.php?id=<?php echo (int) $o['id']; ?>"><span class="row-main"><strong><?php echo e($o['assignment_title']); ?></strong><small><?php echo e($o['course_name'] ?? 'General'); ?> &middot; <?php echo e(date('M j', strtotime($o['submitted_at']))); ?></small></span><span class="score"><?php echo e(student_num($o['score'])); ?><small> / <?php echo e(student_num($o['max'])); ?></small></span><span class="btn btn-ghost btn-sm">View</span></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/_footer.php'; ?>
