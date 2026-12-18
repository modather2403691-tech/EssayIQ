<?php
/**
 * Student area bootstrap: authentication, database access and data helpers.
 *
 * Every student page includes this file (directly or through _header.php).
 * It only lets signed-in, active accounts with the "student" role through, and
 * every query below is scoped to the signed-in student's own id.
 */
require_once __DIR__ . '/auth.php';
essayiq_require_role('student');
require_once __DIR__ . '/database.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Re-check the account in the database (suspended or deleted users are signed out).
$studentId = (int) $_SESSION['user_id'];
$accountStmt = $conn->prepare('SELECT name, email, role, account_status FROM users WHERE id = ? LIMIT 1');
$accountStmt->bind_param('i', $studentId);
$accountStmt->execute();
$account = $accountStmt->get_result()->fetch_assoc();
$accountStmt->close();

if (!$account || $account['role'] !== 'student' || $account['account_status'] !== 'active') {
    $_SESSION = [];
    session_destroy();
    header('Location: ../auth/login.php');
    exit;
}

$student = ['name' => (string) $account['name'], 'email' => (string) $account['email']];
$initials = '';
foreach (preg_split('/\s+/', trim($student['name'])) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}
$initials = substr($initials, 0, 2) ?: 'S';

if (empty($_SESSION['student_csrf'])) {
    $_SESSION['student_csrf'] = bin2hex(random_bytes(32));
}
$studentCsrf = (string) $_SESSION['student_csrf'];

function student_check_csrf(): void
{
    $submitted = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals((string) ($_SESSION['student_csrf'] ?? ''), $submitted)) {
        http_response_code(403);
        exit('Your session check expired. Go back, refresh the page and try again.');
    }
}

/**
 * Latest completed AI review (not a revision) for a submission, joined in SQL.
 * A "graded" submission is one that has such a review.
 */
function student_submission_select(): string
{
    return "SELECT s.id, s.assignment_id, s.essay_text, s.submitted_at, s.status, s.grade,
                a.title AS assignment_title, a.description AS assignment_description,
                a.instructions AS assignment_instructions, a.due_date, a.max_score AS assignment_max,
                c.course_name,
                gr.id AS run_id, gr.overall_score, gr.max_score AS run_max, gr.confidence_percent,
                gr.overall_explanation, gr.review_status, gr.review_note, gr.completed_at,
                reviewer.name AS reviewer_name
            FROM submissions s
            INNER JOIN assignments a ON a.id = s.assignment_id
            LEFT JOIN courses c ON c.id = a.course_id
            LEFT JOIN grading_runs gr ON gr.id = (
                SELECT gr2.id FROM grading_runs gr2
                WHERE gr2.submission_id = s.id AND gr2.status = 'completed' AND gr2.essay_revision_id IS NULL
                ORDER BY gr2.created_at DESC, gr2.id DESC LIMIT 1
            )
            LEFT JOIN users reviewer ON reviewer.id = gr.reviewed_by";
}

/** All assignments with this student's submission state: open / submitted / graded. */
function student_assignments(mysqli $conn, int $studentId): array
{
    $sql = "SELECT a.id, a.title, a.description, a.instructions, a.due_date, a.max_score, c.course_name,
                sub.id AS submission_id, gr.overall_score, gr.max_score AS run_max, sub.grade
            FROM assignments a
            LEFT JOIN courses c ON c.id = a.course_id
            LEFT JOIN submissions sub ON sub.id = (
                SELECT s2.id FROM submissions s2 WHERE s2.assignment_id = a.id AND s2.student_id = ?
                ORDER BY s2.submitted_at DESC, s2.id DESC LIMIT 1
            )
            LEFT JOIN grading_runs gr ON gr.id = (
                SELECT g2.id FROM grading_runs g2
                WHERE g2.submission_id = sub.id AND g2.status = 'completed' AND g2.essay_revision_id IS NULL
                ORDER BY g2.created_at DESC, g2.id DESC LIMIT 1
            )
            ORDER BY (a.due_date IS NULL), a.due_date ASC, a.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $out = [];
    foreach ($rows as $r) {
        $score = $r['overall_score'] ?? $r['grade'];
        $max = (float) ($r['run_max'] ?? $r['max_score'] ?: 100);
        $status = $r['submission_id'] === null ? 'open' : ($score !== null ? 'graded' : 'submitted');
        $out[] = [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'],
            'course' => (string) ($r['course_name'] ?? 'General'),
            'prompt' => (string) $r['description'],
            'instructions' => (string) ($r['instructions'] ?? ''),
            'due' => $r['due_date'] ? strtotime($r['due_date']) : null,
            'status' => $status,
            'submission_id' => $r['submission_id'] === null ? null : (int) $r['submission_id'],
            'score' => $score === null ? null : (float) $score,
            'max' => $max,
            'percent' => $score === null ? null : round(((float) $score / $max) * 100, 1),
        ];
    }
    return $out;
}

