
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

$assignments = [];
$criteriaPerformance = [];
$error = '';

$selectedAssignmentId = filter_input(
    INPUT_GET,
    'assignment_id',
    FILTER_VALIDATE_INT
) ?: 0;

$averageScore = null;
$essaysGraded = 0;
$activeStudents = 0;
$selectedAssignment = null;

function analytics_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

try {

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
        throw new RuntimeException('Could not prepare criterion scores.');
    }

    // Load instructor assignments with their course names and submission counts.
    $stmt = $db->prepare(
        "SELECT
            a.id,
            a.title,
            a.due_date,
            a.max_score,
            c.course_name,
            COUNT(s.id) AS submission_count,
            SUM(s.grade IS NOT NULL) AS graded_count
         FROM assignments a
         LEFT JOIN courses c ON c.id = a.course_id
         LEFT JOIN submissions s ON s.assignment_id = a.id
         WHERE a.instructor_id = ?
         GROUP BY
            a.id, a.title, a.due_date, a.max_score, c.course_name
         ORDER BY a.id DESC"
    );

    if (!$stmt) {
        throw new RuntimeException('Could not load assignments.');
    }

    $stmt->bind_param('i', $instructorId);
    $stmt->execute();

    $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!$selectedAssignmentId && $assignments) {
        $selectedAssignmentId = (int)$assignments[0]['id'];
    }

    $validIds = array_map(
        static fn($assignment) => (int)$assignment['id'],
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

        foreach ($assignments as $assignment) {
            if ((int)$assignment['id'] === $selectedAssignmentId) {
                $selectedAssignment = $assignment;
                break;
            }
        }

        // Summary statistics.
        $stmt = $db->prepare(
            "SELECT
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
             WHERE a.id = ? AND a.instructor_id = ?"
        );

        if (!$stmt) {
            throw new RuntimeException('Could not calculate analytics.');
        }

        $stmt->bind_param('ii', $selectedAssignmentId, $instructorId);
        $stmt->execute();

        $summary = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($summary) {
            $activeStudents = (int)$summary['active_students'];
            $essaysGraded = (int)$summary['graded_count'];

            if ($summary['average_score'] !== null) {
                $averageScore = (float)$summary['average_score'];
            }
        }

        // Average score for each criterion.
        $stmt = $db->prepare(
            "SELECT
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
             ORDER BY average_score ASC"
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

$lowestCriterion = $criteriaPerformance[0]['criterion_name'] ?? '—';

$weakCriteria = array_filter(
    $criteriaPerformance,
    static fn($item) => (float)$item['average_score'] < 70
);
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>EssayIQ - Instructor Analytics</title>

    <link rel="stylesheet" href="../assets/css/instructor.css">

    <style>

        .analytics-page {
            width: min(1200px, 94%);
            margin: auto;
            padding: 40px 0 60px;
        }

        .analytics-header {
            margin-bottom: 30px;
        }

        .analytics-header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .gradient-text {
            background: linear-gradient(
                90deg, var(--cyan), var(--blue), var(--violet)
            );
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .analytics-header p {
            color: var(--muted);
            line-height: 1.7;
        }

        .assignments-heading {
            margin: 30px 0 18px;
        }

        .assignments-heading h2 {
            margin-bottom: 7px;
        }

        .assignments-heading p {
            color: var(--muted);
        }

        .assignment-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 18px;
            margin-bottom: 35px;
        }

        .assignment-card {
            display: block;
            position: relative;
            padding: 23px;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            background: var(--glass);
            text-decoration: none;
            color: var(--text);
            transition: .25s ease;
            backdrop-filter: blur(14px);
        }

        .assignment-card:hover {
            transform: translateY(-4px);
            border-color: var(--cyan);
            box-shadow: 0 12px 30px rgba(34, 211, 238, .10);
        }

        .assignment-card.selected {
            border: 1px solid var(--cyan);
            background: rgba(34, 211, 238, .08);
            box-shadow: 0 0 0 2px rgba(34, 211, 238, .08);
        }

        .assignment-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }

        .assignment-card-icon {
            width: 43px;
            height: 43px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: rgba(34, 211, 238, .12);
            font-size: 21px;
        }

        .selected-label {
            font-size: .75rem;
            color: var(--cyan);
            font-weight: 700;
        }

        .assignment-card h3 {
            font-size: 1.1rem;
            margin-bottom: 8px;
            overflow-wrap: anywhere;
        }

        .assignment-course {
            color: var(--cyan);
            font-size: .85rem;
            margin-bottom: 18px;
        }

        .assignment-card-stats {
            display: flex;
            gap: 20px;
            padding-top: 15px;
            border-top: 1px solid var(--glass-border);
        }

        .assignment-card-stats div {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .assignment-card-stats strong {
            font-size: 1.15rem;
        }

        .assignment-card-stats span {
            color: var(--muted);
            font-size: .78rem;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 18px;
            margin: 25px 0;
        }

        .analytics-card {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 23px;
            border-radius: var(--radius);
            background: var(--glass);
            border: 1px solid var(--glass-border);
        }

        .analytics-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            background: rgba(34, 211, 238, .12);
            font-size: 21px;
        }

        .analytics-label {
            color: var(--muted);
            font-size: .85rem;
        }

        .analytics-card h2 {
            font-size: 1.7rem;
            margin: 5px 0;
            overflow-wrap: anywhere;
        }

        .analytics-card p {
            color: var(--muted);
            font-size: .8rem;
        }

        .issue-text {
            font-size: 1.15rem !important;
        }

        .analytics-section {
            margin-top: 25px;
            padding: 26px;
            border-radius: var(--radius);
            background: var(--glass);
            border: 1px solid var(--glass-border);
        }

        .analytics-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .analytics-section-header p {
            color: var(--muted);
            margin-top: 7px;
        }

        .analytics-badge {
            padding: 7px 13px;
            border-radius: 999px;
            background: rgba(34, 211, 238, .1);
            color: var(--cyan);
            font-size: .8rem;
        }

        .performance-row {
            margin-bottom: 23px;
        }

        .performance-info {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 10px;
        }

        .progress-bar {
            height: 9px;
            background: rgba(255,255,255,.08);
            border-radius: 99px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--cyan), var(--violet));
            border-radius: 99px;
        }

        .problems-grid {
            display: grid;
            gap: 14px;
        }

        .problem-card {
            display: flex;
            align-items: center;
            gap: 17px;
            padding: 17px;
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            background: rgba(248, 113, 113, .05);
        }

        .problem-number {
            color: #fca5a5;
            font-size: 1.3rem;
            font-weight: 700;
        }

        .problem-card h3 {
            margin-bottom: 6px;
        }

        .problem-card p {
            color: var(--muted);
            font-size: .9rem;
        }

        .analytics-empty-state {
            padding: 20px;
            margin: 15px 0;
            border: 1px solid var(--glass-border);
            border-radius: 13px;
            color: var(--muted);
            background: var(--glass);
            line-height: 1.7;
        }

        @media(max-width: 600px) {
            .analytics-header h1 {
                font-size: 2rem;
            }

            .analytics-section {
                padding: 19px;
            }
        }

    </style>

