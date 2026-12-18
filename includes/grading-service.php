<?php
/**
 * Shared AI grading persistence.
 *
 * Validates a Gemini evaluation (five criteria, 0-20 each) and stores it in
 * grading_runs / grading_criterion_scores / essay_feedback_items (and
 * essay_revisions for a revision). Used by ai/actions.php (instructor/admin)
 * and by the student submission flow, so both follow identical rules.
 */

/**
 * @param array  $submission Row with id, essay_text, max_score.
 * @param array  $result     Decoded output of essayiq_gemini_evaluate().
 * @param string $action     'evaluate' or 'revise'.
 * @param int    $graderId   users.id recorded as graded_by / created_by.
 * @return array{score: float, max_score: float, run_id: int}
 * @throws RuntimeException when the AI output is invalid.
 */
function essayiq_ai_persist_evaluation(mysqli $conn, array $submission, array $result, string $action, int $graderId): array
{
    $submissionId = (int) $submission['id'];
    $maxScore = max(0.01, (float) ($submission['max_score'] ?? 100));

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
    $overallScore = round(($rawTotal / 100) * $maxScore, 2);

    $conn->begin_transaction();
    try {
        $revisionId = null;
        if ($action === 'revise') {
            $revisionStmt = $conn->prepare('INSERT INTO essay_revisions (submission_id, created_by, original_text, revised_text, change_summary) VALUES (?, ?, ?, ?, ?)');
            $originalText = (string) $submission['essay_text'];
            $changeSummary = (string) ($result['change_summary'] ?? '');
            $revisionStmt->bind_param('iisss', $submissionId, $graderId, $originalText, $reviewedText, $changeSummary);
            $revisionStmt->execute();
            $revisionId = (int) $conn->insert_id;
            $revisionStmt->close();
        }
        $runStmt = $conn->prepare("INSERT INTO grading_runs (submission_id, graded_by, status, model_provider, model_name, overall_score, max_score, confidence_percent, overall_explanation, essay_revision_id, completed_at) VALUES (?, ?, 'completed', 'Gemini', ?, ?, ?, ?, ?, ?, NOW())");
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
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return ['score' => $overallScore, 'max_score' => $maxScore, 'run_id' => $runId];
}
