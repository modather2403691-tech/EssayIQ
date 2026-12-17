<?php
session_start();

// Allow access only to instructors.
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? $_SESSION['role'] ?? '') !== 'instructor'
) {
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
$title = '';
$description = '';
$error = '';

// Escape text before displaying it in HTML.
function create_course_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    // Read the course table columns to identify the course-name column.
    $columnsResult = $db->query('SHOW COLUMNS FROM courses');

    if (!$columnsResult) {
        throw new RuntimeException('Could not read the courses table.');
    }

    $columns = [];

    while ($column = $columnsResult->fetch_assoc()) {
        $columns[] = $column['Field'];
    }

    // Support databases where the course name is stored as "title" or "name".
    if (in_array('title', $columns, true)) {
        $nameColumn = 'title';
    } elseif (in_array('name', $columns, true)) {
        $nameColumn = 'name';
    } else {
        throw new RuntimeException(
            'The courses table needs a title or name column.'
        );
    }

    // Check that the other required columns exist.
    if (
        !in_array('instructor_id', $columns, true) ||
        !in_array('description', $columns, true)
    ) {
        throw new RuntimeException(
            'The courses table is missing required columns.'
        );
    }

    // Process the form after the instructor submits it.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');

        // Validate the entered course name and description.
        if ($title === '' || mb_strlen($title) > 200) {
            $error = 'Enter a course name up to 200 characters.';
        } elseif ($description === '') {
            $error = 'Enter a course description.';
        } else {
            // Save the course and connect it to the logged-in instructor.
            $stmt = $db->prepare(
                "INSERT INTO courses (`$nameColumn`, description, instructor_id)
                 VALUES (?, ?, ?)"
            );

            if (!$stmt) {
                throw new RuntimeException('Could not prepare the course.');
            }

            $stmt->bind_param('ssi', $title, $description, $instructorId);

            if (!$stmt->execute()) {
                throw new RuntimeException('Could not save the course.');
            }

            $stmt->close();
            $db->close();

            // Return to the courses list after a successful save.
            header('Location: courses.php?created=1');
            exit;
        }
    }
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
    <title>Create Course | EssayIQ</title>
    <link rel="stylesheet" href="../assets/css/instructor.css?v=3">
</head>
<body class="create-course-page">

<?php include __DIR__ . '/navbar.php'; ?>

<main class="container">
    <section class="page-header">
        <h1>New <span class="gradient-text">Course</span></h1>
        <p>Create a course for your students.</p>
    </section>

    <section class="criteria-card">
        <?php if ($error !== ''): ?>
            <p role="alert">
                <?= create_course_h($error) ?>
            </p>
        <?php endif; ?>

        <form method="post" action="create-course.php">
            <div class="form-group">
                <label for="course-title">Course name</label>
                <input
                    id="course-title"
                    name="title"
                    type="text"
                    maxlength="200"
                    required
                    value="<?= create_course_h($title) ?>"
                >
            </div>

            <div class="form-group">
                <label for="course-description">Description</label>
                <textarea
                    id="course-description"
                    name="description"
                    required
                ><?= create_course_h($description) ?></textarea>
            </div>

            <button class="btn btn-primary" type="submit">
                Create Course
            </button>

            <a class="btn btn-ghost" href="courses.php">
                Cancel
            </a>
        </form>
    </section>
</main>

</body>
</html>