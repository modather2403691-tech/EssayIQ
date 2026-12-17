<?php
require_once __DIR__ . '/../includes/ai-auth.php';
require_once __DIR__ . '/../includes/gemini.php';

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
    if (count($result['criteria'] ?? []) !== 5 || count($result['feedback'] ?? []) > 25) {
        throw new RuntimeException('The AI response did not contain a valid five-criterion review. Please try again.');
    }
    $validKeys = ['grammar', 'sentence_structure', 'style', 'content', 'coherence'];
    $seen = [];
    $rawTotal = 0.0;
    foreach ($result['criteria'] as $criterion) {
        if (!is_array($criterion) || !in_array($criterion['criterion_key'] ?? '', $validKeys, true)
            || isset($seen[$criterion['criterion_key']]) || !is_numeric($criterion['score'] ?? null)
            || (float) $criterion['score'] < 0 || (float) $criterion['score'] > 20
            || !is_string($criterion['explanation'] ?? null) || !is_string($criterion['evidence'] ?? null)) {
            throw new RuntimeException('The AI response contained invalid rubric data. Please try again.');
        }
        $seen[$criterion['criterion_key']] = true;
        $rawTotal += (float) $criterion['score'];
    }
    if (count($seen) !== 5 || !is_numeric($result['confidence_percent'] ?? null)
        || (float) $result['confidence_percent'] < 0 || (float) $result['confidence_percent'] > 100) {
        throw new RuntimeException('The AI response contained invalid score or confidence data. Please try again.');
    }
    $reviewedText = $action === 'revise' ? (string) ($result['revised_text'] ?? '') : (string) $submission['essay_text'];
    if ($action === 'revise' && ($reviewedText === '' || strlen($reviewedText) > 60000)) {
        throw new RuntimeException('The AI revision was empty or exceeded the supported length.');
    }
    $maxScore = (float) $submission['max_score'];
    $overallScore = round(($rawTotal / 100) * $maxScore, 2);

    $conn->begin_transaction();
    $revisionId = null;
    if ($action === 'revise') {
        $revisionStmt = $conn->prepare('INSERT INTO essay_revisions (submission_id, created_by, original_text, revised_text, change_summary) VALUES (?, ?, ?, ?, ?)');
        $creatorId = (int) $_SESSION['user_id'];
        $originalText = (string) $submission['essay_text'];
        $changeSummary = (string) ($result['change_summary'] ?? '');
        $revisionStmt->bind_param('iisss', $submissionId, $creatorId, $originalText, $reviewedText, $changeSummary);
        $revisionStmt->execute();
        $revisionId = (int) $conn->insert_id;
        $revisionStmt->close();
    }
    $runStmt = $conn->prepare("INSERT INTO grading_runs (submission_id, graded_by, status, model_provider, model_name, overall_score, max_score, confidence_percent, overall_explanation, essay_revision_id, completed_at) VALUES (?, ?, 'completed', 'Gemini', ?, ?, ?, ?, ?, ?, NOW())");
    $graderId = (int) $_SESSION['user_id'];
    $modelName = (string) ($result['_model'] ?? 'unknown');
    $confidence = (float) $result['confidence_percent'];
    $explanation = (string) $result['overall_explanation'];
    $runStmt->bind_param('iisdddsi', $submissionId, $graderId, $modelName, $overallScore, $maxScore, $confidence, $explanation, $revisionId);
    $runStmt->execute();
    $runId = (int) $conn->insert_id;
    $runStmt->close();

    $criterionStmt = $conn->prepare('INSERT INTO grading_criterion_scores (grading_run_id, criterion_key, criterion_name, weight_percent, score, max_score, explanation, evidence) VALUES (?, ?, ?, 20, ?, 20, ?, ?)');
    foreach ($result['criteria'] as $criterion) {
        $key = (string) $criterion['criterion_key'];
        $name = (string) $criterion['criterion_name'];
        $score = (float) $criterion['score'];
        $criterionExplanation = (string) $criterion['explanation'];
        $evidence = (string) $criterion['evidence'];
        $criterionStmt->bind_param('issdss', $runId, $key, $name, $score, $criterionExplanation, $evidence);
        $criterionStmt->execute();
    }
    $criterionStmt->close();

    $feedbackStmt = $conn->prepare('INSERT INTO essay_feedback_items (grading_run_id, category, severity, start_offset, end_offset, excerpt, explanation, suggestion) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($result['feedback'] as $item) {
        if (!is_array($item) || !in_array($item['category'] ?? '', ['Grammar', 'Sentence Structure', 'Style', 'Content', 'Coherence'], true)
            || !in_array($item['severity'] ?? '', ['info', 'suggestion', 'issue'], true)) continue;
        $excerpt = (string) ($item['excerpt'] ?? '');
        $start = $excerpt === '' ? false : strpos($reviewedText, $excerpt);
        $end = $start === false ? null : $start + strlen($excerpt);
        $startValue = $start === false ? null : $start;
        $category = (string) $item['category'];
        $severity = (string) $item['severity'];
        $feedbackExplanation = (string) ($item['explanation'] ?? '');
        $suggestion = (string) ($item['suggestion'] ?? '');
        $feedbackStmt->bind_param('issiisss', $runId, $category, $severity, $startValue, $end, $excerpt, $feedbackExplanation, $suggestion);
        $feedbackStmt->execute();
    }
    $feedbackStmt->close();
    $conn->commit();
    echo json_encode(['ok' => true, 'action' => $action, 'score' => $overallScore, 'max_score' => $maxScore, 'comparison_url' => '/EssayIQ/ai/essay-comparison.php?id=' . (int) $submissionId], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('EssayIQ AI review failed: ' . $exception->getMessage());
    essayiq_ai_json_error($exception instanceof RuntimeException ? $exception->getMessage() : 'The AI review could not be saved. Check the database setup and try again.', 500);
}
