
<?php
session_start();

$userRole = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';

if (empty($_SESSION['user_id']) || $userRole !== 'instructor') {
    header('Location: ../auth/login.php');
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);

$db = new mysqli('localhost', 'root', '', 'essayiq');

if ($db->connect_error) {
    die('Could not connect to the EssayIQ database.');
}

$db->set_charset('utf8mb4');

$instructorId = (int) $_SESSION['user_id'];
$courses = [];
$error = '';

$stmt = $db->prepare(
    "SELECT id, course_name, description
     FROM courses
     WHERE instructor_id = ?
     ORDER BY id DESC"
);

if (!$stmt) {
    $error = 'Could not load courses.';
} else {
    $stmt->bind_param('i', $instructorId);

    if ($stmt->execute()) {
        $courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $error = 'Could not load courses.';
    }

    $stmt->close();
}

$db->close();

function course_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EssayIQ - Instructor Courses</title>
    <link rel="stylesheet" href="../assets/css/instructor.css">
</head>
<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="container">

    <section class="page-header">
        <h1>My <span class="gradient-text">Courses</span></h1>
        <p>Create and manage your courses.</p>
    </section>

    <?php if (isset($_GET['created'])): ?>
        <p role="status">Course created successfully!</p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p role="alert"><?= course_h($error) ?></p>
    <?php endif; ?>

    <section class="course-grid">

        <?php if ($courses): ?>

            <?php foreach ($courses as $index => $course): ?>

                <article class="course-card">

                    <div class="course-icon">
                        <?= $index % 2 === 0 ? '📚' : '✍️' ?>
                    </div>

                    <h2><?= course_h($course['course_name']) ?></h2>

                    <p><?= course_h($course['description']) ?></p>

                    <a
                        class="btn btn-primary"
                        href="course.php?id=<?= (int) $course['id'] ?>"
                    >
                        View Course
                    </a>

                </article>

            <?php endforeach; ?>

        <?php elseif ($error === ''): ?>

            <article class="course-card">
                <div class="course-icon">📚</div>
                <h2>No courses yet</h2>
                <p>Create your first course to get started.</p>
            </article>

        <?php endif; ?>

    </section>

    <section class="create-course">
        <a href="create-course.php" class="btn btn-ghost">
            + Create New Course
        </a>
    </section>

</main>

</body>
</html>
