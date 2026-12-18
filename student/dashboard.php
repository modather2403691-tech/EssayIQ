<?php
$pageTitle  = 'Dashboard';
$pageDesc   = 'Your latest evaluation, upcoming deadlines and writing progress at a glance.';
$activePage = 'dashboard';
require __DIR__ . '/../includes/_header.php';

$assignments = student_assignments($conn, $studentId);
$subs = student_submissions($conn, $studentId);
$stats = student_stats($subs, $assignments);
$averages = student_criteria_averages($conn, $studentId);
$latest = null;
foreach ($subs as $s) { if ($s['score'] !== null) { $latest = $s; break; } }
$latestCriteria = $latest && $latest['run_id'] ? student_criteria($conn, (int) $latest['run_id']) : [];
$upcoming = array_values(array_filter($assignments, fn($a) => $a['status'] === 'open' && ($a['due'] === null || $a['due'] > time())));
$weakest = array_slice(array_reverse($averages, true), 0, 3, true);
$firstName = explode(' ', trim($student['name']))[0];
?>
<div class="page-head reveal"><div><h1>Welcome back, <?php echo e($firstName); ?></h1><p>Here is where your writing stands today and what to work on next.</p></div><div class="actions"><a href="submit-essay.php" class="btn btn-primary">Submit an essay</a><a href="assignments.php" class="btn btn-ghost">View assignments</a></div></div>

<a class="forum-entry-3d reveal" href="../forum/index.php">
  <span class="forum-entry-icon" aria-hidden="true">&#128172;</span>
  <span><strong>EssayIQ Community Forum</strong><small>Ask a question, share an idea, or help another writer.</small></span>
  <span class="forum-entry-arrow" aria-hidden="true">&#8594;</span>
</a>

<section class="stat-grid" aria-label="Summary">
  <article class="glass stat reveal"><small>Essays submitted</small><strong><?php echo (int) $stats['submitted']; ?></strong><span><?php echo (int) $stats['evaluated']; ?> evaluated &middot; <?php echo (int) $stats['assignments']; ?> assignments</span></article>
  <article class="glass stat reveal"><small>Average score</small><strong><?php echo $stats['average'] === null ? '-' : e(student_num($stats['average'])) . '%'; ?></strong><span><?php
    if ($stats['previous_delta'] === null) echo 'Average of your evaluated essays';
    else echo '<span class="' . ($stats['previous_delta'] >= 0 ? 'up' : '') . '">' . ($stats['previous_delta'] >= 0 ? '+' : '') . e(student_num($stats['previous_delta'])) . '</span> vs your previous essay'; ?></span></article>
  <article class="glass stat reveal"><small>Open assignments</small><strong><?php echo (int) $stats['open']; ?></strong><span><?php echo $upcoming ? e(due_label($upcoming[0]['due'])) . ' for the next one' : 'Nothing due right now'; ?></span></article>
  <article class="glass stat reveal"><small>Best score</small><strong><?php echo $stats['best'] === null ? '-' : e(student_num($stats['best'])) . '%'; ?></strong><span><a href="certifications.php">See achievements</a></span></article>
</section>

<div class="grid-2">
  <section class="glass panel reveal" aria-labelledby="latestTitle">
    <div class="panel-head"><div><h2 id="latestTitle">Latest result</h2><p class="sub"><?php echo $latest ? e($latest['assignment_title']) . ', submitted ' . e(date('M j', strtotime($latest['submitted_at']))) : 'No evaluated essays yet'; ?></p></div><a class="link-more" href="progress.php">See full progress</a></div>
    <?php if ($latest): ?>
      <div class="result">
        <div class="score-ring" style="--score: <?php echo (int) round($latest['percent']); ?>" role="img" aria-label="Score <?php echo e(student_num($latest['score'])); ?> out of <?php echo e(student_num($latest['max'])); ?>"><div><strong><?php echo e(student_num($latest['score'])); ?></strong><small>/ <?php echo e(student_num($latest['max'])); ?></small></div></div>
        <div class="result-bars">
          <?php foreach ($latestCriteria as $c): ?>
            <div class="crit" style="--v: <?php echo (int) $c['percent']; ?>"><div class="crit-row"><span><?php echo e($c['criterion_name']); ?></span><b><?php echo (int) $c['percent']; ?>%</b></div><div class="bar"><i></i></div></div>
          <?php endforeach; ?>
        </div>
      </div>
      <p class="tip"><b>Feedback:</b> <?php echo e($latest['overall_explanation']); ?></p>
      <p><a class="btn btn-ghost btn-sm" href="results.php?id=<?php echo (int) $latest['id']; ?>">See why you got this score</a></p>
    <?php else: ?>
      <div class="empty"><h3>No results yet</h3><p>Submit your first essay to see your scores and feedback here.</p></div>
    <?php endif; ?>
  </section>

  <section class="glass panel reveal" aria-labelledby="dueTitle">
    <div class="panel-head"><div><h2 id="dueTitle">Upcoming deadlines</h2><p class="sub">Open assignments, soonest first</p></div><a class="link-more" href="assignments.php">All assignments</a></div>
    <div class="rows">
      <?php foreach (array_slice($upcoming, 0, 4) as $a): ?>
        <a class="row" href="submit-essay.php?assignment=<?php echo (int) $a['id']; ?>"><span class="date-chip"><b><?php echo $a['due'] ? e(date('d', $a['due'])) : '-'; ?></b><span><?php echo $a['due'] ? e(date('M', $a['due'])) : ''; ?></span></span><span class="row-main"><strong><?php echo e($a['title']); ?></strong><small><?php echo e($a['course']); ?> &middot; <?php echo e(due_label($a['due'])); ?></small></span><span class="btn btn-ghost btn-sm">Write</span></a>
      <?php endforeach; ?>
      <?php if (!$upcoming): ?><p class="muted-note">No open assignments. Nice work.</p><?php endif; ?>
    </div>
  </section>
</div>

<section class="glass panel reveal panel-spaced" aria-labelledby="focusTitle">
  <div class="panel-head"><div><h2 id="focusTitle">What to improve next</h2><p class="sub">Your lowest-scoring criteria across <?php echo (int) $stats['evaluated']; ?> evaluated <?php echo $stats['evaluated'] === 1 ? 'essay' : 'essays'; ?></p></div></div>
  <?php if ($weakest): ?>
    <div class="feature-grid focus-grid">
      <?php foreach ($weakest as $name => $pct): ?>
        <div class="focus-item"><div><b><?php echo e($name); ?> &middot; <?php echo (int) $pct; ?>%</b><small>Open your latest result to read the examples and suggestions for this criterion.</small></div></div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="muted-note">Focus areas appear after your first essay is evaluated.</p>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/_footer.php'; ?>
