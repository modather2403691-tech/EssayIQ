<?php
require_once __DIR__ . '/../includes/ai-auth.php';
require_once __DIR__ . '/../includes/gemini.php';
require_once __DIR__ . '/../includes/grading-service.php';

header('Content-Type: application/json; charset=utf-8');

function essayiq_ai_json_error(string $message, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') essayiq_ai_json_error('Use a review action from the AI grading page.', 405);
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) essayiq_ai_json_error('The request could not be read.');
if (!hash_equals((string) ($_SESSION['ai_csrf_token'] ?? ''), (string) ($payload['csrf_token'] ?? ''))) {
    essayiq_ai_json_error('Your session check expired. Refresh the page and try again.', 403);
}
$submissionId = filter_var($payload['submission_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string) ($payload['action'] ?? '');
if (!$submissionId || !in_array($action, ['evaluate', 'revise'], true)) essayiq_ai_json_error('Choose a valid essay review action.');

try {
    $submission = essayiq_ai_get_submission($conn, (int) $submissionId);
    if (!$submission) essayiq_ai_json_error('This essay is not available to your account.', 404);
    $submission['max_score'] = max(0.01, (float) ($submission['max_score'] ?? 100));
    $previousFeedback = [];
    if ($action === 'revise' && !empty($submission['grading_run_id'])) {
        $previousFeedback = essayiq_ai_get_feedback_items($conn, (int) $submission['grading_run_id']);
    }
    $result = essayiq_gemini_evaluate($submission, $action === 'revise', $previousFeedback);
    $saved = essayiq_ai_persist_evaluation($conn, $submission, $result, $action, (int) $_SESSION['user_id']);
    echo json_encode(['ok' => true, 'action' => $action, 'score' => $saved['score'], 'max_score' => $saved['max_score'], 'comparison_url' => '/EssayIQ/ai/essay-comparison.php?id=' . (int) $submissionId], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('EssayIQ AI review failed: ' . $exception->getMessage());
    essayiq_ai_json_error($exception instanceof RuntimeException ? $exception->getMessage() : 'The AI review could not be saved. Check the database setup and try again.', 500);
}
