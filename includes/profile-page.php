<?php
$profileExpectedRole = (string) ($profileExpectedRole ?? '');
if (!in_array($profileExpectedRole, ['student', 'instructor'], true)) {
    http_response_code(404);
    exit('Profile page not found.');
}

require_once __DIR__ . '/auth.php';
essayiq_require_role($profileExpectedRole);
require_once __DIR__ . '/database.php';

if ($profileExpectedRole === 'student') {
    require_once __DIR__ . '/_data.php';
}

$profileId = (int) $_SESSION['user_id'];
$profileQuery = $conn->prepare(
    'SELECT id, name, email, department, profile_image, role, account_status, created_at
     FROM users WHERE id = ? LIMIT 1'
);
$profileQuery->bind_param('i', $profileId);
$profileQuery->execute();
$profile = $profileQuery->get_result()->fetch_assoc();
$profileQuery->close();

if (!$profile || $profile['role'] !== $profileExpectedRole || $profile['account_status'] !== 'active') {
    $_SESSION = [];
    session_destroy();
    header('Location: ../auth/login.php');
    exit;
}

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}
$profileCsrf = (string) $_SESSION['profile_csrf'];
$profileFlash = $_SESSION['profile_flash'] ?? null;
unset($_SESSION['profile_flash']);

function profile_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function profile_photo_url(?string $relativePath, string $role): string
{
    $pattern = '~\Aassets/uploads/profiles/' . preg_quote($role, '~') . '/[a-f0-9]{32}\.(?:jpg|png|webp)\z~i';
    if ($relativePath === null || !preg_match($pattern, $relativePath)) {
        return '';
    }

    $projectRoot = realpath(__DIR__ . '/..');
    $uploadRoot = $projectRoot === false ? false : realpath($projectRoot . '/assets/uploads/profiles/' . $role);
    $imagePath = $projectRoot === false
        ? false
        : realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
    if ($uploadRoot === false || $imagePath === false || !is_file($imagePath)) {
        return '';
    }

    $prefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (stripos($imagePath, $prefix) !== 0) {
        return '';
    }

    return '/EssayIQ/' . $relativePath . '?v=' . (int) filemtime($imagePath);
}

$photoUrl = profile_photo_url($profile['profile_image'] ?? null, $profileExpectedRole);
$profileInitials = '';
foreach (preg_split('/\s+/', trim((string) $profile['name'])) as $part) {
    $profileInitials .= strtoupper(substr($part, 0, 1));
}
$profileInitials = substr($profileInitials, 0, 2) ?: strtoupper(substr($profileExpectedRole, 0, 1));

