<?php
$pageTitle  = 'Progress';
$pageDesc   = 'Track your essay scores and writing strengths over time.';
$activePage = 'progress';
require __DIR__ . '/../includes/_header.php';

$assignments = student_assignments($conn, $studentId);
$subs = student_submissions($conn, $studentId);
$stats = student_stats($subs, $assignments);
$averages = student_criteria_averages($conn, $studentId);
$points = array_map(fn($s) => ['label' => date('M d', strtotime($s['submitted_at'])), 'title' => $s['assignment_title'], 'score' => round($s['percent'], 1)], $stats['chron']);
$strong = $averages ? array_key_first($averages) : null;
$weak = $averages ? array_key_last($averages) : null;
?>
<div class="page-head reveal"><div><h1>Your progress</h1><p>See how your essay scores and writing skills change over time. All figures come from your saved evaluations.</p></div></div>

<section class="stat-grid" aria-label="Summary">
  <article class="glass stat reveal"><small>Essays evaluated</small><strong><?php echo (int) $stats['evaluated']; ?></strong><span>of <?php echo (int) $stats['submitted']; ?> submitted</span></article>
  <article class="glass stat reveal"><small>Average score</small><strong><?php echo $stats['average'] === null ? '-' : e(student_num($stats['average'])) . '%'; ?></strong><span>across evaluated essays</span></article>
  <article class="glass stat reveal"><small>Best score</small><strong><?php echo $stats['best'] === null ? '-' : e(student_num($stats['best'])) . '%'; ?></strong><span>highest percentage</span></article>
  <article class="glass stat reveal"><small>Change since first essay</small><strong class="<?php echo ($stats['change'] ?? 0) >= 0 ? 'up' : ''; ?>"><?php echo $stats['change'] === null ? '-' : (($stats['change'] >= 0 ? '+' : '') . e(student_num($stats['change']))); ?></strong><span>percentage points</span></article>
</section>

<?php if (!$stats['evaluated']): ?>
  <div class="empty"><h3>No evaluated essays yet</h3><p>Your trend and strengths appear after your first essay is evaluated. <a href="submit-essay.php">Submit an essay</a></p></div>
<?php else: ?>
<div class="grid-2">
  <section class="glass panel reveal" aria-labelledby="trendTitle"><div class="panel-head"><div><h2 id="trendTitle">Score over time</h2><p class="sub">Percentage score for each evaluated essay</p></div></div><div class="chart" id="trendChart" data-points="<?php echo e(json_encode($points, JSON_UNESCAPED_UNICODE)); ?>"></div></section>
  <section class="glass panel reveal" aria-labelledby="avgTitle">
    <h2 id="avgTitle">Average by criterion</h2><p class="sub">Across all evaluated essays</p>
    <div class="result-bars">
      <?php foreach ($averages as $name => $pct): ?>
        <div class="crit" style="--v: <?php echo (int) $pct; ?>"><div class="crit-row"><span><?php echo e($name); ?></span><b><?php echo (int) $pct; ?>%</b></div><div class="bar"><i></i></div></div>
      <?php endforeach; ?>
    </div>
    <?php if ($strong && $weak && $strong !== $weak): ?><p class="tip"><b>Strongest:</b> <?php echo e($strong); ?> &middot; <b>Needs most work:</b> <?php echo e($weak); ?></p><?php endif; ?>
  </section>
</div>

<section class="glass panel reveal panel-spaced" aria-labelledby="histTitle"><h2 id="histTitle">Submission history</h2><p class="sub">Newest first</p>
  <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Essay</th><th scope="col">Words</th><th scope="col">Score</th><th scope="col">Grade</th><th scope="col"></th></tr></thead><tbody>
    <?php foreach ($subs as $s): ?>
      <tr><td><strong><?php echo e($s['assignment_title']); ?></strong><small><?php echo e($s['course_name'] ?? 'General'); ?> &middot; <?php echo e(date('M j, Y', strtotime($s['submitted_at']))); ?></small></td><td><?php echo number_format((int) $s['words']); ?></td><td class="num"><?php echo $s['score'] === null ? 'Pending' : e(student_num($s['score'])) . ' / ' . e(student_num($s['max'])); ?></td><td><?php echo e(student_letter_grade($s['percent'])); ?></td><td><a class="btn btn-ghost btn-sm" href="results.php?id=<?php echo (int) $s['id']; ?>">Open</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/_footer.php'; ?>
