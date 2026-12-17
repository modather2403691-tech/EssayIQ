<?php
require_once __DIR__ . '/../includes/admin-auth.php';

header('Content-Type: application/json; charset=utf-8');

function grading_review_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    grading_review_response(405, ['ok' => false, 'message' => 'This action requires a POST request.']);
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    grading_review_response(400, ['ok' => false, 'message' => 'The request could not be read.']);
}
$submittedToken = (string) ($payload['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['admin_review_csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
    grading_review_response(403, ['ok' => false, 'message' => 'Your session check expired. Refresh the page and try again.']);
}

$runId = filter_var($payload['grading_run_id'] ?? null, FILTER_VALIDATE_INT);
$decision = (string) ($payload['decision'] ?? '');
$note = trim((string) ($payload['note'] ?? ''));
if (!$runId || !in_array($decision, ['approve', 'return'], true)) {
    grading_review_response(422, ['ok' => false, 'message' => 'Choose a valid grading review decision.']);
}
if ($decision === 'return' && $note === '') {
    grading_review_response(422, ['ok' => false, 'message' => 'Add a short note explaining what needs review.']);
}
if (mb_strlen($note) > 2000) {
    grading_review_response(422, ['ok' => false, 'message' => 'Keep the review note under 2,000 characters.']);
}

$reviewStatus = $decision === 'approve' ? 'approved' : 'changes_requested';
$adminId = (int) $_SESSION['user_id'];
$adminName = (string) ($_SESSION['user_name'] ?? 'Administrator');

try {
    $conn->begin_transaction();
    $runStmt = $conn->prepare(
        'SELECT id, submission_id, overall_score, max_score, essay_revision_id
         FROM grading_runs WHERE id = ? AND status = \'completed\' FOR UPDATE'
    );
    $runStmt->bind_param('i', $runId);
    $runStmt->execute();
    $run = $runStmt->get_result()->fetch_assoc();
    $runStmt->close();

    if (!$run || $run['essay_revision_id'] !== null) {
        $conn->rollback();
        grading_review_response(404, ['ok' => false, 'message' => 'That original essay evaluation is not available for review.']);
    }

    $updateStmt = $conn->prepare(
        'UPDATE grading_runs
         SET review_status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
         WHERE id = ?'
    );
    $updateStmt->bind_param('sisi', $reviewStatus, $adminId, $note, $runId);
    $updateStmt->execute();
    $updateStmt->close();

    $action = $decision === 'approve' ? 'essay_grade_approved' : 'essay_grade_returned';
    $entityType = 'submission';
    $entityId = (string) $run['submission_id'];
    $score = number_format((float) $run['overall_score'], 2) . '/' . number_format((float) $run['max_score'], 2);
    $summary = $decision === 'approve'
        ? 'Reviewed and approved AI grading run #' . $runId . ' (' . $score . ').'
        : 'Returned AI grading run #' . $runId . ' for review (' . $score . ').';
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $logStmt = $conn->prepare(
        'INSERT INTO admin_activity_logs (admin_id, admin_name, action, entity_type, entity_id, summary, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $logStmt->bind_param('issssss', $adminId, $adminName, $action, $entityType, $entityId, $summary, $ipAddress);
    $logStmt->execute();
    $logStmt->close();
    $conn->commit();

    grading_review_response(200, [
        'ok' => true,
        'message' => $decision === 'approve' ? 'AI evaluation marked as reviewed and approved.' : 'AI evaluation returned for review.',
        'review_status' => $reviewStatus,
    ]);
} catch (Throwable $exception) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('EssayIQ grading review action failed: ' . $exception->getMessage());
    grading_review_response(500, ['ok' => false, 'message' => 'The review decision could not be saved. Check the database migration and try again.']);
}
