<?php
// Start the session so this page can identify the logged-in account.
session_start();

// Allow access only to instructors.
$userRole = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';

if (empty($_SESSION['user_id']) || $userRole !== 'instructor') {
    header('Location: ../auth/login.php');
    exit;
}

// Disable automatic MySQLi warnings; errors are handled in the try/catch below.
mysqli_report(MYSQLI_REPORT_OFF);

// Connect to the EssayIQ database.
$db = new mysqli('localhost', 'root', '', 'essayiq');

if ($db->connect_error) {
    die('Could not connect to the EssayIQ database.');
}

// Use UTF-8 for database text.
$db->set_charset('utf8mb4');

// Save this instructor's ID so the page only loads their courses.
$instructorId = (int) $_SESSION['user_id'];

$courses = [];
$error = '';

try {
    // Read the courses table columns because the course name may be called
    // "title" or "name", depending on the database version.
    $columnsResult = $db->query('SHOW COLUMNS FROM courses');

    if (!$columnsResult) {
        throw new RuntimeException('Could not read the courses table.');
    }

    $columns = [];

    while ($column = $columnsResult->fetch_assoc()) {
        $columns[] = $column['Field'];
    }

    // Choose the course-name column that exists in this database.
    if (in_array('title', $columns, true)) {
        $nameColumn = 'title';
    } elseif (in_array('name', $columns, true)) {
        $nameColumn = 'name';
    } else {
        throw new RuntimeException(
            'The courses table needs a title or name column.'
        );
    }

    // Check that the other columns this page needs are present.
    $requiredColumns = ['id', 'instructor_id', 'description'];

    foreach ($requiredColumns as $requiredColumn) {
        if (!in_array($requiredColumn, $columns, true)) {
            throw new RuntimeException(
                "The courses table is missing {$requiredColumn}."
            );
        }
    }

    // Prepare a query that loads only this instructor's courses.
    $sql = "
        SELECT id, `$nameColumn` AS title, description
        FROM courses
        WHERE instructor_id = ?
        ORDER BY id DESC
    ";

    $stmt = $db->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Could not prepare the courses query.');
    }

    // Bind the instructor ID, run the query, and collect its results.
    $stmt->bind_param('i', $instructorId);
    $stmt->execute();
    $courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $e) {
    // Save the error so the page can show it below.
    $error = $e->getMessage();
}

// Close the database connection after finishing the query.
$db->close();

// Escape database text before displaying it in HTML.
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

                    <h2><?= course_h($course['title']) ?></h2>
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