<?php
/**
 * Take Exam - Main exam interface with anti-cheat
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole('student');

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Submission.php';

$examModel = new Exam($db);
$questionModel = new Question($db);
$submissionModel = new Submission($db);

$examId = $_GET['id'] ?? null;
$submissionId = $_GET['submission_id'] ?? null;

if (!$examId || !$submissionId) {
    redirect('/views/student/dashboard.php');
}

// Verify submission
$submission = $submissionModel->findById($submissionId);
if (!$submission || $submission['user_id'] != $_SESSION['user_id'] || $submission['exam_id'] != $examId) {
    setFlash('error', 'Bài thi không hợp lệ');
    redirect('/views/student/dashboard.php');
}

// Check if already submitted
if ($submission['status'] !== 'in_progress') {
    redirect('/views/student/exams/result.php?submission_id=' . $submissionId);
}

$exam = $examModel->findById($examId);

// Handle submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['submit_exam']) || isset($_POST['auto_submit']))) {
    // DEBUG: log POST payload for troubleshooting submission issues
    try {
        $logDir = __DIR__ . '/../../../logs';
        if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
        $logFile = $logDir . '/submit_payload_' . $submissionId . '_' . date('Ymd_His') . '.log';
        file_put_contents($logFile, "POST keys: " . json_encode(array_keys($_POST)) . PHP_EOL, FILE_APPEND | LOCK_EX);
        file_put_contents($logFile, "POST full: " . print_r($_POST, true) . PHP_EOL, FILE_APPEND | LOCK_EX);
        // Additional log when submission is triggered from modal (explicit submit)
        if (isset($_POST['submit_exam'])) {
            $modalLog = $logDir . '/submit_modal_' . $submissionId . '_' . date('Ymd_His') . '.log';
            $entry = [
                'ts' => date('c'),
                'submission_id' => $submissionId,
                'user_id' => $_SESSION['user_id'] ?? null,
                'trigger' => 'modal_submit',
                'post_keys' => array_keys($_POST)
            ];
            file_put_contents($modalLog, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    } catch (Exception $e) {}

    // Build a map of question types so we can normalize incoming POST values correctly
    $questionTypes = [];
    foreach ($questions as $q) {
        $questionTypes[$q['id']] = $q['question_type'];
    }

    // Save all answers first
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'question_') === 0 && strpos($key, '_match') === false) {
            $questionId = (int)str_replace('question_', '', $key);
            $qType = $questionTypes[$questionId] ?? null;
            $answerData = [];

            // For choice-type questions (radio/select/checkbox) we want to store selected IDs in answer_ids (JSON)
            if (in_array($qType, ['radio', 'select', 'checkbox'])) {
                if (is_array($value)) {
                    // checkbox or select with multiple values
                    $normalized = array_map('intval', $value);
                } else {
                    // radio/select single value submitted as scalar -> normalize to array
                    $normalized = [(int)$value];
                }
                $answerData['answer_ids'] = json_encode($normalized);
                $answerData['answer_text'] = null;
            } elseif (preg_match('/^question_\d+_match$/', $key)) {
                // Shouldn't reach here due to earlier condition, but keep for safety
                $answerData['answer_text'] = json_encode($value);
            } else {
                // input, essay, or fallback: store text
                $answerData['answer_text'] = is_array($value) ? json_encode($value) : $value;
                $answerData['answer_ids'] = null;
            }

            $submissionModel->saveAnswer($submissionId, $questionId, $answerData);
        } elseif (preg_match('/question_(\d+)_match/', $key, $matches)) {
            $questionId = (int)$matches[1];
            $answerData = [
                'answer_text' => json_encode($value),
                'answer_ids' => null
            ];
            $submissionModel->saveAnswer($submissionId, $questionId, $answerData);
        }
    }
    // DEBUG: log number of user answers before submit
    try {
        $existingAfterSave = $submissionModel->getUserAnswers($submissionId);
        $logFile2 = __DIR__ . '/../../../logs/submit_payload_' . $submissionId . '_aftersave_' . date('Ymd_His') . '.log';
        file_put_contents($logFile2, "Saved answers count: " . count($existingAfterSave) . PHP_EOL, FILE_APPEND | LOCK_EX);
        file_put_contents($logFile2, print_r($existingAfterSave, true) . PHP_EOL, FILE_APPEND | LOCK_EX);
    } catch (Exception $e) {}
    
    // Submit and grade
    $submissionModel->submit($submissionId, isset($_POST['auto_submit']));
    $submissionModel->gradeSubmission($submissionId);

    // DEBUG: log submission record after grading
    try {
        $sub = $submissionModel->findById($submissionId);
        $logFile3 = __DIR__ . '/../../../logs/submit_payload_' . $submissionId . '_final_' . date('Ymd_His') . '.log';
        file_put_contents($logFile3, "Submission after grade: " . print_r($sub, true) . PHP_EOL, FILE_APPEND | LOCK_EX);
        $answersAfter = $submissionModel->getUserAnswers($submissionId);
        file_put_contents($logFile3, "User answers after grade: " . print_r($answersAfter, true) . PHP_EOL, FILE_APPEND | LOCK_EX);
    } catch (Exception $e) {}
    
    redirect('/views/student/exams/result.php?submission_id=' . $submissionId);
}

// Get questions with answers
$questions = $questionModel->getAllWithAnswers(
    $examId, 
    $exam['shuffle_questions'], 
    $exam['shuffle_answers'], 
    $_SESSION['user_id']
);

// Get existing answers
$existingAnswers = $submissionModel->getUserAnswers($submissionId);
$answersMap = [];
foreach ($existingAnswers as $answer) {
    $answersMap[$answer['question_id']] = $answer;
}

// Calculate remaining time
$startTime = strtotime($submission['start_time']);
$endTime = $startTime + ($exam['duration_minutes'] * 60);
$now = time();
$remainingSeconds = max(0, $endTime - $now);

// Auto-submit if time's up
if ($remainingSeconds <= 0) {
    $submissionModel->submit($submissionId, true);
    $submissionModel->gradeSubmission($submissionId);
    redirect('/views/student/exams/result.php?submission_id=' . $submissionId);
}

$title = 'Làm bài thi - ' . $exam['title'];
$extra_css = '<style>
    body { overflow: hidden; }
    .question-image{
        max-width:280px;
        width:100%;
        height:auto;
        border:1px solid #e9e9e9;
        padding:6px;
        border-radius:6px;
        display:block;
        margin:8px 0;
    }
    .answer-image{
        max-width:120px;
        width:auto;
        height:auto;
        border:1px solid #e9e9e9;
        padding:4px;
        border-radius:4px;
        margin-top:6px;
        display:inline-block;
        vertical-align:middle;
    }
    /* Answer option blocks - make whole block clickable and stacked vertically */
    .answer-option { display: block; padding: 8px 10px; border-radius: 6px; margin-bottom: 8px; border: 1px solid transparent; }
    .answer-option.selected { border-color: rgba(25,135,84,0.25); background: rgba(25,135,84,0.04); }
    .answer-option .answer-label { display: flex; align-items: center; gap: 10px; cursor: pointer; width: 100%; }
    .answer-option .answer-label input { margin: 0; flex: 0 0 auto; }
    .answer-option .answer-text { flex: 1 1 auto; }
    .select-option-images .select-option-image.selected { outline: 3px solid rgba(25,135,84,0.12); }
    /* Make select option thumbnails/text stacked vertically */
    .select-option-images { display: flex; flex-direction: column; gap: 8px; }
    .select-option-images .select-option-image, .select-option-images .select-option-text { display: block; }
    .select-option-images .select-option-text { padding: 6px 8px; border: 1px solid #e9e9e9; border-radius:4px; }
    /* Navigator styles */
    .question-nav{ position:sticky; top:90px; padding:10px; background:transparent; }
    .question-nav-item{ display:inline-block; width:36px; height:36px; line-height:36px; text-align:center; border-radius:6px; margin:4px; background:#f8f9fa; color:#333; border:1px solid #e0e0e0; text-decoration:none; }
    .question-nav-item.answered{ background:#198754;color:#fff;border-color:#198754; }
    .question-nav-item.current{ box-shadow:0 0 0 3px rgba(25,135,84,0.12); }

    /* Responsive adjustments */
    @media (max-width: 992px) {
        .question-image { max-width:60%; }
        .answer-image { max-width:18%; }
    }
    @media (max-width: 576px) {
        .question-image { max-width:100%; }
        .answer-image { max-width:30%; display:block; margin-top:6px; }
        .question-nav{ position:relative; top:auto; }
    }
    /* Make sure our modals appear above anti-cheat overlays (camera preview, banners) */
    .modal, #confirmSubmitModal { z-index: 11050 !important; }
    .modal-backdrop { z-index: 11040 !important; }
</style>';
include __DIR__ . '/../../layouts/header.php';
?>

<!-- Warning Banner (will be shown by anti-cheat) -->
<div id="violation-warnings"></div>

<div class="fullscreen-mode" id="exam-container">
    <div class="container-fluid">
        <!-- Exam Header (Sticky) -->
        <div class="exam-header">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h5 class="mb-0"><i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($exam['title']); ?></h5>
                    <small class="text-muted">Học sinh: <?php echo htmlspecialchars($_SESSION['full_name']); ?></small>
                </div>
                <div class="col-md-6 text-end">
                    <div class="d-inline-block me-3">
                        <i class="fas fa-clock"></i>
                        <span class="timer" id="exam-timer"><?php echo gmdate('H:i:s', $remainingSeconds); ?></span>
                    </div>
                    <div class="d-inline-block text-start align-top">
                        <small class="d-block">
                            Đã trả lời: <span id="answered-count">0</span>/<span id="total-questions"><?php echo count($questions); ?></span>
                            • Chưa trả lời: <span id="unanswered-count"><?php echo count($questions); ?></span>
                        </small>
                        <small id="auto-save-notification" class="text-muted d-block" style="display:none;"></small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <form method="POST" action="" id="exam-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="submission_id" value="<?php echo $submissionId; ?>">
            
            <div class="row mt-4">
                <div class="col-lg-9">
                    <!-- Questions -->
                    <?php foreach ($questions as $index => $question) { ?>
                    <div class="question-card" id="question-<?php echo $question['id']; ?>">
                        <div class="d-flex align-items-start">
                            <span class="question-number"><?php echo $index + 1; ?></span>
                            <div class="flex-grow-1">
                                <h6>
                                    <?php echo nl2br(htmlspecialchars($question['question_text'])); ?>
                                    <?php
                                    // Show per-question points only when exam allows showing results/scores.
                                    // Some deployments set `show_results` to false to hide immediate score information while student is taking the exam.
                                    if (isset($exam['show_results']) ? $exam['show_results'] : true) {
                                        echo '<span class="badge bg-info ms-2">' . htmlspecialchars($question['points']) . ' điểm</span>';
                                    }
                                    ?>
                                </h6>
                                
                                <?php if ($question['question_image']) {
                                    // Admin stores only the filename, images are under uploads/questions/
                                    $qimg = UPLOAD_URL . '/questions/' . $question['question_image'];
                                ?>
                                <img src="<?php echo $qimg; ?>" class="question-image" alt="Question image">
                                <?php } ?>
                                
                                <!-- Radio (Single Choice) -->
                                <?php if ($question['question_type'] === 'radio') { ?>
                                    <?php
                                    $selectedAnswer = null;
                                    if (isset($answersMap[$question['id']]) && $answersMap[$question['id']]['answer_ids']) {
                                        $selectedIds = json_decode($answersMap[$question['id']]['answer_ids'], true);
                                        $selectedAnswer = $selectedIds[0] ?? null;
                                    }
                                    ?>
                                    <?php foreach ($question['answers'] as $answer) { ?>
                                    <div class="answer-option <?php echo $selectedAnswer == $answer['id'] ? 'selected' : ''; ?>">
                                        <label class="answer-label" for="answer_<?php echo $answer['id']; ?>">
                                            <input type="radio" 
                                                   name="question_<?php echo $question['id']; ?>" 
                                                   id="answer_<?php echo $answer['id']; ?>"
                                                   value="<?php echo $answer['id']; ?>"
                                                   <?php echo $selectedAnswer == $answer['id'] ? 'checked' : ''; ?>>
                                            <span class="answer-text"><?php echo htmlspecialchars($answer['answer_text']); ?></span>
                                            <?php if ($answer['answer_image']) { 
                                                // Admin stores only the filename, answers are under uploads/answers/
                                                $aimg = UPLOAD_URL . '/answers/' . $answer['answer_image'];
                                            ?>
                                            <img src="<?php echo $aimg; ?>" class="answer-image" alt="Answer image">
                                            <?php } ?>
                                        </label>
                                    </div>
                                    <?php } ?>
                                
                                <!-- Checkbox (Multiple Choice) -->
                                <?php } elseif ($question['question_type'] === 'checkbox') { ?>
                                    <?php
                                    $selectedAnswers = [];
                                    if (isset($answersMap[$question['id']]) && $answersMap[$question['id']]['answer_ids']) {
                                        $selectedAnswers = json_decode($answersMap[$question['id']]['answer_ids'], true) ?? [];
                                    }
                                    ?>
                                    <?php foreach ($question['answers'] as $answer) { ?>
                                    <div class="answer-option <?php echo in_array($answer['id'], $selectedAnswers) ? 'selected' : ''; ?>">
                                        <label class="answer-label" for="answer_<?php echo $answer['id']; ?>">
                                            <input type="checkbox" 
                                                   name="question_<?php echo $question['id']; ?>[]" 
                                                   id="answer_<?php echo $answer['id']; ?>"
                                                   value="<?php echo $answer['id']; ?>"
                                                   <?php echo in_array($answer['id'], $selectedAnswers) ? 'checked' : ''; ?>>
                                            <span class="answer-text"><?php echo htmlspecialchars($answer['answer_text']); ?></span>
                                            <?php if ($answer['answer_image']) { 
                                                // Admin stores only the filename, answers are under uploads/answers/
                                                $aimg = UPLOAD_URL . '/answers/' . $answer['answer_image'];
                                            ?>
                                            <img src="<?php echo $aimg; ?>" class="answer-image" alt="Answer image">
                                            <?php } ?>
                                        </label>
                                    </div>
                                    <?php } ?>
                                
                                <!-- Select (Dropdown Single Choice) -->
                                <?php } elseif ($question['question_type'] === 'select') { ?>
                                    <?php
                                    $selectedAnswer = null;
                                    if (isset($answersMap[$question['id']]) && $answersMap[$question['id']]['answer_ids']) {
                                        $selectedIds = json_decode($answersMap[$question['id']]['answer_ids'], true);
                                        $selectedAnswer = $selectedIds[0] ?? null;
                                    }
                                    ?>
                                    <select class="form-select" name="question_<?php echo $question['id']; ?>" id="select_<?php echo $question['id']; ?>">
                                        <option value="">-- Chọn một đáp án --</option>
                                        <?php foreach ($question['answers'] as $answer) { ?>
                                            <option value="<?php echo $answer['id']; ?>" <?php echo ($selectedAnswer == $answer['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($answer['answer_text']); ?>
                                            </option>
                                        <?php } ?>
                                    </select>

                                    <?php // Show thumbnails for select options (if any images) ?>
                                    <div class="select-option-images mt-2" data-question-id="<?php echo $question['id']; ?>">
                                        <?php foreach ($question['answers'] as $answer) {
                                            if ($answer['answer_image']) {
                                                $aimg = UPLOAD_URL . '/answers/' . $answer['answer_image'];
                                        ?>
                                            <img src="<?php echo $aimg; ?>" class="answer-image select-option-image <?php echo ($selectedAnswer == $answer['id']) ? 'selected' : ''; ?>" data-value="<?php echo $answer['id']; ?>" alt="Answer image">
                                        <?php } else { ?>
                                            <div class="select-option-text p-1 d-inline-block me-2" data-value="<?php echo $answer['id']; ?>"><?php echo htmlspecialchars($answer['answer_text']); ?></div>
                                        <?php } } ?>
                                    </div>
                                
                                <!-- Matching (Nối cặp) -->
                                <?php } elseif ($question['question_type'] === 'matching') { ?>
                                    <?php
                                    // Parse pairs from answers
                                    $pairs = [];
                                    $rightOptions = [];
                                    foreach ($question['answers'] as $answer) {
                                        $data = json_decode($answer['answer_text'], true);
                                        if ($data) {
                                            $pairs[] = ['left' => $data['left'], 'pair_id' => $data['pair_id'], 'answer_id' => $answer['id']];
                                            $rightOptions[] = ['right' => $data['right'], 'pair_id' => $data['pair_id']];
                                        }
                                    }
                                    // Shuffle right options if enabled
                                    if ($exam['shuffle_answers']) {
                                        $seed = crc32($_SESSION['user_id'] . $question['id']);
                                        mt_srand($seed);
                                        shuffle($rightOptions);
                                        mt_srand();
                                    }
                                    
                                    // Get saved answers
                                    $savedMatches = [];
                                    if (isset($answersMap[$question['id']]) && $answersMap[$question['id']]['answer_text']) {
                                        $savedMatches = json_decode($answersMap[$question['id']]['answer_text'], true) ?? [];
                                    }
                                    ?>
                                    <div class="matching-container">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <h6 class="text-muted mb-3">Cột trái (Câu hỏi)</h6>
                                                <?php foreach ($pairs as $idx => $pair) { ?>
                                                <div class="mb-3 p-2 border rounded bg-light">
                                                    <?php echo htmlspecialchars($pair['left']); ?>
                                                </div>
                                                <?php } ?>
                                            </div>
                                            <div class="col-md-6">
                                                <h6 class="text-muted mb-3">Cột phải (Chọn đáp án)</h6>
                                                <?php foreach ($pairs as $idx => $pair) { ?>
                                                            <div class="mb-3">
                                                                <div class="row align-items-center">
                                                                    <div class="col-md-4 col-12">
                                                                        <label class="form-label mb-0 fw-bold"><?php echo htmlspecialchars($pair['left']); ?></label>
                                                                    </div>
                                                                    <div class="col-md-8 col-12 mt-2 mt-md-0">
                                                                        <select class="form-select" name="question_<?php echo $question['id']; ?>_match[<?php echo $pair['pair_id']; ?>]" onchange="scheduleImmediateSave()">
                                                                            <option value="">-- Chọn --</option>
                                                                            <?php foreach ($rightOptions as $rIdx => $rOpt) { 
                                                                                $isSelected = isset($savedMatches[$pair['pair_id']]) && $savedMatches[$pair['pair_id']] == $rOpt['pair_id'];
                                                                            ?>
                                                                            <option value="<?php echo $rOpt['pair_id']; ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                                                                                <?php echo htmlspecialchars($rOpt['right']); ?>
                                                                            </option>
                                                                            <?php } ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                <?php } ?>
                                            </div>
                                        </div>
                                    </div>
                                
                                <!-- Input (Text Answer) -->
                                <?php } elseif ($question['question_type'] === 'input') { ?>
                                    <?php
                                    $textAnswer = '';
                                    if (isset($answersMap[$question['id']])) {
                                        $textAnswer = $answersMap[$question['id']]['answer_text'] ?? '';
                                    }
                                    ?>
                                    <input type="text" 
                                           class="form-control" 
                                           name="question_<?php echo $question['id']; ?>"
                                           placeholder="Nhập câu trả lời của bạn..."
                                           value="<?php echo htmlspecialchars($textAnswer); ?>">
                                
                                <!-- Essay (Long Text) -->
                                <?php } elseif ($question['question_type'] === 'essay') { ?>
                                    <?php
                                    $essayText = '';
                                    if (isset($answersMap[$question['id']])) {
                                        $essayText = $answersMap[$question['id']]['answer_text'] ?? '';
                                    }
                                    ?>
                                    <textarea class="form-control auto-resize" 
                                              name="question_<?php echo $question['id']; ?>"
                                              rows="5"
                                              placeholder="Nhập câu trả lời của bạn..."><?php echo htmlspecialchars($essayText); ?></textarea>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                    <?php } ?>
                    
                    <!-- Submit Button removed from main column - moved to sidebar -->
                </div>
                
                <!-- Question Navigator -->
                <div class="col-lg-3">
                    <div class="question-nav">
                        <h6 class="mb-3">Danh sách câu hỏi</h6>
                        <div class="mb-3">
                            <small>
                                <span class="badge bg-success">Đã trả lời</span>
                                <span class="badge bg-light text-dark">Chưa trả lời</span>
                            </small>
                        </div>
                        <div>
                            <?php foreach ($questions as $index => $question) { ?>
                            <a href="#question-<?php echo $question['id']; ?>" 
                               class="question-nav-item <?php echo isset($answersMap[$question['id']]) ? 'answered' : ''; ?>"
                               data-question-id="<?php echo $question['id']; ?>">
                                <?php echo $index + 1; ?>
                            </a>
                            <?php } ?>
                        </div>
                        <div class="mt-3">
                            <button type="button" id="submit-btn-sidebar" class="btn btn-success w-100">
                                <i class="fas fa-check-circle"></i> Nộp bài
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Load Anti-Cheat script before inline initialization -->
<script>window.APP_URL = <?php echo json_encode(APP_URL); ?>;</script>
<script src="<?php echo APP_URL; ?>/assets/js/anti-cheat.js"></script>

<script>
// Initialize Anti-Cheat
const antiCheat = new AntiCheat(
    <?php echo $submissionId; ?>,
    <?php echo $exam['max_violations']; ?>,
    { 
        enableCamera: <?php echo $exam['enable_camera'] ? 'true' : 'false'; ?>,
        currentViolations: <?php echo (int)$submission['violations_count']; ?>
    }
);

// Initialize Timer
const timer = new ExamTimer(<?php echo $remainingSeconds; ?>, function() {
    // Auto-submit when time's up
    document.getElementById('exam-form').submit();
});

// Initialize Auto-Save
const autoSave = new AutoSave('exam-form', <?php echo AUTO_SAVE_INTERVAL * 1000; ?>);

// (image reload functionality removed)

// Update answer tracking
document.querySelectorAll('input[type="radio"], input[type="checkbox"], input[type="text"], textarea, select').forEach(input => {
    input.addEventListener('change', function() {
        updateAnswerTracking();
    });
});

// Immediate debounced autosave: when user changes an input, schedule a quick save
let __immediateSaveTimer = null;
const __immediateSaveDelay = 300; // ms
function scheduleImmediateSave() {
    try {
        if (__immediateSaveTimer) clearTimeout(__immediateSaveTimer);
        __immediateSaveTimer = setTimeout(() => { performImmediateSave(); __immediateSaveTimer = null; }, __immediateSaveDelay);
    } catch (e) {}
}

function performImmediateSave() {
    try {
        const form = document.getElementById('exam-form');
        if (!form) return;
        const url = (window.APP_URL || '') + '/controllers/auto_save.php';
        const fd = new FormData(form);
        if (!fd.has('submission_id')) {
            const sid = form.querySelector('input[name="submission_id"]');
            if (sid) fd.append('submission_id', sid.value);
        }

        if (navigator.sendBeacon) {
            try { navigator.sendBeacon(url, fd); return; } catch(e) {}
        }

        if (window.fetch) {
            try { fetch(url, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' }); } catch(e) {}
        }
    } catch(e) {}
}

// Attach scheduleImmediateSave to inputs as well
document.querySelectorAll('input[type="radio"], input[type="checkbox"], input[type="text"], textarea, select').forEach(input => {
    input.addEventListener('change', function() { scheduleImmediateSave(); });
});

function updateAnswerTracking() {
    let answeredCount = 0;
    const totalQuestions = <?php echo count($questions); ?>;
    
    // Count answered questions and update navigator items
    <?php foreach ($questions as $question) { ?>
    (function(){
        let isAnswered = false;
        const q = document.querySelector('[name="question_<?php echo $question['id']; ?>"], [name="question_<?php echo $question['id']; ?>[]"]');
        if (q) {
            if (q.type === 'radio' || q.type === 'checkbox') {
                if (document.querySelector('[name="question_<?php echo $question['id']; ?>"]:checked, [name="question_<?php echo $question['id']; ?>[]"]:checked')) {
                    isAnswered = true;
                }
            } else if (q.value && q.value.trim() !== '') {
                isAnswered = true;
            }
        }

        // Matching selects: count as answered if at least one selection is made
        const mSelects = document.querySelectorAll('select[name^="question_<?php echo $question['id']; ?>_match"]');
        if (!isAnswered && mSelects.length > 0) {
            let anySelected = false;
            mSelects.forEach(s => { if (s.value) anySelected = true; });
            if (anySelected) isAnswered = true;
        }

        const navItem = document.querySelector('.question-nav-item[data-question-id="<?php echo $question['id']; ?>"]');
        if (isAnswered) {
            answeredCount++;
            if (navItem) navItem.classList.add('answered');
        } else {
            if (navItem) navItem.classList.remove('answered');
        }
    })();
    <?php } ?>
    
    document.getElementById('answered-count').textContent = answeredCount;
    document.getElementById('unanswered-count').textContent = totalQuestions - answeredCount;
}

// Smooth scroll to question
document.querySelectorAll('.question-nav-item').forEach(item => {
    item.addEventListener('click', function(e) {
        e.preventDefault();
        const targetId = this.getAttribute('href');
        document.querySelector(targetId).scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    });
});

// Highlight current question in navigator
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const questionId = entry.target.id.replace('question-', '');
            document.querySelectorAll('.question-nav-item').forEach(item => {
                item.classList.remove('current');
            });
            const navItem = document.querySelector(`.question-nav-item[href="#${entry.target.id}"]`);
            if (navItem) {
                navItem.classList.add('current');
            }
        }
    });
}, { threshold: 0.5 });

document.querySelectorAll('.question-card').forEach(card => {
    observer.observe(card);
});

// Add selected class to answer options
document.querySelectorAll('.answer-option input').forEach(input => {
    input.addEventListener('change', function() {
        const parent = this.closest('.question-card');
        if (this.type === 'radio') {
            parent.querySelectorAll('.answer-option').forEach(opt => {
                opt.classList.remove('selected');
            });
            if (this.checked) {
                this.closest('.answer-option').classList.add('selected');
            }
        } else if (this.type === 'checkbox') {
            if (this.checked) {
                this.closest('.answer-option').classList.add('selected');
            } else {
                this.closest('.answer-option').classList.remove('selected');
            }
        }
    });
});

// Select option images click handling: clicking an image selects the corresponding option in the select element
document.addEventListener('click', function(e) {
    const img = e.target.closest('.select-option-image');
    if (img) {
        const qid = img.closest('.select-option-images').getAttribute('data-question-id');
        const value = img.getAttribute('data-value');
        const sel = document.getElementById('select_' + qid);
        if (sel) {
            sel.value = value;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            // update selected class
            const imgs = img.closest('.select-option-images').querySelectorAll('.select-option-image');
            imgs.forEach(i => i.classList.remove('selected'));
            img.classList.add('selected');
        }
    }

    const txt = e.target.closest('.select-option-text');
    if (txt) {
        const qid = txt.closest('.select-option-images').getAttribute('data-question-id');
        const value = txt.getAttribute('data-value');
        const sel = document.getElementById('select_' + qid);
        if (sel) {
            sel.value = value;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
});

// Warn before leaving page
// Named beforeunload handler so other scripts can remove it when needed (eg. during forced auto-submit)
// Helper: safeConfirm - during an enforced auto-submit countdown we want to
// avoid showing native blocking dialogs; in that case assume user confirmed
// so the enforced flow can continue uninterrupted.
function safeConfirm(msg) {
    // Returns a Promise<boolean>. Uses modal-based showConfirm when available to
    // avoid native blocking confirm dialogs. Resolves true during enforced countdown.
    return new Promise(function(resolve) {
        try {
            if (window._forcedAutoSubmit || window._autoSubmitCountdown) return resolve(true);
        } catch (e) {}

        try {
            if (typeof window.showConfirm === 'function') {
                try {
                    showConfirm({ message: msg, title: 'Xác nhận', confirmText: 'Xác nhận', cancelText: 'Hủy' })
                        .then(function(ok) { resolve(Boolean(ok)); })
                        .catch(function() { resolve(true); });
                    return;
                } catch (e) {
                    // fall through to last-resort
                }
            }

            // If showConfirm not available, try confirmFallbackNonBlocking if present
            if (typeof window.confirmFallbackNonBlocking === 'function') {
                try { window.confirmFallbackNonBlocking(msg, 'Xác nhận', 'Xác nhận', 'Hủy').then(function(ok){ resolve(Boolean(ok)); }).catch(function(){ resolve(false); }); return; } catch (e) {}
            }

            // Last resort: if no modal fallback exists, resolve false conservatively
            return resolve(false);
        } catch (e) {
            return resolve(true);
        }
    });
}

window.examBeforeUnloadHandler = function(e) {
    // Allow certain flows to bypass the unload prompt by setting window._allowPageUnload = true
    if (window._allowPageUnload || window._forcedAutoSubmit || window._autoSubmitCountdown) {
        return undefined;
    }
    // Try to flush autosave before unload (use sendBeacon / fetch keepalive)
    try { flushAutosaveBeforeUnload(); } catch (err) {}

    e.preventDefault();
    e.returnValue = 'Bạn có chắc muốn rời khỏi trang? Câu trả lời chưa lưu sẽ bị mất.';
};

window.addEventListener('beforeunload', window.examBeforeUnloadHandler);

// Initial count update on load
updateAnswerTracking();
</script>

<script>
// Flush autosave to server when page is about to be hidden/unloaded
function flushAutosaveBeforeUnload() {
    // Return a Promise so callers (modal confirm) can wait for the send to be attempted
    return new Promise((resolve) => {
        try {
            const form = document.getElementById('exam-form');
            if (!form) return resolve();

            const url = (window.APP_URL || '') + '/controllers/auto_save.php';
            const fd = new FormData(form);

            // Ensure submission_id present
            if (!fd.has('submission_id')) {
                const sid = form.querySelector('input[name="submission_id"]');
                if (sid) fd.append('submission_id', sid.value);
            }

            // Use navigator.sendBeacon when available (reliable on unload)
            if (navigator.sendBeacon) {
                try {
                    navigator.sendBeacon(url, fd);
                } catch (e) {
                    // ignore
                }
                // give the browser a short moment to process
                return setTimeout(resolve, 200);
            }

            // Fallback to fetch with keepalive; wait for it but resolve on error/timeout
            if (window.fetch) {
                let settled = false;
                try {
                    fetch(url, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' })
                        .then(() => { if (!settled) { settled = true; resolve(); } })
                        .catch(() => { if (!settled) { settled = true; resolve(); } });
                } catch (e) {
                    // ignore
                }
                // Safety timeout in case fetch hangs
                setTimeout(() => { if (!settled) { settled = true; resolve(); } }, 1500);
                return;
            }
        } catch (e) {
            // ignore
        }
        resolve();
    });
}

// Also flush when page becomes hidden (user switches tab or navigates)
document.addEventListener('visibilitychange', function() {
    if (document.visibilityState === 'hidden') {
        try { flushAutosaveBeforeUnload(); } catch (e) {}
    }
});

// pagehide is fired on mobile/bfcache; flush then too
window.addEventListener('pagehide', function() { try { flushAutosaveBeforeUnload(); } catch(e){} });
</script>



<!-- Confirm Leave Modal -->
<div class="modal fade" id="confirmLeaveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bạn có chắc muốn rời khỏi trang?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Nếu bạn rời khỏi trang, các câu trả lời chưa được lưu có thể bị mất. Bạn có muốn lưu và rời đi không?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Ở lại</button>
                <button type="button" id="confirmLeaveBtn" class="btn btn-danger">Lưu và rời</button>
            </div>
        </div>
    </div>
</div>

<script>
// Intercept browser Back (popstate) and in-page navigation to show a modal instead of native beforeunload prompt
document.addEventListener('DOMContentLoaded', function() {
    // Push a state so that a back action triggers popstate which we can intercept
    try { history.pushState({exam_block: true}, document.title, window.location.href); } catch(e) {}

    // Flag that indicates user confirmed leaving
    window._allowPageUnload = window._allowPageUnload || false;

    // Popstate handler
    function onPopState(e) {
        if (window._allowPageUnload || window._forcedAutoSubmit || window._autoSubmitCountdown) {
            // allow navigation (forced submit in progress or countdown active)
            return;
        }

        // Prevent the actual navigation by pushing state back
        try { history.pushState({exam_block: true}, document.title, window.location.href); } catch(e) {}

        // Show modal to confirm leave
        const modalEl = document.getElementById('confirmLeaveModal');
        if (modalEl) {
            const bsModal = new bootstrap.Modal(modalEl);
            bsModal.show();

            const btn = document.getElementById('confirmLeaveBtn');
            const onConfirm = async function() {
                try { window._allowPageUnload = true; } catch(e) {}
                // Show overlay so user sees submit is in progress
                try { showSubmitOverlay(); } catch(e) {}
                // Wait a short while to ensure last input state is applied, then flush autosave
                try { await flushAutosaveBeforeUnload(); } catch(e) {}
                bsModal.hide();
                // remove popstate listener temporarily to avoid loop
                window.removeEventListener('popstate', onPopState);

                // Final submit the exam (so it is saved and graded)
                const form = document.getElementById('exam-form');
                if (form) {
                    let hidden = form.querySelector('input[name="submit_exam"][type="hidden"]');
                    if (!hidden) {
                        hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'submit_exam';
                        hidden.value = '1';
                        form.appendChild(hidden);
                    } else {
                        hidden.value = '1';
                    }
                    try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch(e) { form.submit(); }
                } else {
                    // fallback: go back
                    try { history.back(); } catch(e) { window.location.href = document.referrer || '/'; }
                }
            };

            btn.addEventListener('click', onConfirm, { once: true });
        } else {
            // fallback: show modal-based confirm (async) to avoid native blocking dialogs
            safeConfirm('Bạn có chắc muốn rời khỏi trang? Câu trả lời chưa lưu sẽ bị mất.').then(function(confirmed) {
                if (!confirmed) return;
                try { window._allowPageUnload = true; } catch(e) {}
                window.removeEventListener('popstate', onPopState);
                try { history.back(); } catch(e) { window.location.href = document.referrer || '/'; }
            });
        }
    }

    window.addEventListener('popstate', onPopState);

    // Intercept clicks on links that would navigate away
    document.addEventListener('click', function(e) {
        const a = e.target.closest('a');
        if (!a) return;
        // Ignore anchors with target _blank or same-page anchors or JS-only links
        const href = a.getAttribute('href');
        if (!href || href.startsWith('#') || a.target === '_blank' || href.startsWith('javascript:')) return;

        // If link is same-origin and would navigate away, show modal
        const url = new URL(href, window.location.href);
        if (url.origin !== window.location.origin) return; // allow external

    if (window._allowPageUnload || window._forcedAutoSubmit || window._autoSubmitCountdown) return; // already allowed, forced submit, or countdown active

        e.preventDefault();
        // show same modal
        const modalEl = document.getElementById('confirmLeaveModal');
        if (modalEl) {
            const bsModal = new bootstrap.Modal(modalEl);
            bsModal.show();
            const btn = document.getElementById('confirmLeaveBtn');
            btn.addEventListener('click', async function onceHandler() {
                try { window._allowPageUnload = true; } catch(e) {}
                try { showSubmitOverlay(); } catch(e) {}
                try { await flushAutosaveBeforeUnload(); } catch(e) {}
                bsModal.hide();

                // Final submit the exam before navigating away
                const form = document.getElementById('exam-form');
                if (form) {
                    let hidden = form.querySelector('input[name="submit_exam"][type="hidden"]');
                    if (!hidden) {
                        hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'submit_exam';
                        hidden.value = '1';
                        form.appendChild(hidden);
                    } else {
                        hidden.value = '1';
                    }
                    try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch(e) { form.submit(); }
                } else {
                    // If no form, navigate normally
                    window.location.href = url.href;
                }
            }, { once: true });
        } else {
            // Use async safeConfirm to avoid native blocking dialogs during enforced countdown
            safeConfirm('Bạn có chắc muốn rời khỏi trang? Câu trả lời chưa lưu sẽ bị mất.').then(function(confirmed) {
                if (!confirmed) return;
                try { flushAutosaveBeforeUnload(); } catch(e) {}
                window.location.href = url.href;
            });
        }
    });
});
</script>

<!-- Submit overlay shown during final submit -->
<div id="submitOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:12000;align-items:center;justify-content:center;">
    <div style="text-align:center;color:#fff;">
        <div class="spinner-border text-light" role="status" style="width:3rem;height:3rem;"></div>
        <div class="mt-3">Đang nộp bài... Vui lòng chờ</div>
    </div>
</div>

<script>
function showSubmitOverlay() {
    const el = document.getElementById('submitOverlay');
    if (el) el.style.display = 'flex';
}
function hideSubmitOverlay() {
    const el = document.getElementById('submitOverlay');
    if (el) el.style.display = 'none';
}
</script>

<!-- Confirm Submit Modal -->
<div class="modal fade" id="confirmSubmitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Xác nhận nộp bài</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Bạn có chắc muốn nộp bài? Sau khi nộp bạn sẽ không thể chỉnh sửa nữa.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="confirmSubmitBtn" class="btn btn-danger">Nộp bài</button>
            </div>
        </div>
    </div>
</div>

<script>
// Open modal when sidebar submit button is clicked
document.addEventListener('DOMContentLoaded', function() {
        const submitBtn = document.getElementById('submit-btn-sidebar');
        if (submitBtn) {
                submitBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        const modalEl = document.getElementById('confirmSubmitModal');
                        if (modalEl) {
                            // If anti-cheat camera preview exists, hide it while modal is visible
                            let cameraPreview = null;
                            try { if (typeof antiCheat !== 'undefined' && antiCheat && antiCheat.cameraPreviewEl) cameraPreview = antiCheat.cameraPreviewEl; } catch(e) {}

                            if (cameraPreview) cameraPreview.style.display = 'none';

                            const bsModal = new bootstrap.Modal(modalEl);

                            function onHidden() {
                                try { if (cameraPreview) cameraPreview.style.display = ''; } catch(e){}
                                modalEl.removeEventListener('hidden.bs.modal', onHidden);
                            }
                            modalEl.addEventListener('hidden.bs.modal', onHidden);

                            bsModal.show();
                        } else {
                                // Fallback to direct submit if modal not available
                                try { window._allowPageUnload = true; } catch(e){}
                                const form = document.getElementById('exam-form');
                                if (form) {
                                    let hidden = form.querySelector('input[name="submit_exam"][type="hidden"]');
                                    if (!hidden) {
                                        hidden = document.createElement('input');
                                        hidden.type = 'hidden';
                                        hidden.name = 'submit_exam';
                                        hidden.value = '1';
                                        form.appendChild(hidden);
                                    } else {
                                        hidden.value = '1';
                                    }
                                    try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch(e) { form.submit(); }
                                }
                        }
                });
        }

        const confirmBtn = document.getElementById('confirmSubmitBtn');
    if (confirmBtn) {
                confirmBtn.addEventListener('click', function() {
                        // Allow the page to unload without the beforeunload prompt
                        try { window._allowPageUnload = true; } catch(e){}
                        // Ensure server sees submit intent (some servers check for submit_exam)
                        const form = document.getElementById('exam-form');
                        if (form) {
                            // Add hidden submit flag so server-side isset($_POST['submit_exam']) is true
                            let hidden = form.querySelector('input[name="submit_exam"][type="hidden"]');
                            if (!hidden) {
                                hidden = document.createElement('input');
                                hidden.type = 'hidden';
                                hidden.name = 'submit_exam';
                                hidden.value = '1';
                                form.appendChild(hidden);
                            } else {
                                hidden.value = '1';
                            }
                            try {
                                // Use requestSubmit if available to simulate a real submit
                                if (typeof form.requestSubmit === 'function') {
                                    form.requestSubmit();
                                } else {
                                    form.submit();
                                }
                            } catch (e) {
                                form.submit();
                            }
                        }
                });
    }
});
</script>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