if ($profileExpectedRole === 'student') {
    $studentAssignments = student_assignments($conn, $profileId);
    $studentSubmissions = student_submissions($conn, $profileId);
    $studentStats = student_stats($studentSubmissions, $studentAssignments);
    $revisionQuery = $conn->prepare(
        'SELECT COUNT(*) AS total FROM essay_revisions er
         INNER JOIN submissions s ON s.id = er.submission_id WHERE s.student_id = ?'
    );
    $revisionQuery->bind_param('i', $profileId);
    $revisionQuery->execute();
    $revisionCount = (int) $revisionQuery->get_result()->fetch_assoc()['total'];
    $revisionQuery->close();
    $chronological = $studentStats['chron'];
    $improved = count($chronological) >= 2 && end($chronological)['percent'] > $chronological[0]['percent'];
    $milestones = [
        ['First essay submitted', 'Submit your first essay.', $studentStats['submitted'] >= 1],
        ['First evaluation received', 'Have an essay evaluated and read the feedback.', $studentStats['evaluated'] >= 1],
        ['Strong writer', 'Score 80% or higher on an essay.', ($studentStats['best'] ?? 0) >= 80],
        ['Consistent writer', 'Get three essays evaluated.', $studentStats['evaluated'] >= 3],
        ['On the rise', 'Score higher on your latest essay than on your first.', $improved],
        ['Reviser', 'Generate an improved version and study the changes.', $revisionCount >= 1],
    ];
    $roleStats = [
        ['Essays submitted', $studentStats['submitted']],
        ['Evaluated', $studentStats['evaluated']],
        ['Average score', $studentStats['average'] === null ? '—' : student_num($studentStats['average']) . '%'],
    ];
} else {
    $countsQuery = $conn->prepare(
        'SELECT
            (SELECT COUNT(*) FROM courses WHERE instructor_id = ?) AS courses,
            (SELECT COUNT(*) FROM assignments WHERE instructor_id = ?) AS assignments,
            (SELECT COUNT(*) FROM submissions s INNER JOIN assignments a ON a.id = s.assignment_id WHERE a.instructor_id = ?) AS submissions,
            (SELECT COUNT(*) FROM grading_runs gr
             INNER JOIN submissions s ON s.id = gr.submission_id
             INNER JOIN assignments a ON a.id = s.assignment_id
             WHERE a.instructor_id = ? AND gr.status = \'completed\') AS evaluations'
    );
    $countsQuery->bind_param('iiii', $profileId, $profileId, $profileId, $profileId);
    $countsQuery->execute();
    $instructorCounts = $countsQuery->get_result()->fetch_assoc();
    $countsQuery->close();
    $courseCount = (int) $instructorCounts['courses'];
    $assignmentCount = (int) $instructorCounts['assignments'];
    $submissionCount = (int) $instructorCounts['submissions'];
    $evaluationCount = (int) $instructorCounts['evaluations'];
    $milestones = [
        ['First course created', 'Create your first course.', $courseCount >= 1],
        ['First assignment published', 'Publish an assignment for your students.', $assignmentCount >= 1],
        ['First submission received', 'Receive an essay submission from a student.', $submissionCount >= 1],
        ['First evaluation completed', 'Complete an evaluation for a student.', $evaluationCount >= 1],
        ['Ten submissions received', 'Receive ten essay submissions across your assignments.', $submissionCount >= 10],
    ];
    $roleStats = [
        ['Courses', $courseCount],
        ['Assignments', $assignmentCount],
        ['Submissions', $submissionCount],
    ];
}

$milestonesEarned = count(array_filter($milestones, fn($milestone) => $milestone[2]));
$milestonePercent = (int) round($milestonesEarned / count($milestones) * 100);

if ($profileExpectedRole === 'student') {
    $pageTitle = 'My Profile';
    $pageDesc = 'Manage your account details and view your EssayIQ milestones.';
    $activePage = 'profile';
    require __DIR__ . '/_header.php';
} else {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>My Profile | EssayIQ</title>
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
      <link rel="stylesheet" href="../assets/css/index.css">
      <link rel="stylesheet" href="../assets/css/instructor.css">
      <link rel="stylesheet" href="../assets/css/profile.css">
    </head>
    <body>
    <?php include __DIR__ . '/../instructor/navbar.php'; ?>
    <main id="main" class="container profile-page-container">
    <?php
}
?>

<div class="account-profile">
  <header class="profile-heading">
    <div>
      <p class="profile-eyebrow"><?= profile_escape(ucfirst($profileExpectedRole)) ?> account</p>
      <h1>My Profile</h1>
      <p>Update your details and keep track of your progress.</p>
    </div>
    <a class="profile-back-link" href="<?= $profileExpectedRole === 'student' ? 'dashboard.php' : '../instructor/dashboard.php' ?>">Back to dashboard</a>
  </header>

  <?php if (is_array($profileFlash)): ?>
    <div class="profile-notice <?= profile_escape($profileFlash['type'] ?? 'success') ?>" role="status"><?= profile_escape($profileFlash['message'] ?? '') ?></div>
  <?php endif; ?>

  <section class="profile-summary" aria-label="Account summary">
    <div class="profile-identity">
      <div class="profile-avatar">
        <?php if ($photoUrl !== ''): ?>
          <img src="<?= profile_escape($photoUrl) ?>" alt="Profile photo">
        <?php else: ?>
          <span><?= profile_escape($profileInitials) ?></span>
        <?php endif; ?>
      </div>
      <div class="profile-identity-copy">
        <h2><?= profile_escape($profile['name']) ?></h2>
        <p><?= profile_escape($profile['email']) ?></p>
        <span class="profile-role-tag"><?= profile_escape(ucfirst($profileExpectedRole)) ?></span>
      </div>
    </div>
    <div class="profile-stat-list">
      <?php foreach ($roleStats as [$label, $value]): ?>
        <div class="profile-stat"><span><?= profile_escape($label) ?></span><strong><?= profile_escape($value) ?></strong></div>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="profile-layout">
    <div class="profile-main-column">
      <section class="profile-panel" aria-labelledby="detailsTitle">
        <div class="profile-section-heading">
          <div><h2 id="detailsTitle">Personal details</h2><p>Keep your account information up to date.</p></div>
        </div>
        <form class="profile-form" action="../includes/profile-actions.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= profile_escape($profileCsrf) ?>">
          <input type="hidden" name="action" value="save_details">
          <label>Name<input name="name" type="text" maxlength="100" value="<?= profile_escape($profile['name']) ?>" autocomplete="name" required></label>
          <label>Email<input name="email" type="email" maxlength="190" value="<?= profile_escape($profile['email']) ?>" autocomplete="email" required></label>
          <label>Department or program<input name="department" type="text" maxlength="120" value="<?= profile_escape($profile['department'] ?? '') ?>" autocomplete="organization-title"></label>
          <div class="profile-form-actions"><button class="profile-button primary" type="submit">Save details</button></div>
        </form>
      </section>

      <section class="profile-panel" aria-labelledby="passwordTitle">
        <div class="profile-section-heading">
          <div><h2 id="passwordTitle">Change password</h2><p>Confirm your current password before choosing a new one.</p></div>
        </div>
        <form class="profile-form" action="../includes/profile-actions.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= profile_escape($profileCsrf) ?>">
          <input type="hidden" name="action" value="change_password">
          <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
          <label>New password<input name="new_password" type="password" minlength="8" maxlength="128" autocomplete="new-password" required></label>
          <label>Confirm new password<input name="confirm_password" type="password" minlength="8" maxlength="128" autocomplete="new-password" required></label>
          <div class="profile-form-actions"><button class="profile-button primary" type="submit">Update password</button></div>
        </form>
      </section>
    </div>

    <aside class="profile-side-column">
      <section class="profile-panel" aria-labelledby="photoTitle">
        <div class="profile-section-heading">
          <div><h2 id="photoTitle">Profile photo</h2><p>Use a JPG, PNG, or WebP image up to 2 MB.</p></div>
        </div>
        <form class="profile-form" action="../includes/profile-actions.php" method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= profile_escape($profileCsrf) ?>">
          <input type="hidden" name="action" value="upload_photo">
          <label>Choose image<input name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></label>
          <div class="profile-form-actions"><button class="profile-button primary" type="submit">Upload photo</button></div>
        </form>
        <?php if ($photoUrl !== ''): ?>
          <form action="../includes/profile-actions.php" method="post" class="profile-remove-form">
            <input type="hidden" name="csrf_token" value="<?= profile_escape($profileCsrf) ?>">
            <input type="hidden" name="action" value="remove_photo">
            <button class="profile-button secondary" type="submit">Remove photo</button>
          </form>
        <?php endif; ?>
      </section>

      <section class="profile-panel profile-milestones-panel" aria-labelledby="milestonesTitle">
        <div class="profile-section-heading">
          <div><h2 id="milestonesTitle">Milestones</h2><p><?= $milestonesEarned ?> of <?= count($milestones) ?> earned</p></div>
        </div>
        <div class="profile-progress" role="progressbar" aria-label="Milestones earned" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $milestonePercent ?>"><span style="width: <?= $milestonePercent ?>%"></span></div>
        <div class="profile-milestone-list">
          <?php foreach ($milestones as [$title, $description, $earned]): ?>
            <article class="profile-milestone<?= $earned ? ' earned' : '' ?>">
              <span class="profile-milestone-mark" aria-hidden="true"><?= $earned ? '&#10003;' : '&#8226;' ?></span>
              <div><h3><?= profile_escape($title) ?></h3><p><?= profile_escape($description) ?></p></div>
              <span class="profile-milestone-state"><?= $earned ? 'Earned' : 'In progress' ?></span>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    </aside>
  </div>

  <p class="profile-member-since">EssayIQ member since <?= profile_escape(date('F Y', strtotime((string) $profile['created_at']))) ?></p>
</div>

<?php if ($profileExpectedRole === 'student'): ?>
  <?php require __DIR__ . '/_footer.php'; ?>
<?php else: ?>
    </main>
    </body>
    </html>
<?php endif; ?>