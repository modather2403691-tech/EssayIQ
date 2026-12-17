<?php
// Start the session so the page can check which account is logged in.
session_start();

// Only allow instructors to view this page.
$role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';

if (empty($_SESSION['user_id']) || $role !== 'instructor') {
    header('Location: ../auth/login.php');
    exit;
}

// Connect to the EssayIQ database.
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli('localhost', 'root', '', 'essayiq');

if ($db->connect_error) {
    die('Could not connect to the EssayIQ database.');
}

// Use UTF-8 for database text.
$db->set_charset('utf8mb4');

// Use the logged-in instructor ID to protect their course data.
$instructorId = (int) $_SESSION['user_id'];

// Read the course ID from the URL, for example: course.php?id=4
$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$course = null;
$assignments = [];
$assignmentColumns = [];
$error = '';

// Escape dynamic text before displaying it in HTML.
function course_detail_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    // Read the courses table columns.
    $columnsResult = $db->query('SHOW COLUMNS FROM courses');

    if (!$columnsResult) {
        throw new RuntimeException('Could not read the courses table.');
    }

    $columns = [];

    while ($column = $columnsResult->fetch_assoc()) {
        $columns[] = $column['Field'];
    }

    // The course name can be stored as "title" or "name".
    if (in_array('title', $columns, true)) {
        $nameColumn = 'title';
    } elseif (in_array('name', $columns, true)) {
        $nameColumn = 'name';
    } else {
        throw new RuntimeException(
            'The courses table needs a title or name column.'
        );
    }

    if (!$courseId) {
        throw new RuntimeException('The course link is missing its ID.');
    }

    // Load this course only if it belongs to the logged-in instructor.
    $stmt = $db->prepare(
        "SELECT id, `$nameColumn` AS title, description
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

    // Check whether assignments can be linked to courses in this database.
    $assignmentColumnsResult = $db->query('SHOW COLUMNS FROM assignments');

    if (!$assignmentColumnsResult) {
        throw new RuntimeException('Could not read the assignments table.');
    }

    while ($column = $assignmentColumnsResult->fetch_assoc()) {
        $assignmentColumns[] = $column['Field'];
    }

    // Load assignments connected to this course, if the link column exists.
    if (in_array('course_id', $assignmentColumns, true)) {
        $stmt = $db->prepare(
            'SELECT id, title, due_date
             FROM assignments
             WHERE course_id = ? AND instructor_id = ?
             ORDER BY id DESC'
        );

        if (!$stmt) {
            throw new RuntimeException('Could not prepare the assignments query.');
        }

        $stmt->bind_param('ii', $courseId, $instructorId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

// Close the database connection after loading the course data.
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
            <h1><?= course_detail_h($course['title']) ?></h1>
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
                            <?php if (in_array('course_id', $assignmentColumns, true)): ?>
                                No assignments are connected to this course yet.
                            <?php else: ?>
                                The assignments table needs a course_id column
                                before assignments can be linked to courses.
                            <?php endif; ?>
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

    <a href="courses.php" class="btn btn-ghost">Back to Courses</a>
</main>

</body>
</html>