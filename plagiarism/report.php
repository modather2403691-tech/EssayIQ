<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/plagiarism.php';

if (empty($_SESSION['plagiarism_csrf_token'])) {
    $_SESSION['plagiarism_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals((string) $_SESSION['plagiarism_csrf_token'], $submittedToken)) {
        http_response_code(403);
        exit('Your session check expired. Refresh the page and try again.');
    }

    $submissionId = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$submissionId || $submissionId < 1) {
        http_response_code(400);
        exit('Choose a valid essay submission.');
    }

    $submissionStmt = $conn->prepare('SELECT essay_text FROM submissions WHERE id = ? LIMIT 1');
    $submissionStmt->bind_param('i', $submissionId);
    $submissionStmt->execute();
    $submission = $submissionStmt->get_result()->fetch_assoc();
    $submissionStmt->close();
    if (!$submission) {
        http_response_code(404);
        exit('This essay submission is no longer available.');
    }

    if (!essayiq_plagiarism_tokens((string) $submission['essay_text'])) {
        $_SESSION['plagiarism_flash'] = [
            'submission_id' => (int) $submissionId,
            'type' => 'warning',
            'message' => 'This essay is empty, so it cannot be scanned.',
        ];
        header('Location: /EssayIQ/plagiarism/report.php?submission_id=' . (int) $submissionId . '#scan-details');
        exit;
    }

    set_time_limit(120);
    $provider = 'internal-8-word-v1';
    $reportId = 0;
    $transactionStarted = false;

    try {
        $pendingStmt = $conn->prepare(
            "INSERT INTO similarity_reports (submission_id, status, provider) VALUES (?, 'pending', ?)"
        );
        $pendingStmt->bind_param('is', $submissionId, $provider);
        $pendingStmt->execute();
        $reportId = (int) $conn->insert_id;
        $pendingStmt->close();

        $sourceStmt = $conn->prepare(
            "SELECT s.id, s.essay_text, u.name AS student_name, a.title AS assignment_title
             FROM submissions s
             INNER JOIN users u ON u.id = s.student_id
             INNER JOIN assignments a ON a.id = s.assignment_id
             WHERE s.id <> ? AND TRIM(s.essay_text) <> ''
             ORDER BY s.id ASC"
        );
        $sourceStmt->bind_param('i', $submissionId);
        $sourceStmt->execute();
        $sources = $sourceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $sourceStmt->close();

        $scan = essayiq_compare_internal_essays((string) $submission['essay_text'], (int) $submissionId, $sources);

        $conn->begin_transaction();
        $transactionStarted = true;
        $matchStmt = $conn->prepare(
            'INSERT INTO similarity_matches
                (similarity_report_id, source_title, source_url, similarity_percent, matched_text, source_excerpt)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($scan['matches'] as $match) {
            $matchStmt->bind_param(
                'issdss',
                $reportId,
                $match['source_title'],
                $match['source_url'],
                $match['similarity_percent'],
                $match['matched_text'],
                $match['source_excerpt']
            );
            $matchStmt->execute();
        }
        $matchStmt->close();

        $completeStmt = $conn->prepare(
            "UPDATE similarity_reports
             SET status = 'completed', overall_similarity_percent = ?, checked_at = NOW()
             WHERE id = ?"
        );
        $completeStmt->bind_param('di', $scan['overall_similarity_percent'], $reportId);
        $completeStmt->execute();
        $completeStmt->close();
        $conn->commit();
        $transactionStarted = false;

        $_SESSION['plagiarism_flash'] = [
            'submission_id' => (int) $submissionId,
            'type' => 'success',
            'message' => 'Internal essay comparison completed and saved.',
        ];
    } catch (Throwable $exception) {
        if ($transactionStarted) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackException) {
                error_log('EssayIQ internal similarity rollback failed: ' . $rollbackException->getMessage());
            }
        }
        if ($reportId > 0) {
            try {
                $failedStmt = $conn->prepare(
                    "UPDATE similarity_reports SET status = 'failed', checked_at = NOW() WHERE id = ?"
                );
                $failedStmt->bind_param('i', $reportId);
                $failedStmt->execute();
                $failedStmt->close();
            } catch (Throwable $failureUpdateException) {
                error_log('EssayIQ failed to save similarity scan status: ' . $failureUpdateException->getMessage());
            }
        }
        error_log('EssayIQ internal similarity scan failed: ' . $exception->getMessage());
        $_SESSION['plagiarism_flash'] = [
            'submission_id' => (int) $submissionId,
            'type' => 'error',
            'message' => 'The internal scan could not be completed. You can try scanning this essay again.',
        ];
    }

    header('Location: /EssayIQ/plagiarism/report.php?submission_id=' . (int) $submissionId . '#scan-details');
    exit;
}