</head>

<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="analytics-page">

    <section class="analytics-header">

        <h1>
            Student <span class="gradient-text">Analytics</span>
        </h1>

        <p>
            Monitor student performance and identify common writing problems.
        </p>

    </section>

    <?php if ($error !== ''): ?>
        <p role="alert" class="analytics-empty-state">
            <?= analytics_h($error) ?>
        </p>
    <?php endif; ?>

    <section>

        <div class="assignments-heading">
            <h2>My Assignments</h2>
            <p>Select an assignment to view its performance analytics.</p>
        </div>

        <?php if (!$assignments): ?>

            <div class="analytics-empty-state">
                You haven't created any assignments yet.
                <a href="create-assignment.php">Create your first assignment</a>.
            </div>

        <?php else: ?>

            <div class="assignment-cards">

                <?php foreach ($assignments as $assignment): ?>

                    <a
                        href="analytics.php?assignment_id=<?= (int)$assignment['id'] ?>"
                        class="assignment-card <?= (int)$assignment['id'] === $selectedAssignmentId ? 'selected' : '' ?>"
                    >

                        <div class="assignment-card-top">

                            <span class="assignment-card-icon">📝</span>

                            <?php if ((int)$assignment['id'] === $selectedAssignmentId): ?>
                                <span class="selected-label">SELECTED</span>
                            <?php endif; ?>

                        </div>

                        <h3><?= analytics_h($assignment['title']) ?></h3>

                        <p class="assignment-course">
                            📚 <?= analytics_h($assignment['course_name'] ?: 'No course assigned') ?>
                        </p>

                        <div class="assignment-card-stats">

                            <div>
                                <strong><?= (int)$assignment['submission_count'] ?></strong>
                                <span>Submissions</span>
                            </div>

                            <div>
                                <strong><?= (int)$assignment['graded_count'] ?></strong>
                                <span>Graded</span>
                            </div>

                            <div>
                                <strong><?= (int)$assignment['max_score'] ?></strong>
                                <span>Max Score</span>
                            </div>

                        </div>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <?php if ($selectedAssignment): ?>

        <section class="analytics-section">

            <div class="analytics-section-header">

                <div>
                    <h2>
                        <?= analytics_h($selectedAssignment['title']) ?>
                    </h2>

                    <p>
                        Assignment performance overview
                    </p>
                </div>

                <span class="analytics-badge">Selected Assignment</span>

            </div>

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
                            $score = max(
                                0,
                                min(100, (float)$criterion['average_score'])
                            );
                            ?>

                            <div class="performance-row">

                                <div class="performance-info">
                                    <span>
                                        <?= analytics_h($criterion['criterion_name']) ?>
                                    </span>

                                    <strong>
                                        <?= number_format($score, 1) ?>%
                                    </strong>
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
                                        (string)($index + 1),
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
                                            (float)$problem['average_score'],
                                            1
                                        ) ?>%
                                        across
                                        <?= (int)$problem['score_count'] ?>
                                        recorded score(s).
                                    </p>
                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

        </section>

    <?php endif; ?>

</main>

<script src="../assets/js/instructor.js"></script>

</body>
</html>
