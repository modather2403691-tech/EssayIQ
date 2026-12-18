<?php
$pageTitle  = 'Achievements';
$pageDesc   = 'Milestones earned from your real submissions and evaluations.';
$activePage = 'certifications';
require __DIR__ . '/../includes/_header.php';

$assignments = student_assignments($conn, $studentId);
$subs = student_submissions($conn, $studentId);
$stats = student_stats($subs, $assignments);
$chron = $stats['chron'];
$revCount = (int) $conn->query("SELECT COUNT(*) c FROM essay_revisions er INNER JOIN submissions s ON s.id = er.submission_id WHERE s.student_id = " . $studentId)->fetch_assoc()['c'];
$improved = count($chron) >= 2 && end($chron)['percent'] > $chron[0]['percent'];

// Milestones are computed from your records; nothing here is a stored or fake credential.
$milestones = [
    ['First essay submitted', 'Submit your first essay.', $stats['submitted'] >= 1],
    ['First evaluation received', 'Have an essay evaluated and read the feedback.', $stats['evaluated'] >= 1],
    ['Strong writer', 'Score 80% or higher on an essay.', ($stats['best'] ?? 0) >= 80],
    ['Consistent writer', 'Get three essays evaluated.', $stats['evaluated'] >= 3],
    ['On the rise', 'Score higher on your latest essay than on your first.', $improved],
    ['Reviser', 'Generate an improved version and study the changes.', $revCount >= 1],
];
$done = count(array_filter($milestones, fn($m) => $m[2]));
$pct = (int) round($done / count($milestones) * 100);
$certified = $stats['evaluated'] >= 3 && ($stats['average'] ?? 0) >= 70;
?>
<div class="page-head reveal"><div><h1>Achievements</h1><p>Milestones are calculated from your submitted and evaluated essays.</p></div></div>

<section class="glass panel reveal certificate-hero" aria-labelledby="certTitle">
  <div>
    <h2 id="certTitle">Academic Writing Proficiency</h2>
    <p>Awarded automatically when you have at least three evaluated essays with an average of 70% or higher. This is an in-platform recognition, not an official university credential.</p>
    <div class="certificate-progress" style="--v: <?php echo $pct; ?>">
      <div class="crit-row"><span><?php echo $done; ?> of <?php echo count($milestones); ?> milestones</span><b><?php echo $pct; ?>%</b></div>
      <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $pct; ?>"><i></i></div>
    </div>
  </div>
  <div class="certificate-status"><span class="pill <?php echo $certified ? 'pill-graded' : 'pill-submitted'; ?>"><?php echo $certified ? 'Earned' : 'In progress'; ?></span>
    <small><?php echo $certified ? 'Average ' . e(student_num($stats['average'])) . '% over ' . (int) $stats['evaluated'] . ' essays' : 'Needs 3 evaluated essays averaging 70%+'; ?></small></div>
</section>

<section class="glass panel reveal panel-spaced" aria-labelledby="msTitle">
  <h2 id="msTitle">Milestones</h2>
  <div class="ach-grid">
    <?php foreach ($milestones as [$name, $desc, $ok]): ?>
      <div class="ach<?php echo $ok ? ' earned' : ''; ?>"><span class="pill <?php echo $ok ? 'pill-graded' : 'pill-open'; ?>"><?php echo $ok ? 'Earned' : 'Locked'; ?></span><h3><?php echo e($name); ?></h3><p><?php echo e($desc); ?></p></div>
    <?php endforeach; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/_footer.php'; ?>
