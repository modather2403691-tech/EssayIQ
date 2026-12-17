<?php
session_start();

// Instructor-only page.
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
$error = '';
$success = '';

// The default percentages shown before criteria are saved.
$criteria = [
    'Grammar' => [
        'description' => 'Grammar, spelling, and sentence correctness.',
        'weight' => 20
    ],
    'Structure' => [
        'description' => 'Organization and structure of the essay.',
        'weight' => 20
    ],
    'Content' => [
        'description' => 'Relevance, ideas, and quality of arguments.',
        'weight' => 30
    ],
    'Coherence' => [
        'description' => 'Logical flow and connection between ideas.',
        'weight' => 30
    ]
];

// Keep the selected assignment when the page loads or the form is saved.
$selectedAssignmentId = (int) (
    $_POST['assignment_id']
    ?? $_GET['assignment_id']
    ?? 0
);

// Escape text before displaying it in the page.
function grading_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    // Create the table if it does not exist yet.
    $db->query("
        CREATE TABLE IF NOT EXISTS grading_criteria (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT NOT NULL,
            criterion_name VARCHAR(100) NOT NULL,
            weight TINYINT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_assignment_criterion
                (assignment_id, criterion_name),
            CONSTRAINT fk_grading_criteria_assignment
                FOREIGN KEY (assignment_id) REFERENCES assignments(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if ($db->error) {
        throw new RuntimeException('Could not create the criteria table.');
    }

    // Load assignments belonging to the signed-in instructor.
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

    // Select the first assignment automatically if none was chosen.
    if (!$selectedAssignmentId && $assignments) {
        $selectedAssignmentId = (int) $assignments[0]['id'];
    }

    // Make sure the selected assignment belongs to this instructor.
    $assignmentIds = array_map(
        static fn($assignment) => (int) $assignment['id'],
        $assignments
    );

    if (
        $selectedAssignmentId &&
        !in_array($selectedAssignmentId, $assignmentIds, true)
    ) {
        $selectedAssignmentId = 0;
        $error = 'This assignment is not available in your account.';
    }

    // Save the submitted percentages.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedAssignmentId) {
        $postedWeights = $_POST['weights'] ?? [];
        $totalWeight = 0;

        // Check every percentage and calculate the total.
        foreach ($criteria as $name => $details) {
            $value = $postedWeights[$name] ?? '';

            if (
                $value === '' ||
                !is_numeric($value) ||
                $value < 0 ||
                $value > 100
            ) {
                throw new RuntimeException(
                    'Each criterion must have a number between 0 and 100.'
                );
            }

            $criteria[$name]['weight'] = (int) $value;
            $totalWeight += (int) $value;
        }

        // A total below 100 is allowed, but a total above 100 is rejected.
        if ($totalWeight > 100) {
            throw new RuntimeException(
                "The total cannot be more than 100%. Current total: {$totalWeight}%."
            );
        }

        // Save all the criteria together as one database transaction.
        $db->begin_transaction();

        try {
            $save = $db->prepare(
                'INSERT INTO grading_criteria
                    (assignment_id, criterion_name, weight)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE weight = VALUES(weight)'
            );

            if (!$save) {
                throw new RuntimeException('Could not prepare criteria save.');
            }

            foreach ($criteria as $name => $details) {
                $weight = (int) $details['weight'];
                $save->bind_param(
                    'isi',
                    $selectedAssignmentId,
                    $name,
                    $weight
                );

                if (!$save->execute()) {
                    throw new RuntimeException('Could not save criteria.');
                }
            }

            $save->close();
            $db->commit();
            $success = 'Grading criteria saved successfully.';
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    // Load saved percentages for the selected assignment.
    if ($selectedAssignmentId) {
        $stmt = $db->prepare(
            'SELECT criterion_name, weight
             FROM grading_criteria
             WHERE assignment_id = ?'
        );

        if (!$stmt) {
            throw new RuntimeException('Could not load saved criteria.');
        }

        $stmt->bind_param('i', $selectedAssignmentId);
        $stmt->execute();
        $savedCriteria = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($savedCriteria as $saved) {
            $name = $saved['criterion_name'];

            if (isset($criteria[$name])) {
                $criteria[$name]['weight'] = (int) $saved['weight'];
            }
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$db->close();

// Calculate the total currently displayed on the page.
$totalWeight = array_sum(array_column($criteria, 'weight'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EssayIQ - Grading Criteria</title>
    <link rel="stylesheet" href="../assets/css/instructor.css">
</head>
<body>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="container">
    <section class="page-header">
        <h1>Grading <span class="gradient-text">Criteria</span></h1>
        <p>Define the criteria used to evaluate student essays.</p>
    </section>

    <section class="criteria-card">
        <div class="criteria-header">
            <h2>Assignment Criteria</h2>
            <p>Set the percentage for each grading criterion.</p>
        </div>

        <?php if ($error !== ''): ?>
            <p role="alert" class="analytics-empty-state">
                <?= grading_h($error) ?>
            </p>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <p class="analytics-empty-state">
                <?= grading_h($success) ?>
            </p>
        <?php endif; ?>

        <?php if (!$assignments): ?>
            <p class="analytics-empty-state">
                No assignments are saved for your instructor account yet.
                Create an assignment first, then set its grading criteria.
            </p>
        <?php else: ?>

            <!-- Load the selected assignment when the dropdown changes. -->
            <form method="get" action="grading-criteria.php" class="form-group">
                <label for="assignment">Assignment</label>
                <select
                    id="assignment"
                    name="assignment_id"
                    onchange="this.form.submit()"
                >
                    <?php foreach ($assignments as $assignment): ?>
                        <option
                            value="<?= (int) $assignment['id'] ?>"
                            <?= (int) $assignment['id'] === $selectedAssignmentId
                                ? 'selected'
                                : '' ?>
                        >
                            <?= grading_h($assignment['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <!-- Submit the selected assignment and its criterion percentages. -->
            <form method="post" action="grading-criteria.php" id="criteria-form">
                <input
                    type="hidden"
                    name="assignment_id"
                    value="<?= $selectedAssignmentId ?>"
                >

                <div class="criteria-list">
                    <?php foreach ($criteria as $name => $details): ?>
                        <div class="criteria-row">
                            <div>
                                <h3><?= grading_h($name) ?></h3>
                                <p><?= grading_h($details['description']) ?></p>
                            </div>

                            <input
                                type="number"
                                name="weights[<?= grading_h($name) ?>]"
                                value="<?= (int) $details['weight'] ?>"
                                min="0"
                                max="100"
                                required
                                aria-label="<?= grading_h($name) ?> percentage"
                            >

                            <span>%</span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="criteria-total">
                    <span>Total Weight</span>
                    <strong id="criteria-total"><?= $totalWeight ?>%</strong>
                </div>

                <div class="criteria-actions">
                    <button type="submit" class="btn btn-primary">
                        Save Grading Criteria
                    </button>
                </div>
            </form>

        <?php endif; ?>
    </section>
</main>

<script>
// Update the total as the instructor edits the percentages.
const form = document.getElementById('criteria-form');
const inputs = document.querySelectorAll(
    '.criteria-list input[type="number"]'
);
const totalDisplay = document.getElementById('criteria-total');

function updateTotal() {
    const total = [...inputs].reduce(
        (sum, input) => sum + Number(input.value || 0),
        0
    );

    if (totalDisplay) {
        totalDisplay.textContent = total + '%';
        totalDisplay.style.color = total > 100 ? '#ff6b6b' : '#4ade80';
    }

    return total;
}

// Recalculate the total whenever a percentage changes.
inputs.forEach(input => {
    input.addEventListener('input', updateTotal);
});

// Stop submission when the total is over 100.
// PHP checks the total too, even if JavaScript is disabled.
if (form) {
    form.addEventListener('submit', event => {
        if (updateTotal() > 100) {
            event.preventDefault();
            alert('The total weight cannot be more than 100%.');
        }
    });
}

updateTotal();
</script>

<script src="../assets/js/instructor.js"></script>
</body>
</html>