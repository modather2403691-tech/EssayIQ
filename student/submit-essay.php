<?php
$pageTitle  = 'Submit Essay';
$pageDesc   = 'Submit an essay for an assignment and receive an AI evaluation.';
$activePage = 'submit-essay';
require_once __DIR__ . '/../includes/_data.php';
require_once __DIR__ . '/../includes/gemini.php';
require_once __DIR__ . '/../includes/grading-service.php';

const ESSAY_MIN_WORDS = 50;
$errors = [];
$selectedId = (int) ($_POST['assignment'] ?? $_GET['assignment'] ?? 0);

/** Extract plain text from an uploaded .txt or .docx file. */
function student_read_upload(array $file, array &$errors): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errors[] = 'The file could not be uploaded. Try again or paste your essay instead.';
        return '';
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        $errors[] = 'The file is larger than 5 MB.';
        return '';
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if ($ext === 'txt') {
        $text = (string) file_get_contents($file['tmp_name']);
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($file['tmp_name']) === true) {
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml !== false) {
                $xml = preg_replace('~</w:p>~', "\n\n", $xml);
                return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
        }
        $errors[] = 'That Word file could not be read. Paste your essay instead.';
        return '';
    }
    $errors[] = 'Only .txt and .docx files are supported for upload. Paste the text of PDFs instead.';
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    student_check_csrf();
    set_time_limit(240);

    $stmt = $conn->prepare('SELECT a.id, a.title, a.description, a.instructions, a.due_date, a.max_score FROM assignments a WHERE a.id = ? LIMIT 1');
    $stmt->bind_param('i', $selectedId);
    $stmt->execute();
    $assignment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$assignment) {
        $errors[] = 'Choose a valid assignment.';
    } else {
        if ($assignment['due_date'] !== null && strtotime($assignment['due_date']) <= time()) {
            $errors[] = 'The deadline for this assignment has passed.';
        }
        $dupe = $conn->prepare('SELECT id FROM submissions WHERE student_id = ? AND assignment_id = ? LIMIT 1');
        $dupe->bind_param('ii', $studentId, $selectedId);
        $dupe->execute();
        $existing = $dupe->get_result()->fetch_assoc();
        $dupe->close();
        if ($existing) {
            $errors[] = 'You have already submitted this assignment. Open it from Assignments to see your feedback.';
        }
    }

    $mode = ($_POST['input_mode'] ?? 'paste') === 'upload' ? 'upload' : 'paste';
    $essay = $mode === 'upload'
        ? (isset($_FILES['essay_file']) ? student_read_upload($_FILES['essay_file'], $errors) : '')
        : (string) ($_POST['essay_text'] ?? '');
    $essay = trim(str_replace("\r\n", "\n", $essay));

    if (empty($_POST['agree'])) $errors[] = 'Please confirm the essay is your own work.';
    if (!$errors) {
        $words = student_word_count($essay);
        if ($words < ESSAY_MIN_WORDS) $errors[] = 'Your essay has ' . $words . ' words. Please write at least ' . ESSAY_MIN_WORDS . ' words.';
        if (strlen($essay) > 60000) $errors[] = 'Your essay is longer than the 60,000-character limit.';
    }

    if (!$errors) {
        $ins = $conn->prepare("INSERT INTO submissions (student_id, assignment_id, essay_text, status) VALUES (?, ?, ?, 'Pending')");
        $ins->bind_param('iis', $studentId, $selectedId, $essay);
        $ins->execute();
        $submissionId = (int) $conn->insert_id;
        $ins->close();

        // Real AI evaluation. If Gemini is unavailable the essay stays saved as Pending
        // so an instructor/admin (or a later retry) can evaluate it; nothing is faked.
        $_SESSION['student_flash'] = ['type' => 'ok', 'text' => 'Essay submitted and evaluated.'];
        try {
            $payload = [
                'id' => $submissionId, 'essay_text' => $essay,
                'assignment_title' => $assignment['title'], 'assignment_description' => $assignment['description'],
                'assignment_instructions' => $assignment['instructions'], 'max_score' => (float) $assignment['max_score'],
            ];
            $result = essayiq_gemini_evaluate($payload, false, []);
            essayiq_ai_persist_evaluation($conn, $payload, $result, 'evaluate', $studentId);
            $upd = $conn->prepare("UPDATE submissions SET status = 'AI Evaluated' WHERE id = ?");
            $upd->bind_param('i', $submissionId);
            $upd->execute();
            $upd->close();
        } catch (Throwable $ex) {
            error_log('EssayIQ student evaluation failed: ' . $ex->getMessage());
            $_SESSION['student_flash'] = ['type' => 'info', 'text' => 'Your essay was saved, but the AI evaluation could not run yet: '
                . ($ex instanceof RuntimeException ? $ex->getMessage() : 'unexpected error.') . ' You can retry from this page.'];
        }
        header('Location: results.php?id=' . $submissionId);
        exit;
    }
}

