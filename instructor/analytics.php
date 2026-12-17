<?php
session_start();

// Allow access only to a logged-in instructor.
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
$assignments = [];
$criteriaPerformance = [];
$error = '';

// Read the assignment ID selected in the dropdown.
$selectedAssignmentId = filter_input(
    INPUT_GET,
    'assignment_id',
    FILTER_VALIDATE_INT
) ?: 0;

// These values will be filled from the database.
$averageScore = null;
$essaysGraded = 0;
$activeStudents = 0;

// Escape text before displaying it in HTML.
function analytics_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    // Store criterion scores for each submission.
    $db->query("
        CREATE TABLE IF NOT EXISTS submission_criteria (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            submission_id INT NOT NULL,
            criterion_name VARCHAR(100) NOT NULL,
            score DECIMAL(5,2) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_submission_criterion
                (submission_id, criterion_name),
            CONSTRAINT fk_submission_criteria_submission
                FOREIGN KEY (submission_id) REFERENCES submissions(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if ($db->error) {
        throw new RuntimeException(
            'Could not prepare criterion scores: ' . $db->error
        );
    }

    // Load only assignments owned by this instructor.
    $stmt = $db->prepare(
        'SELECT id, title
         FROM assignments
         WHERE instructor_id = ?
         ORDER BY id DESC'
    );

    if (!$stmt) {
        throw new RuntimeException('Could not load assignments.');
    }

    $stmt->bind_param('i', $instructorId);
    $stmt->execute();
    $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Automatically select the first assignment if none was selected.
    if (!$selectedAssignmentId && $assignments) {
        $selectedAssignmentId = (int) $assignments[0]['id'];
    }

    // Check that the chosen assignment belongs to this instructor.
    $validIds = array_map(
        static fn($assignment) => (int) $assignment['id'],
        $assignments
    );

    if (
        $selectedAssignmentId &&
        !in_array($selectedAssignmentId, $validIds, true)
    ) {
        $selectedAssignmentId = 0;
        $error = 'This assignment is not available in your account.';
    }

    if ($selectedAssignmentId) {
        // Calculate the summary numbers for the selected assignment.
        $stmt = $db->prepare(
            'SELECT
                COUNT(DISTINCT s.student_id) AS active_students,
                SUM(s.grade IS NOT NULL) AS graded_count,
                AVG(
                    CASE
                        WHEN s.grade IS NOT NULL AND a.max_score > 0
                        THEN s.grade / a.max_score * 100
                    END
                ) AS average_score
             FROM assignments a
             LEFT JOIN submissions s ON s.assignment_id = a.id
             WHERE a.id = ? AND a.instructor_id = ?'
        );

        if (!$stmt) {
            throw new RuntimeException('Could not calculate analytics.');
        }

        $stmt->bind_param('ii', $selectedAssignmentId, $instructorId);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($summary) {
            $activeStudents = (int) $summary['active_students'];
            $essaysGraded = (int) $summary['graded_count'];

            if ($summary['average_score'] !== null) {
                $averageScore = (float) $summary['average_score'];
            }
        }

        // Calculate the average score for each criterion.
        $stmt = $db->prepare(
            'SELECT
                sc.criterion_name,
                AVG(sc.score) AS average_score,
                COUNT(*) AS score_count
             FROM submission_criteria sc
             JOIN submissions s ON s.id = sc.submission_id
             JOIN assignments a ON a.id = s.assignment_id
             WHERE a.id = ?
               AND a.instructor_id = ?
               AND s.grade IS NOT NULL
             GROUP BY sc.criterion_name
             ORDER BY average_score ASC'
        );

        if (!$stmt) {
            throw new RuntimeException('Could not load criterion scores.');
        }

        $stmt->bind_param('ii', $selectedAssignmentId, $instructorId);
        $stmt->execute();
        $criteriaPerformance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$db->close();

// The results are sorted from the lowest score to the highest.
$lowestCriterion = $criteriaPerformance[0]['criterion_name'] ?? '—';

// Show criteria below 70% in the common-problems section.
$weakCriteria = array_filter(
    $criteriaPerformance,
    static fn($item) => (float) $item['average_score'] < 70
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EssayIQ - Instructor Analytics</title>
    <link rel="stylesheet" href="../assets/css/instructor.css">
</head>
<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="container">
    <section class="page-header">
        <h1>Student <span class="gradient-text">Analytics</span></h1>
        <p>Monitor student performance and identify common writing problems.</p>

        <!-- Reload analytics when a different assignment is selected. -->
        <form method="get" action="analytics.php" class="analytics-filter">
            <label for="analyticsAssignment">Select Assignment</label>

            <select
                id="analyticsAssignment"
                name="assignment_id"
                onchange="this.form.submit()"
                <?= !$assignments ? 'disabled' : '' ?>
            >
                <?php if (!$assignments): ?>
                    <option value="">No assignments available</option>
                <?php else: ?>
                    <?php foreach ($assignments as $assignment): ?>
                        <option
                            value="<?= (int) $assignment['id'] ?>"
                            <?= (int) $assignment['id'] === $selectedAssignmentId
                                ? 'selected'
                                : '' ?>
                        >
                            <?= analytics_h($assignment['title']) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </form>
    </section>

    <?php if ($error !== ''): ?>
        <p role="alert" class="analytics-empty-state">
            <?= analytics_h($error) ?>
        </p>
    <?php endif; ?>

    <?php if (!$assignments): ?>
        <p class="analytics-empty-state">
            Create an assignment first. Analytics will appear when submissions
            and grading data are available.
        </p>
    <?php else: ?>

        <?php if ($essaysGraded === 0): ?>
            <p class="analytics-empty-state">
                No graded submissions for this assignment yet.
            </p>
        <?php endif; ?>

        <section class="analytics-grid">
            <article class="analytics-card">
                <div class="analytics-icon">★</div>
                <div>
                    <span class="analytics-label">Average Score</span>
                    <h2>
                        <?= $averageScore === null
                            ? '—'
                            : number_format($averageScore, 1) . '%' ?>
                    </h2>
                    <p>Average of graded submissions</p>
                </div>
            </article>

            <article class="analytics-card">
                <div class="analytics-icon">✓</div>
                <div>
                    <span class="analytics-label">Essays Graded</span>
                    <h2><?= $essaysGraded ?></h2>
                    <p>For this assignment</p>
                </div>
            </article>

            <article class="analytics-card">
                <div class="analytics-icon">👥</div>
                <div>
                    <span class="analytics-label">Active Students</span>
                    <h2><?= $activeStudents ?></h2>
                    <p>Students who submitted</p>
                </div>
            </article>

            <article class="analytics-card">
                <div class="analytics-icon">!</div>
                <div>
                    <span class="analytics-label">Lowest Criterion</span>
                    <h2 class="issue-text">
                        <?= analytics_h($lowestCriterion) ?>
                    </h2>
                    <p>Based on saved criterion scores</p>
                </div>
            </article>
        </section>

        <section class="analytics-section">
            <div class="analytics-section-header">
                <div>
                    <h2>Performance by Criteria</h2>
                    <p>Average student performance across grading criteria.</p>
                </div>
                <span class="analytics-badge">Recorded Scores</span>
            </div>

            <?php if (!$criteriaPerformance): ?>
                <p class="analytics-empty-state">
                    Criterion scores will appear after grading saves scores
                    for each submission.
                </p>
            <?php else: ?>
                <div class="performance-list">
                    <?php foreach ($criteriaPerformance as $criterion): ?>
                        <?php
                        // Keep each progress bar between 0% and 100%.
                        $score = max(
                            0,
                            min(100, (float) $criterion['average_score'])
                        );
                        ?>

                        <div class="performance-row">
                            <div class="performance-info">
                                <span>
                                    <?= analytics_h($criterion['criterion_name']) ?>
                                </span>
                                <strong><?= number_format($score, 1) ?>%</strong>
                            </div>

                            <div class="progress-bar">
                                <div
                                    class="progress-fill"
                                    style="width: <?= $score ?>%;"
                                ></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="analytics-section">
            <div class="analytics-section-header">
                <div>
                    <h2>Common Writing Problems</h2>
                    <p>Criteria with an average score below 70%.</p>
                </div>
            </div>

            <?php if (!$criteriaPerformance): ?>
                <p class="analytics-empty-state">
                    No criterion-level grading data is recorded yet.
                </p>
            <?php elseif (!$weakCriteria): ?>
                <p class="analytics-empty-state">
                    No criteria are currently below 70%.
                </p>
            <?php else: ?>
                <div class="problems-grid">
                    <?php foreach ($weakCriteria as $index => $problem): ?>
                        <article class="problem-card">
                            <span class="problem-number">
                                <?= str_pad(
                                    (string) ($index + 1),
                                    2,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>
                            </span>

                            <div>
                                <h3>
                                    <?= analytics_h($problem['criterion_name']) ?>
                                    needs improvement
                                </h3>
                                <p>
                                    Average score:
                                    <?= number_format(
                                        (float) $problem['average_score'],
                                        1
                                    ) ?>%
                                    across <?= (int) $problem['score_count'] ?>
                                    recorded score(s).
                                </p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php endif; ?>
</main>

<script src="../assets/js/instructor.js"></script>
</body>
</html>