function essayiq_plagiarism_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$search = trim((string) ($_GET['q'] ?? ''));
$search = mb_substr($search, 0, 100, 'UTF-8');
$statusFilter = (string) ($_GET['status'] ?? 'all');
$validFilters = ['all', 'unscanned', 'completed', 'failed', 'review'];
if (!in_array($statusFilter, $validFilters, true)) {
    $statusFilter = 'all';
}

$submissionResult = $conn->query(
    "SELECT s.id, s.submitted_at,
    CHAR_LENGTH(TRIM(s.essay_text)) > 0 AS has_essay_text,
            u.name AS student_name, a.title AS assignment_title, c.course_name,
            sr.id AS report_id, sr.status AS report_status,
            sr.overall_similarity_percent, sr.checked_at
     FROM submissions s
     INNER JOIN users u ON u.id = s.student_id
     INNER JOIN assignments a ON a.id = s.assignment_id
     LEFT JOIN courses c ON c.id = a.course_id
     LEFT JOIN similarity_reports sr ON sr.id = (
         SELECT sr2.id FROM similarity_reports sr2
         WHERE sr2.submission_id = s.id
         ORDER BY sr2.created_at DESC, sr2.id DESC
         LIMIT 1
     )
     ORDER BY s.submitted_at DESC, s.id DESC"
);
$allSubmissions = [];
$stats = ['total' => 0, 'completed' => 0, 'review' => 0, 'similarity_total' => 0.0, 'unscanned' => 0, 'failed' => 0];
while ($row = $submissionResult->fetch_assoc()) {
    $row['similarity'] = $row['overall_similarity_percent'] === null
        ? null
        : (float) $row['overall_similarity_percent'];
    $row['report_status'] = (string) ($row['report_status'] ?? '');
    $row['similarity_level'] = $row['similarity'] === null
        ? ''
        : ($row['similarity'] >= 70 ? 'High' : ($row['similarity'] >= 40 ? 'Review' : 'Low'));

    $stats['total']++;
    if ($row['report_status'] === 'completed' && $row['similarity'] !== null) {
        $stats['completed']++;
        $stats['similarity_total'] += $row['similarity'];
        if ($row['similarity'] >= 40) {
            $stats['review']++;
        }
    } elseif ($row['report_status'] === 'failed') {
        $stats['failed']++;
    } else {
        $stats['unscanned']++;
    }
    $allSubmissions[] = $row;
}

$visibleSubmissions = array_values(array_filter($allSubmissions, static function (array $row) use ($search, $statusFilter): bool {
    if ($search !== '' && stripos(
        $row['student_name'] . ' ' . $row['assignment_title'] . ' ' . $row['course_name'] . ' ' . $row['id'],
        $search
    ) === false) {
        return false;
    }

    if ($statusFilter === 'unscanned' && !in_array($row['report_status'], ['', 'pending'], true)) {
        return false;
    }
    if ($statusFilter === 'completed' && $row['report_status'] !== 'completed') {
        return false;
    }
    if ($statusFilter === 'failed' && $row['report_status'] !== 'failed') {
        return false;
    }
    if ($statusFilter === 'review' && ($row['similarity'] === null || $row['similarity'] < 40)) {
        return false;
    }

    return true;
}));

$selectedSubmissionId = filter_var($_GET['submission_id'] ?? null, FILTER_VALIDATE_INT);
$selectedSubmission = null;
foreach ($allSubmissions as $row) {
    if ($selectedSubmissionId && (int) $row['id'] === (int) $selectedSubmissionId) {
        $selectedSubmission = $row;
        break;
    }
}