// Assignments this student can still submit.
$open = array_values(array_filter(student_assignments($conn, $studentId),
    fn($a) => $a['status'] === 'open' && ($a['due'] === null || $a['due'] > time())));
require __DIR__ . '/../includes/_header.php';
?>

<div class="page-head reveal"><div><h1>Submit an essay</h1><p>Choose an assignment, add your essay and receive an AI evaluation with an explanation for every score.</p></div></div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $er): ?><li><?php echo e($er); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if (!$open): ?>
  <div class="empty"><h3>Nothing to submit right now</h3><p>You have no open assignments. Check <a href="assignments.php">Assignments</a> for deadlines and past submissions.</p></div>
<?php else: ?>
<div class="submit-layout">
  <form id="essayForm" class="glass panel reveal" action="submit-essay.php" method="post" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?php echo e($studentCsrf); ?>">
    <input type="hidden" name="input_mode" id="inputMode" value="paste">
    <div class="form-grid">
      <div>
        <label class="lbl" for="assignment">Assignment</label>
        <select class="field" id="assignment" name="assignment" required>
          <option value="">Choose an assignment</option>
          <?php foreach ($open as $a): ?>
            <option value="<?php echo (int) $a['id']; ?>" data-info="<?php echo e(trim($a['prompt'] . "\n" . $a['instructions'])); ?>"<?php echo $a['id'] === $selectedId ? ' selected' : ''; ?>><?php echo e($a['title'] . ' (' . $a['course'] . ')'); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint" id="assignInfo" style="white-space:pre-line">Choose an assignment to see its instructions.</p>
      </div>
      <div>
        <span class="lbl">Your essay</span>
        <div class="mode-switch" role="tablist" aria-label="How do you want to add your essay?"><button type="button" role="tab" class="tab active" data-mode="paste" aria-selected="true">Paste text</button><button type="button" role="tab" class="tab" data-mode="upload" aria-selected="false">Upload file</button></div>
        <div id="pastePane"><textarea class="field" id="essayText" name="essay_text" placeholder="Paste or type your essay here (at least <?php echo ESSAY_MIN_WORDS; ?> words)" aria-label="Essay text"><?php echo e($_POST['essay_text'] ?? ''); ?></textarea><div class="counter" id="wordCount" aria-live="polite"><span>0 words</span><span></span></div></div>
        <div id="uploadPane" hidden><label class="dropzone" id="dropzone"><input type="file" id="essayFile" name="essay_file" accept=".txt,.docx"><strong>Drop your file here or click to browse</strong><span>.txt or .docx, up to 5 MB</span><span class="file-name" id="fileName"></span></label></div>
      </div>
      <label class="check" for="agree"><input type="checkbox" id="agree" name="agree" value="1"><span>I confirm this essay is my own work.</span></label>
      <div><button type="submit" class="btn btn-primary btn-lg" id="submitBtn" disabled>Submit for evaluation</button><p class="hint">Evaluation can take up to a minute. Please keep this page open.</p></div>
    </div>
  </form>
  <aside class="stack sticky-side">
    <section class="glass panel reveal" aria-labelledby="rubricTitle"><h2 id="rubricTitle">How your essay is evaluated</h2><p class="sub">The AI scores five criteria, each worth 20 points.</p><ul class="rubric"><li><div class="crit-row"><span>Grammar</span><b>20%</b></div><small>Spelling, punctuation and verb agreement.</small></li><li><div class="crit-row"><span>Sentence Structure</span><b>20%</b></div><small>Sentence variety, clarity and construction.</small></li><li><div class="crit-row"><span>Style</span><b>20%</b></div><small>Word choice, tone and vocabulary.</small></li><li><div class="crit-row"><span>Content</span><b>20%</b></div><small>Quality of ideas, evidence and argument.</small></li><li><div class="crit-row"><span>Coherence</span><b>20%</b></div><small>Organization and logical flow between ideas.</small></li></ul></section>
    <section class="glass panel reveal" aria-labelledby="nextTitle"><h2 id="nextTitle">What happens next</h2><ol class="next-steps"><li><b>AI evaluation</b>Each criterion receives a score with an explanation and examples from your essay.</li><li><b>Feedback</b>Specific suggestions show how to fix mistakes in your next draft.</li><li><b>Instructor review</b>Your instructor can review the AI evaluation. Treat it as a draft until it is reviewed.</li></ol><p class="hint">EssayIQ does not run an external plagiarism check on your essay.</p></section>
  </aside>
</div>
<script>
  (function () {
    var sel = document.getElementById('assignment'), info = document.getElementById('assignInfo');
    function show() { var o = sel.selectedOptions[0]; info.textContent = o && o.dataset.info ? o.dataset.info : 'Choose an assignment to see its instructions.'; }
    sel.addEventListener('change', show); show();
  })();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/_footer.php'; ?>