/** The student's submissions, newest first, each with its latest AI review. */
function student_submissions(mysqli $conn, int $studentId): array
{
    $stmt = $conn->prepare(student_submission_select() . ' WHERE s.student_id = ? ORDER BY s.submitted_at DESC, s.id DESC');
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $score = $r['overall_score'] ?? $r['grade'];
        $max = (float) ($r['run_max'] ?? $r['assignment_max'] ?: 100);
        $r['score'] = $score === null ? null : (float) $score;
        $r['max'] = $max;
        $r['percent'] = $score === null ? null : round(((float) $score / $max) * 100, 1);
        $r['words'] = student_word_count((string) $r['essay_text']);
    }
    unset($r);
    return $rows;
}

function student_get_submission(mysqli $conn, int $studentId, int $submissionId): ?array
{
    $stmt = $conn->prepare(student_submission_select() . ' WHERE s.id = ? AND s.student_id = ? LIMIT 1');
    $stmt->bind_param('ii', $submissionId, $studentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return null;
    $score = $row['overall_score'] ?? $row['grade'];
    $max = (float) ($row['run_max'] ?? $row['assignment_max'] ?: 100);
    $row['score'] = $score === null ? null : (float) $score;
    $row['max'] = $max;
    $row['percent'] = $score === null ? null : round(((float) $score / $max) * 100, 1);
    $row['words'] = student_word_count((string) $row['essay_text']);
    return $row;
}

function student_criteria(mysqli $conn, ?int $runId): array
{
    if (!$runId) return [];
    $stmt = $conn->prepare('SELECT criterion_key, criterion_name, score, max_score, explanation, evidence FROM grading_criterion_scores WHERE grading_run_id = ? ORDER BY id ASC');
    $stmt->bind_param('i', $runId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['percent'] = (float) $r['max_score'] > 0 ? round(((float) $r['score'] / (float) $r['max_score']) * 100) : 0;
    }
    unset($r);
    return $rows;
}

function student_feedback_items(mysqli $conn, ?int $runId): array
{
    if (!$runId) return [];
    $stmt = $conn->prepare('SELECT category, severity, excerpt, explanation, suggestion FROM essay_feedback_items WHERE grading_run_id = ? ORDER BY (start_offset IS NULL), start_offset ASC, id ASC');
    $stmt->bind_param('i', $runId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Newest AI-improved version for a submission, with its own score, or null. */
function student_latest_revision(mysqli $conn, int $submissionId): ?array
{
    $stmt = $conn->prepare("SELECT er.id, er.revised_text, er.change_summary, er.created_at,
            gr.id AS run_id, gr.overall_score, gr.max_score
        FROM essay_revisions er
        LEFT JOIN grading_runs gr ON gr.essay_revision_id = er.id AND gr.status = 'completed'
        WHERE er.submission_id = ? ORDER BY er.created_at DESC, er.id DESC LIMIT 1");
    $stmt->bind_param('i', $submissionId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function student_word_count(string $text): int
{
    return preg_match_all('/[\p{L}\p{N}\'’-]+/u', $text);
}

function student_letter_grade(?float $percent): string
{
    if ($percent === null) return '-';
    foreach ([[97, 'A+'], [93, 'A'], [90, 'A-'], [87, 'B+'], [83, 'B'], [80, 'B-'], [77, 'C+'], [73, 'C'], [70, 'C-'], [60, 'D']] as [$min, $letter]) {
        if ($percent >= $min) return $letter;
    }
    return 'F';
}

/** Trim trailing zeros: 87.50 -> 87.5, 88.00 -> 88. */
function student_num($value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
}

function due_label(?int $ts): string
{
    if ($ts === null) return 'No deadline';
    $days = (int) floor(($ts - time()) / 86400);
    if ($ts <= time()) return 'Closed ' . date('M j', $ts);
    if ($days > 1)     return 'Due in ' . $days . ' days';
    if ($days === 1)   return 'Due tomorrow';
    return 'Due today';
}

function status_pill(string $status): string
{
    $map = ['open' => ['pill-open', 'Open'], 'submitted' => ['pill-submitted', 'Awaiting evaluation'], 'graded' => ['pill-graded', 'Evaluated']];
    [$cls, $label] = $map[$status] ?? ['pill-open', ucfirst($status)];
    return '<span class="pill ' . $cls . '">' . e($label) . '</span>';
}

/** Human label for the instructor-review state of an AI evaluation. */
function student_review_label(?string $reviewStatus): string
{
    return match ($reviewStatus) {
        'approved' => 'Reviewed and approved by staff',
        'changes_requested' => 'Staff asked for changes to this evaluation',
        default => 'AI draft evaluation, not yet reviewed by your instructor',
    };
}

/**
 * Word-level diff (longest common subsequence). Returns HTML with <del> for
 * removed words and <ins> for added words. Inputs are escaped.
 */
function student_word_diff_html(string $old, string $new): string
{
    $a = preg_split('/(\s+)/u', trim($old), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $b = preg_split('/(\s+)/u', trim($new), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $a = array_values(array_filter($a, fn($t) => !preg_match('/^\s+$/u', $t)));
    $b = array_values(array_filter($b, fn($t) => !preg_match('/^\s+$/u', $t)));
    $n = count($a);
    $m = count($b);
    if ($n * $m > 4000000) { // keep memory bounded for very long essays
        return '<del>' . e(implode(' ', $a)) . '</del> <ins>' . e(implode(' ', $b)) . '</ins>';
    }
    $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
        }
    }
    $out = [];
    $i = $j = 0;
    while ($i < $n && $j < $m) {
        if ($a[$i] === $b[$j]) { $out[] = e($a[$i]); $i++; $j++; }
        elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) { $out[] = '<del>' . e($a[$i++]) . '</del>'; }
        else { $out[] = '<ins>' . e($b[$j++]) . '</ins>'; }
    }
    while ($i < $n) $out[] = '<del>' . e($a[$i++]) . '</del>';
    while ($j < $m) $out[] = '<ins>' . e($b[$j++]) . '</ins>';
    return implode(' ', $out);
}

/** Mark each feedback excerpt inside the student's own essay (escaped HTML, paragraphs kept). */
function student_highlight_essay(string $essay, array $items): string
{
    $ranges = [];
    foreach ($items as $idx => $it) {
        $ex = (string) $it['excerpt'];
        if ($ex === '') continue;
        $pos = strpos($essay, $ex);
        if ($pos === false) continue;
        $end = $pos + strlen($ex);
        foreach ($ranges as $r) { if ($pos < $r[1] && $end > $r[0]) continue 2; }
        $ranges[] = [$pos, $end, $idx, (string) $it['severity']];
    }
    usort($ranges, fn($x, $y) => $x[0] <=> $y[0]);
    $html = '';
    $cursor = 0;
    foreach ($ranges as [$s, $en, $idx, $sev]) {
        $html .= e(substr($essay, $cursor, $s - $cursor));
        $html .= '<mark class="fb-mark fb-' . e($sev) . '" title="See feedback #' . ($idx + 1) . '">' . e(substr($essay, $s, $en - $s)) . '<sup>' . ($idx + 1) . '</sup></mark>';
        $cursor = $en;
    }
    $html .= e(substr($essay, $cursor));
    return nl2br($html, false);
}

/** Average percent per criterion across the student's evaluated essays (original essays only). */
function student_criteria_averages(mysqli $conn, int $studentId): array
{
    $sql = "SELECT cs.criterion_name, AVG(cs.score / cs.max_score * 100) AS pct, COUNT(*) AS n
            FROM grading_criterion_scores cs
            INNER JOIN grading_runs gr ON gr.id = cs.grading_run_id
            INNER JOIN submissions s ON s.id = gr.submission_id
            WHERE s.student_id = ? AND gr.status = 'completed' AND gr.essay_revision_id IS NULL AND cs.max_score > 0
            GROUP BY cs.criterion_name ORDER BY pct DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $out = [];
    foreach ($rows as $r) $out[$r['criterion_name']] = (int) round((float) $r['pct']);
    return $out;
}

/** Summary numbers used by dashboard, progress and achievements. Evaluated = has a score. */
function student_stats(array $subs, array $assignments): array
{
    $scored = array_values(array_filter($subs, fn($s) => $s['percent'] !== null));
    $chron = array_reverse($scored); // oldest first
    $avg = $scored ? array_sum(array_column($scored, 'percent')) / count($scored) : null;
    $first = $chron ? $chron[0]['percent'] : null;
    $last = $chron ? end($chron)['percent'] : null;
    return [
        'submitted' => count($subs),
        'evaluated' => count($scored),
        'average' => $avg === null ? null : round($avg, 1),
        'best' => $scored ? max(array_column($scored, 'percent')) : null,
        'change' => (count($chron) >= 2) ? round($last - $first, 1) : null,
        'previous_delta' => (count($chron) >= 2) ? round($chron[count($chron) - 1]['percent'] - $chron[count($chron) - 2]['percent'], 1) : null,
        'open' => count(array_filter($assignments, fn($a) => $a['status'] === 'open' && ($a['due'] === null || $a['due'] > time()))),
        'assignments' => count($assignments),
        'chron' => $chron,
    ];
}
