
<?php
session_start();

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

function create_course_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($title === '' || mb_strlen($title) > 150) {
        $error = 'Enter a course name up to 150 characters.';
    } elseif ($description === '') {
        $error = 'Enter a course description.';
    } else {

        $stmt = $db->prepare(
            "INSERT INTO courses
            (instructor_id, course_name, description)
            VALUES (?, ?, ?)"
        );

        if (!$stmt) {
            $error = 'Could not prepare the course.';
        } else {

            $stmt->bind_param(
                'iss',
                $instructorId,
                $title,
                $description
            );

            if ($stmt->execute()) {

                $stmt->close();
                $db->close();

                header('Location: courses.php?created=1');
                exit;

            } else {
                $error = 'Could not save the course.';
                $stmt->close();
            }
        }
    }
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
                    maxlength="150"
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
