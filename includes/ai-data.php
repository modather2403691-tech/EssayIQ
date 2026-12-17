<?php
/** Submission queries scoped to the current AI reviewer. */
function essayiq_ai_list_submissions(mysqli $conn, int $limit = 100): array
{
    $scope = ($_SESSION['user_role'] ?? '') === 'instructor' ? 'WHERE a.instructor_id = ?' : '';
    $sql = "SELECT s.id, s.submitted_at, s.status, u.name AS student_name, a.title AS assignment_title,
                COALESCE(gr.overall_score, s.grade) AS overall_score,
                COALESCE(gr.max_score, a.max_score) AS max_score,
                gr.confidence_percent, gr.overall_explanation, gr.id AS grading_run_id,
                gr.review_status, gr.reviewed_at, gr.review_note,
                reviewer.name AS reviewer_name
            FROM submissions s
            INNER JOIN users u ON u.id = s.student_id
            INNER JOIN assignments a ON a.id = s.assignment_id
            LEFT JOIN grading_runs gr ON gr.id = (
                SELECT gr2.id FROM grading_runs gr2
                WHERE gr2.submission_id = s.id AND gr2.status = 'completed' AND gr2.essay_revision_id IS NULL
                ORDER BY gr2.created_at DESC, gr2.id DESC LIMIT 1
            )
            LEFT JOIN users reviewer ON reviewer.id = gr.reviewed_by
            {$scope}
            ORDER BY s.submitted_at DESC, s.id DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    if (($_SESSION['user_role'] ?? '') === 'instructor') {
        $instructorId = (int) $_SESSION['user_id'];
        $stmt->bind_param('ii', $instructorId, $limit);
    } else {
        $stmt->bind_param('i', $limit);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function essayiq_ai_get_submission(mysqli $conn, int $submissionId): ?array
{
    $instructorScope = ($_SESSION['user_role'] ?? '') === 'instructor';
    $scope = $instructorScope ? ' AND a.instructor_id = ?' : '';
    $sql = "SELECT s.id, s.essay_text, s.submitted_at, s.status, u.id AS student_id,
                u.name AS student_name, a.title AS assignment_title, a.description AS assignment_description,
                a.instructions AS assignment_instructions,
                COALESCE(gr.overall_score, s.grade) AS overall_score,
                COALESCE(gr.max_score, a.max_score) AS max_score,
                gr.confidence_percent, gr.overall_explanation, gr.id AS grading_run_id,
                gr.review_status, gr.reviewed_at, gr.review_note,
                reviewer.name AS reviewer_name,
                (SELECT sr.overall_similarity_percent FROM similarity_reports sr
                 WHERE sr.submission_id = s.id AND sr.status = 'completed'
                 ORDER BY sr.created_at DESC, sr.id DESC LIMIT 1) AS similarity
            FROM submissions s
            INNER JOIN users u ON u.id = s.student_id
            INNER JOIN assignments a ON a.id = s.assignment_id
            LEFT JOIN grading_runs gr ON gr.id = (
                SELECT gr2.id FROM grading_runs gr2
                WHERE gr2.submission_id = s.id AND gr2.status = 'completed' AND gr2.essay_revision_id IS NULL
                ORDER BY gr2.created_at DESC, gr2.id DESC LIMIT 1
            )
            LEFT JOIN users reviewer ON reviewer.id = gr.reviewed_by
            WHERE s.id = ?{$scope}
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if ($instructorScope) {
        $instructorId = (int) $_SESSION['user_id'];
        $stmt->bind_param('ii', $submissionId, $instructorId);
    } else {
        $stmt->bind_param('i', $submissionId);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function essayiq_ai_get_criteria(mysqli $conn, ?int $gradingRunId): array
{
    if (!$gradingRunId) return [];
    $stmt = $conn->prepare(
        'SELECT criterion_key, criterion_name, weight_percent, score, max_score, explanation, evidence
         FROM grading_criterion_scores WHERE grading_run_id = ? ORDER BY id ASC'
    );
    $stmt->bind_param('i', $gradingRunId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function essayiq_ai_get_feedback_items(mysqli $conn, ?int $gradingRunId): array
{
    if (!$gradingRunId) return [];
    $stmt = $conn->prepare(
        'SELECT id, category, severity, start_offset, end_offset, excerpt, explanation, suggestion
         FROM essay_feedback_items WHERE grading_run_id = ? ORDER BY start_offset ASC, id ASC'
    );
    $stmt->bind_param('i', $gradingRunId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}
