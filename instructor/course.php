
<?php
session_start();

$role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';

if (empty($_SESSION['user_id']) || $role !== 'instructor') {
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
$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$course = null;
$assignments = [];
$error = '';

function course_detail_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {

    if (!$courseId || $courseId <= 0) {
        throw new RuntimeException('The course link is missing its ID.');
    }

    $stmt = $db->prepare(
        "SELECT id, course_name, description
         FROM courses
         WHERE id = ? AND instructor_id = ?
         LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Could not prepare the course query.');
    }

    $stmt->bind_param('ii', $courseId, $instructorId);
    $stmt->execute();

    $course = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$course) {
        throw new RuntimeException(
            'This course was not found in your account.'
        );
    }

    $stmt = $db->prepare(
        "SELECT id, title, due_date
         FROM assignments
         WHERE course_id = ? AND instructor_id = ?
         ORDER BY id DESC"
    );

    if (!$stmt) {
        throw new RuntimeException('Could not prepare the assignments query.');
    }

    $stmt->bind_param('ii', $courseId, $instructorId);
    $stmt->execute();

    $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

} catch (Throwable $e) {
    $error = $e->getMessage();
}

$db->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course | EssayIQ</title>
    <link rel="stylesheet" href="../assets/css/instructor.css">
</head>

<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="container">

    <?php if ($course): ?>

        <section class="page-header">
            <h1><?= course_detail_h($course['course_name']) ?></h1>
            <p><?= course_detail_h($course['description']) ?></p>
        </section>

        <section class="analytics-section">

            <div class="analytics-section-header">
                <div>
                    <h2>Course Assignments</h2>
                    <p>Assignments connected to this course.</p>
                </div>
            </div>

            <div class="course-grid">

                <?php if ($assignments): ?>

                    <?php foreach ($assignments as $assignment): ?>

                        <article class="course-card">

                            <h2><?= course_detail_h($assignment['title']) ?></h2>

                            <p>
                                Due date:
                                <?= course_detail_h(
                                    $assignment['due_date'] ?: 'Not set'
                                ) ?>
                            </p>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <article class="course-card">
                        <h2>No assignments yet</h2>
                        <p>
                            No assignments are connected to this course yet.
                        </p>
                    </article>

                <?php endif; ?>

            </div>

        </section>

    <?php else: ?>

        <section class="page-header">
            <h1>Course unavailable</h1>
            <p><?= course_detail_h($error) ?></p>
        </section>

    <?php endif; ?>

    <a href="courses.php" class="btn btn-ghost">
        Back to Courses
    </a>

</main>

</body>
</html>