$selectedEssayIsEmpty = false;
$selectedMatches = [];
if ($selectedSubmission) {
    $essayStmt = $conn->prepare('SELECT essay_text FROM submissions WHERE id = ? LIMIT 1');
    $essayStmt->bind_param('i', $selectedSubmissionId);
    $essayStmt->execute();
    $selectedEssay = $essayStmt->get_result()->fetch_assoc();
    $essayStmt->close();
    $selectedEssayIsEmpty = !$selectedEssay || !essayiq_plagiarism_tokens((string) $selectedEssay['essay_text']);

    if ($selectedSubmission['report_status'] === 'completed' && $selectedSubmission['similarity'] !== null && !empty($selectedSubmission['report_id'])) {
        $matchesStmt = $conn->prepare(
            'SELECT source_title, source_url, similarity_percent, matched_text, source_excerpt
             FROM similarity_matches
             WHERE similarity_report_id = ?
             ORDER BY similarity_percent DESC, id ASC'
        );
        $matchesStmt->bind_param('i', $selectedSubmission['report_id']);
        $matchesStmt->execute();
        $selectedMatches = $matchesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $matchesStmt->close();
    }
}

$flash = $_SESSION['plagiarism_flash'] ?? null;
unset($_SESSION['plagiarism_flash']);
if (!$selectedSubmission || !$flash || (int) $flash['submission_id'] !== (int) $selectedSubmission['id']) {
    $flash = null;
}
$averageSimilarity = $stats['completed'] > 0 ? $stats['similarity_total'] / $stats['completed'] : null;
$similarityLabel = static function (?float $similarity): string {
    if ($similarity === null) {
        return '—';
    }
    return number_format($similarity, 1) . '%';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Similarity Report - EssayIQ</title>
    <link rel="stylesheet" href="/EssayIQ/assets/css/plagiarism.css?v=5">
</head>
<body class="ieg-app">
<header class="ieg-navbar ieg-admin-navbar">
    <div class="ieg-navbar-container">
        <a class="ieg-navbar-brand" href="/EssayIQ/admin/dashboard.php">
            <svg class="ieg-admin-logo" viewBox="0 0 32 32" fill="none" aria-hidden="true">
                <rect x="2" y="2" width="28" height="28" rx="9" fill="url(#iegAdminLogoGradient)"/>
                <path d="M10 11h12M10 16h8M10 21h5" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
                <circle cx="23" cy="21" r="3" fill="#fff"/>
                <defs><linearGradient id="iegAdminLogoGradient" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#22d3ee"/><stop offset="1" stop-color="#8b5cf6"/></linearGradient></defs>
            </svg>
            <span class="ieg-brand-text"><strong>Essay<span>IQ</span></strong><small>Admin Control Center</small></span>
        </a>
        <div class="ieg-admin-nav-actions">
            <span class="ieg-admin-role-label">Administrator</span>
            <a class="ieg-admin-profile ieg-admin-profile-link" href="/EssayIQ/admin/profile.php" aria-label="Open Admin Profile">
                <span class="ieg-admin-avatar ieg-avatar-photo ieg-photo-clip" id="navAdminAvatar"><span id="navAdminInitials">A</span><img id="navAdminPhoto" alt="" hidden></span>
                <span class="ieg-admin-profile-info"><strong id="navAdminName"><?= essayiq_plagiarism_h($_SESSION['user_name'] ?? 'Administrator') ?></strong><small>Admin Account</small></span>
            </a>
            <button type="button" class="ieg-admin-logout" id="adminLogoutBtn"><span aria-hidden="true">↪</span> Logout</button>
        </div>
    </div>
</header>
<script src="/EssayIQ/assets/js/admin/common.js?v=2"
        data-logout-url="/EssayIQ/auth/logout.php"
        data-admin-name="<?= essayiq_plagiarism_h($_SESSION['user_name'] ?? 'Administrator') ?>"
        data-admin-photo="<?= essayiq_plagiarism_h($adminPhotoUrl ?? '') ?>"></script>

<div class="ieg-dashboard-layout">
    <aside class="ieg-sidebar" aria-label="Module navigation">
        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">Admin</h2>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/dashboard.php">Dashboard</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/users.php">Users</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/submissions.php">Submissions</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/analytics.php">Analytics</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/profile.php">Profile</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/activity-logs.php">Activity Logs</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/admin/risk-monitor.php">Risk Monitor</a>
        </div>
        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">AI Grading</h2>
            <a class="ieg-sidebar-link" href="/EssayIQ/ai/grading.php">Grading</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/ai/feedback.php">Feedback</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/ai/explainable-grading.php">Explainable Grading</a>
            <a class="ieg-sidebar-link" href="/EssayIQ/ai/essay-comparison.php">Essay Comparison</a>
        </div>
        <div class="ieg-sidebar-section">
            <h2 class="ieg-sidebar-heading">Plagiarism</h2>
            <a class="ieg-sidebar-link ieg-sidebar-active" href="/EssayIQ/plagiarism/report.php" aria-current="page">Similarity Report</a>
        </div>
    </aside>

    <main class="ieg-dashboard-content ieg-plagiarism-content" id="main">
        <div class="ieg-dashboard-heading">
            <div>
                <h1 class="ieg-page-title">Similarity Report</h1>
                <p class="ieg-page-description">Compare submitted essays against other essays in this EssayIQ database.</p>
            </div>
            <span class="ieg-plagiarism-scope">Internal comparison</span>
        </div>

        <p class="ieg-muted-note ieg-plagiarism-thresholds">Levels: Low below 40%, Review from 40%, and High from 70%. These thresholds only help prioritize human review.</p>

        <?php if ($flash): ?>
            <div class="ieg-plagiarism-flash ieg-plagiarism-flash-<?= essayiq_plagiarism_h($flash['type']) ?>" role="status">
                <?= essayiq_plagiarism_h($flash['message']) ?>
            </div>
        <?php endif; ?>

        <section class="ieg-stats-grid ieg-plagiarism-stats" aria-label="Similarity overview">
            <article class="ieg-card"><p>Essay submissions</p><div class="ieg-stat-number"><?= (int) $stats['total'] ?></div><small>All submitted essays</small></article>
            <article class="ieg-card"><p>Completed scans</p><div class="ieg-stat-number"><?= (int) $stats['completed'] ?></div><small><?= (int) $stats['unscanned'] ?> awaiting scan · <?= (int) $stats['failed'] ?> failed</small></article>
            <article class="ieg-card"><p>Review signals</p><div class="ieg-stat-number"><?= (int) $stats['review'] ?></div><small>Similarity at or above 40%</small></article>
            <article class="ieg-card"><p>Average similarity</p><div class="ieg-stat-number"><?= $averageSimilarity === null ? '—' : essayiq_plagiarism_h(number_format($averageSimilarity, 1) . '%') ?></div><small>Completed scans only</small></article>
        </section>

        <section class="ieg-card ieg-dashboard-section" aria-labelledby="submission-list-title">
            <div class="ieg-plagiarism-panel-heading">
                <div>
                    <h2 class="ieg-card-title" id="submission-list-title">Submitted Essays</h2>
                    <p class="ieg-page-description"><?= count($visibleSubmissions) ?> of <?= count($allSubmissions) ?> submissions</p>
                </div>
                <form class="ieg-plagiarism-filters" method="get" action="/EssayIQ/plagiarism/report.php">
                    <label class="ieg-sr-only" for="plagiarism-search">Search submissions</label>
                    <input class="ieg-input" id="plagiarism-search" type="search" name="q" value="<?= essayiq_plagiarism_h($search) ?>" placeholder="Search student, essay, or ID">
                    <label class="ieg-sr-only" for="plagiarism-status">Filter by scan status</label>
                    <select class="ieg-select" id="plagiarism-status" name="status">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All scans</option>
                        <option value="unscanned" <?= $statusFilter === 'unscanned' ? 'selected' : '' ?>>Awaiting scan</option>
                        <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="review" <?= $statusFilter === 'review' ? 'selected' : '' ?>>Review signal</option>
                    </select>
                    <button class="ieg-btn ieg-btn-outline" type="submit">Filter</button>
                </form>
            </div>
            <div class="ieg-table-wrapper">
                <table class="ieg-table">
                    <thead>
                    <tr><th>Essay ID</th><th>Student</th><th>Essay / Assignment</th><th>Submitted</th><th>Similarity</th><th>Level</th><th>Scan</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($visibleSubmissions as $row): ?>
                        <?php
                            $rowReportStatus = $row['report_status'];
                            $isCompleted = $rowReportStatus === 'completed' && $row['similarity'] !== null;
                            $isFailed = $rowReportStatus === 'failed';
                            $statusLabel = $isCompleted ? 'Completed' : ($isFailed ? 'Failed' : ($rowReportStatus === 'pending' ? 'Pending' : 'Not scanned'));
                            $statusClass = $isCompleted ? 'ieg-badge-success' : ($isFailed ? 'ieg-badge-danger' : 'ieg-badge-warning');
                            $levelClass = $row['similarity_level'] === 'High' ? 'ieg-badge-danger' : ($row['similarity_level'] === 'Review' ? 'ieg-badge-warning' : 'ieg-badge-success');
                        ?>
                        <tr>
                            <td><a href="/EssayIQ/admin/submissions.php#submission-<?= (int) $row['id'] ?>">#<?= (int) $row['id'] ?></a></td>
                            <td><?= essayiq_plagiarism_h($row['student_name']) ?></td>
                            <td><strong><?= essayiq_plagiarism_h($row['assignment_title']) ?></strong><small class="ieg-plagiarism-subtitle"><?= essayiq_plagiarism_h($row['course_name'] ?: 'No course') ?></small></td>
                            <td><?= essayiq_plagiarism_h(date('M j, Y', strtotime($row['submitted_at']))) ?></td>
                            <td><strong><?= essayiq_plagiarism_h($similarityLabel($isCompleted ? $row['similarity'] : null)) ?></strong></td>
                            <td>
                                <?php if ($row['similarity_level'] !== ''): ?>
                                    <span class="ieg-badge <?= $levelClass ?>"><?= essayiq_plagiarism_h($row['similarity_level']) ?></span>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td><span class="ieg-badge <?= $statusClass ?>"><?= essayiq_plagiarism_h($statusLabel) ?></span></td>
                            <td>
                                <div class="ieg-plagiarism-actions">
                                    <a class="ieg-plagiarism-link" href="/EssayIQ/plagiarism/report.php?submission_id=<?= (int) $row['id'] ?>#scan-details">View report</a>
                                    <form method="post" action="/EssayIQ/plagiarism/report.php">
                                        <input type="hidden" name="csrf_token" value="<?= essayiq_plagiarism_h($_SESSION['plagiarism_csrf_token']) ?>">
                                        <input type="hidden" name="submission_id" value="<?= (int) $row['id'] ?>">
                                        <button class="ieg-btn ieg-btn-primary ieg-plagiarism-scan-button" type="submit" <?= empty($row['has_essay_text']) ? 'disabled' : '' ?>>
                                            <?= empty($row['has_essay_text']) ? 'Empty essay' : ($isCompleted ? 'Rescan' : ($isFailed ? 'Retry scan' : 'Scan')) ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$visibleSubmissions): ?>
                        <tr><td class="ieg-plagiarism-empty" colspan="8"><?= $allSubmissions ? 'No submissions match these filters.' : 'No essay submissions are available to scan yet.' ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($selectedSubmission): ?>
            <?php
                $selectedComplete = $selectedSubmission['report_status'] === 'completed' && $selectedSubmission['similarity'] !== null;
                $selectedScore = $selectedComplete ? $selectedSubmission['similarity'] : null;
                $selectedLevel = $selectedSubmission['similarity_level'];
                $selectedLevelClass = $selectedLevel === 'High' ? 'ieg-badge-danger' : ($selectedLevel === 'Review' ? 'ieg-badge-warning' : 'ieg-badge-success');
            ?>
            <section class="ieg-card ieg-dashboard-section ieg-plagiarism-detail" id="scan-details" aria-labelledby="scan-detail-title">
                <div class="ieg-plagiarism-panel-heading">
                    <div>
                        <p class="ieg-plagiarism-eyebrow">INTERNAL SCAN · SUBMISSION #<?= (int) $selectedSubmission['id'] ?></p>
                        <h2 class="ieg-card-title" id="scan-detail-title"><?= essayiq_plagiarism_h($selectedSubmission['assignment_title']) ?></h2>
                        <p class="ieg-page-description">
                            <?= essayiq_plagiarism_h($selectedSubmission['student_name']) ?>
                            · Submitted <?= essayiq_plagiarism_h(date('M j, Y', strtotime($selectedSubmission['submitted_at']))) ?>
                            · <a href="/EssayIQ/admin/submissions.php#submission-<?= (int) $selectedSubmission['id'] ?>">Open submission</a>
                        </p>
                    </div>
                    <div class="ieg-plagiarism-score">
                        <strong><?= essayiq_plagiarism_h($similarityLabel($selectedScore)) ?></strong>
                        <span>Overall similarity</span>
                        <?php if ($selectedLevel !== ''): ?><span class="ieg-badge <?= $selectedLevelClass ?>"><?= essayiq_plagiarism_h($selectedLevel) ?> review signal</span><?php endif; ?>
                    </div>
                </div>

                <?php if ($selectedEssayIsEmpty): ?>
                    <p class="ieg-plagiarism-empty">This submission contains no searchable essay text and cannot be scanned.</p>
                <?php elseif ($selectedSubmission['report_status'] === 'failed'): ?>
                    <p class="ieg-plagiarism-empty">The latest internal scan failed. Retry it to create a new report.</p>
                <?php elseif ($selectedSubmission['report_status'] === 'pending'): ?>
                    <p class="ieg-plagiarism-empty">The latest internal scan did not finish. Retry it to create a new report.</p>
                <?php elseif (!$selectedComplete): ?>
                    <p class="ieg-plagiarism-empty">This essay has not been scanned yet. Start an internal comparison to see whether it shares exact passages with another submitted essay.</p>
                <?php elseif ($selectedMatches): ?>
                    <p class="ieg-plagiarism-method">
                        Found matches in <?= count($selectedMatches) ?> other submission<?= count($selectedMatches) === 1 ? '' : 's' ?> from the internal collection.
                        Overall similarity counts matched target words once, even when passages overlap.
                    </p>
                    <div class="ieg-plagiarism-matches">
                        <?php foreach ($selectedMatches as $match): ?>
                            <?php
                                $internalSourceUrl = preg_match('~\A/EssayIQ/admin/submissions\.php#submission-[1-9][0-9]*\z~', (string) $match['source_url'])
                                    ? (string) $match['source_url']
                                    : '';
                            ?>
                            <article class="ieg-plagiarism-match">
                                <div>
                                    <strong>
                                        <?php if ($internalSourceUrl): ?>
                                            <a href="<?= essayiq_plagiarism_h($internalSourceUrl) ?>"><?= essayiq_plagiarism_h($match['source_title']) ?></a>
                                        <?php else: ?>
                                            <?= essayiq_plagiarism_h($match['source_title']) ?>
                                        <?php endif; ?>
                                    </strong>
                                    <span><?= essayiq_plagiarism_h(number_format((float) $match['similarity_percent'], 1)) ?>% of this essay</span>
                                </div>
                                <p class="ieg-plagiarism-passage-label">Matching passage</p>
                                <blockquote><?= essayiq_plagiarism_h($match['matched_text']) ?></blockquote>
                                <p class="ieg-plagiarism-passage-label">Passage in the internal source</p>
                                <blockquote><?= essayiq_plagiarism_h($match['source_excerpt']) ?></blockquote>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="ieg-plagiarism-empty">No exact matching passages of eight or more consecutive words were found in the internal essay collection at scan time.</p>
                <?php endif; ?>

                <?php if (!$selectedEssayIsEmpty): ?>
                    <form class="ieg-plagiarism-detail-action" method="post" action="/EssayIQ/plagiarism/report.php">
                        <input type="hidden" name="csrf_token" value="<?= essayiq_plagiarism_h($_SESSION['plagiarism_csrf_token']) ?>">
                        <input type="hidden" name="submission_id" value="<?= (int) $selectedSubmission['id'] ?>">
                        <button class="ieg-btn ieg-btn-primary" type="submit"><?= $selectedComplete ? 'Run scan again' : 'Run internal scan' ?></button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <p class="ieg-muted-note ieg-plagiarism-footnote">
            Matching uses normalized exact phrases of at least eight consecutive words; case and punctuation are ignored. Shorter overlaps, paraphrases, and material outside this project's submitted essays are not checked. Similarity scores require human review and do not establish plagiarism.
        </p>
    </main>
</div>
</body>
</html>
