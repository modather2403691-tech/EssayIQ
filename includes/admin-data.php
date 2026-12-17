<?php
/** Shared query helpers for Admin reporting pages. */
function essayiq_get_risk_assessments(mysqli $conn, int $limit = 300): array
{
    $stmt = $conn->prepare(
        'SELECT s.id, s.status, s.submitted_at, u.name AS student_name, a.title AS assignment_title,
            COALESCE(
                (
                    SELECT (gr.overall_score / NULLIF(gr.max_score, 0)) * 100
                    FROM grading_runs gr
                    WHERE gr.submission_id = s.id
                      AND gr.status = \'completed\'
                      AND gr.essay_revision_id IS NULL
                    ORDER BY gr.created_at DESC, gr.id DESC
                    LIMIT 1
                ),
                (s.grade / NULLIF(a.max_score, 0)) * 100
            ) AS grade,
            (
                SELECT sr.overall_similarity_percent
                FROM similarity_reports sr
                WHERE sr.submission_id = s.id
                  AND sr.status = \'completed\'
                ORDER BY sr.created_at DESC, sr.id DESC
                LIMIT 1
            ) AS similarity
        FROM submissions s
        INNER JOIN users u ON u.id = s.student_id
        INNER JOIN assignments a ON a.id = s.assignment_id
        ORDER BY s.submitted_at DESC, s.id DESC
        LIMIT ?'
    );

    $stmt->bind_param('i', $limit);
    $stmt->execute();

    $result = $stmt->get_result();
    $assessments = [];

    while ($row = $result->fetch_assoc()) {
        $grade = $row['grade'] === null ? null : (float) $row['grade'];
        $similarity = $row['similarity'] === null ? null : (float) $row['similarity'];
        $reasons = [];

        if ($grade !== null && $grade < 65) {
            $reasons[] = 'Grade below 65%';
        }

        if ($similarity !== null && $similarity >= 70) {
            $reasons[] = 'Similarity is 70% or higher';
        }

        if ($grade !== null && $grade >= 65 && $grade < 75) {
            $reasons[] = 'Grade below 75%';
        }

        if ($similarity !== null && $similarity >= 40 && $similarity < 70) {
            $reasons[] = 'Similarity is 40% or higher';
        }

        if (
            ($grade !== null && $grade < 65)
            || ($similarity !== null && $similarity >= 70)
        ) {
            $level = 'High';
        } elseif (
            ($grade !== null && $grade < 75)
            || ($similarity !== null && $similarity >= 40)
        ) {
            $level = 'Medium';
        } elseif ($grade !== null || $similarity !== null) {
            $level = 'Low';
        } else {
            $level = 'Not Assessed';
        }

        $row['grade'] = $grade;
        $row['similarity'] = $similarity;
        $row['risk_level'] = $level;
        $row['risk_reasons'] = $reasons;

        $assessments[] = $row;
    }

    $stmt->close();

    return $assessments;
}