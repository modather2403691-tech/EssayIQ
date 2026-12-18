<?php
$pageTitle  = 'Assignments';
$pageDesc   = 'See every essay assignment, its deadline and its status.';
$activePage = 'assignments';
require __DIR__ . '/../includes/_header.php';

$assignments = student_assignments($conn, $studentId);
$counts = ['all' => count($assignments), 'open' => 0, 'submitted' => 0, 'graded' => 0];
foreach ($assignments as $a) {
    $counts[$a['status']]++;
}
$tabs = ['all' => 'All', 'open' => 'Open', 'submitted' => 'Awaiting evaluation', 'graded' => 'Evaluated'];
?>

<div class="page-head reveal">
  <div>
    <h1>Assignments</h1>
    <p>Choose an assignment to start writing, or open a graded one to read your feedback.</p>
  </div>
</div>

<div class="toolbar reveal">
  <div class="tabs" role="tablist" aria-label="Filter assignments">
    <?php foreach ($tabs as $key => $label): ?>
      <button type="button" role="tab" class="tab<?php echo $key === 'all' ? ' active' : ''; ?>"
              data-filter="<?php echo e($key); ?>" aria-selected="<?php echo $key === 'all' ? 'true' : 'false'; ?>">
        <?php echo e($label); ?><span class="count"><?php echo (int) $counts[$key]; ?></span>
      </button>
    <?php endforeach; ?>
  </div>
  <input type="search" id="assignSearch" class="search" placeholder="Search by title or course" aria-label="Search assignments">
</div>

<div class="assign-grid">
  <?php foreach ($assignments as $a): ?>
    <article class="glass assign reveal" data-status="<?php echo e($a['status']); ?>">
      <div class="assign-top">
        <span class="course"><?php echo e($a['course']); ?></span>
        <?php echo status_pill($a['status']); ?>
      </div>
      <h3><?php echo e($a['title']); ?></h3>
      <p><?php echo e($a['prompt']); ?></p>
      <div class="meta">
        <span><?php if ($a['due']): ?><b><?php echo e(date('M j, Y', $a['due'])); ?></b> &middot; <?php endif; ?><?php echo e(due_label($a['due'])); ?></span>
        <span>Max score <b><?php echo e(student_num($a['max'])); ?></b></span>
      </div>
      <div class="assign-foot">
        <?php $closed = $a['due'] !== null && $a['due'] <= time(); ?>
        <?php if ($a['status'] === 'open' && $closed): ?>
          <span class="meta">Deadline passed, not submitted</span>
          <span class="btn btn-ghost btn-sm is-disabled" aria-disabled="true">Closed</span>
        <?php elseif ($a['status'] === 'open'): ?>
          <span class="meta">Not submitted yet</span>
          <a class="btn btn-primary btn-sm" href="submit-essay.php?assignment=<?php echo (int) $a['id']; ?>">Start essay</a>
        <?php elseif ($a['status'] === 'submitted'): ?>
          <span class="meta">Submitted, awaiting evaluation</span>
          <a class="btn btn-ghost btn-sm" href="results.php?id=<?php echo (int) $a['submission_id']; ?>">View submission</a>
        <?php else: ?>
          <span class="score"><?php echo e(student_num($a['score'])); ?><small> / <?php echo e(student_num($a['max'])); ?></small></span>
          <a class="btn btn-ghost btn-sm" href="results.php?id=<?php echo (int) $a['submission_id']; ?>">View feedback</a>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>

<?php if (!$assignments): ?>
  <div class="empty"><h3>No assignments yet</h3><p>Your instructor has not published any assignments. Check back soon.</p></div>
<?php endif; ?>
<div class="empty" id="assignEmpty" hidden>
  <h3>No assignments match</h3>
  <p>Try a different filter or clear the search box.</p>
</div>

<?php require __DIR__ . '/../includes/_footer.php'; ?>
