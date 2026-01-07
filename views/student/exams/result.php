<?php
/**
 * View Exam Result
 */

require_once __DIR__ . '/../../../includes/init.php';
// Require login, then perform role-based authorization below so teachers/admins can view when allowed
requireLogin();

require_once __DIR__ . '/../../../models/Submission.php';
require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';

$submissionModel = new Submission($db);
$examModel = new Exam($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);

$submissionId = $_GET['submission_id'] ?? null;
if (!$submissionId) {
    redirect('/views/student/dashboard.php');
}

$submission = $submissionModel->findById($submissionId);
if (!$submission) {
    setFlash('error', 'Không tìm thấy bài làm');
    redirect('/views/student/dashboard.php');
}

// Authorization: students can view their own submissions; admins can view any; teachers can view if assigned and have view permission
$allowed = false;
if (hasRole('student')) {
    if ($submission['user_id'] == ($_SESSION['user_id'] ?? null)) {
        $allowed = true;
    }
} elseif (hasRole('admin')) {
    $allowed = true;
} elseif (hasRole('teacher')) {
    // allow if teacher is assigned to the exam and has can_view_stats permission
    try {
        if ($examModel->hasTeacherPermission($submission['exam_id'], $_SESSION['user_id'] ?? null, 'can_view_stats')) {
            $allowed = true;
        }
    } catch (Exception $e) {
        // fallback: deny
        $allowed = false;
    }
}

if (!$allowed) {
    setFlash('error', 'Không tìm thấy bài làm');
    redirect('/views/student/dashboard.php');
}

$exam = $examModel->findById($submission['exam_id']);

// Đảm bảo bài làm đã được chấm điểm để có is_correct/points_earned
if (($submission['status'] ?? '') !== 'graded') {
    $submissionModel->gradeSubmission($submissionId);
    // Reload to reflect updated status/score
    $submission = $submissionModel->findById($submissionId);
}

$userAnswers = $submissionModel->getUserAnswers($submissionId);

// Get questions with correct answers
$questions = $questionModel->getAllWithAnswers($exam['id'], false, false, null);
$questionsMap = [];
foreach ($questions as $q) {
    $questionsMap[$q['id']] = $q;
}

$title = 'Kết quả thi';
$extra_css = '<style>
    .question-image{
        max-width:200px;
        width:100%;
        height:auto;
        border:1px solid #e9e9e9;
        padding:6px;
        border-radius:6px;
        display:block;
        margin:8px 0;
    }
    .answer-image{
        max-width:100px;
        width:auto;
        height:auto;
        border:1px solid #e9e9e9;
        padding:4px;
        border-radius:4px;
        margin-top:6px;
        display:inline-block;
        vertical-align:middle;
    }
    @media (max-width: 768px) {
        .question-image { max-width: 60%; }
        .answer-image { max-width: 40%; }
    }
</style>';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../../_sidebar.php'; ?>

        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="container mt-4">
                <div class="row justify-content-center">
                    <div class="col-lg-10">
            <!-- Result Card: Luôn hiển thị tổng quan kết quả -->
            <div class="card shadow-lg mb-4">
                <div class="card-header bg-<?php echo $submission['score'] >= $exam['pass_score'] ? 'success' : 'danger'; ?> text-white">
                    <h3 class="mb-0">
                        <i class="fas fa-<?php echo $submission['score'] >= $exam['pass_score'] ? 'check-circle' : 'times-circle'; ?>"></i>
                        <?php echo $submission['score'] >= $exam['pass_score'] ? 'Đạt' : 'Không đạt'; ?>
                    </h3>
                </div>
                <div class="card-body">
                    <h4 class="mb-4"><?php echo htmlspecialchars($exam['title']); ?></h4>
                    <div class="row text-center mb-4">
                        <div class="col-md-3">
                            <div class="p-3 bg-light rounded">
                                <h2 class="text-<?php echo $submission['score'] >= $exam['pass_score'] ? 'success' : 'danger'; ?>">
                                    <?php echo number_format($submission['score'], 2); ?>
                                </h2>
                                <small class="text-muted">Điểm số</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 bg-light rounded">
                                <h2 class="text-info">
                                    <?php echo count($userAnswers); ?>
                                </h2>
                                <small class="text-muted">Câu đã trả lời</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 bg-light rounded">
                                <h2 class="text-success">
                                    <?php echo count(array_filter($userAnswers, fn($a) => $a['is_correct'])); ?>
                                </h2>
                                <small class="text-muted">Câu đúng</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 bg-light rounded">
                                <h2 class="text-warning">
                                    <?php echo gmdate('i:s', $submission['time_taken']); ?>
                                </h2>
                                <small class="text-muted">Thời gian</small>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Ngày thi:</strong> <?php echo formatDateTime($submission['start_time']); ?></p>
                            <p><strong>Ngày nộp:</strong> <?php echo formatDateTime($submission['submit_time']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Điểm đạt:</strong> <?php echo $exam['pass_score']; ?>%</p>
                            <p><strong>Trạng thái:</strong> 
                                <span class="badge bg-<?php echo $submission['score'] >= $exam['pass_score'] ? 'success' : 'danger'; ?>">
                                    <?php echo $submission['score'] >= $exam['pass_score'] ? 'ĐẠT' : 'KHÔNG ĐẠT'; ?>
                                </span>
                            </p>
                        </div>
                    </div>
                    <?php if ($submission['violations_count'] > 0) { ?>
                    <div class="alert alert-warning mt-3">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Cảnh báo:</strong> Bài làm có <?php echo $submission['violations_count']; ?> lần vi phạm quy định thi.
                    </div>
                    <?php } ?>
                </div>
            </div>
            
            <?php if ($exam['allow_review']) { ?>
            <div class="card shadow">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-clipboard-list"></i> Xem lại bài làm</h5>
                </div>
                <div class="card-body">
                    <?php foreach ($userAnswers as $index => $userAnswer) { ?>
                    <?php
                    // Load the question fresh per user answer to avoid mismatches when questions/answers changed after submission
                    $question = $questionModel->getWithAnswers($userAnswer['question_id'], false, null);
                    // Fallback: if not found in live data, try questions map (previously loaded snapshot)
                    if (!$question) {
                        $question = $questionsMap[$userAnswer['question_id']] ?? null;
                    }
                    if (!$question) continue;
                    ?>
                    <div class="question-card <?php echo $userAnswer['is_correct'] ? 'border-success' : 'border-danger'; ?>" 
                         style="border-left: 4px solid;">
                        <div class="d-flex align-items-start mb-3">
                            <span class="question-number bg-<?php echo $userAnswer['is_correct'] ? 'success' : 'danger'; ?>">
                                <?php echo $index + 1; ?>
                            </span>
                            <div class="flex-grow-1">
                                <h6>
                                    <?php echo nl2br(htmlspecialchars($question['question_text'])); ?>
                                    <span class="badge bg-<?php echo $userAnswer['is_correct'] ? 'success' : 'danger'; ?> ms-2">
                                        <?php echo $userAnswer['is_correct'] ? 'Đúng' : 'Sai'; ?> 
                                        (<?php echo $userAnswer['points_earned']; ?>/<?php echo $userAnswer['max_points']; ?> điểm)
                                    </span>
                                </h6>
                                
                          <?php if ($question['question_image']) { 
                             $qimg = UPLOAD_URL . '/questions/' . $question['question_image'];
                          ?>
                          <img src="<?php echo $qimg; ?>" 
                              class="question-image" alt="Question">
                          <?php } ?>
                                
                                <!-- Show answers based on type -->
                                <?php if (in_array($question['question_type'], ['radio', 'checkbox', 'select'])) { ?>
                                    <?php
                                    // Normalize user's selected answers (support JSON array or scalar id)
                                    $userAnswerIds = [];
                                    $answerIdsRaw = $userAnswer['answer_ids'] ?? null;
                                    if (is_string($answerIdsRaw)) {
                                        $decoded = json_decode($answerIdsRaw, true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $userAnswerIds = $decoded;
                                        } elseif (ctype_digit($answerIdsRaw)) {
                                            $userAnswerIds = [intval($answerIdsRaw)];
                                        }
                                    } elseif (is_numeric($answerIdsRaw)) {
                                        $userAnswerIds = [intval($answerIdsRaw)];
                                    }
                                    $correctIds = array_column(array_filter($question['answers'], fn($a) => $a['is_correct']), 'id');
                                    ?>
                                    
                                    <div class="mt-3">
                                        <?php foreach ($question['answers'] as $answer) { ?>
                                        <?php
                                        $isUserAnswer = in_array($answer['id'], $userAnswerIds);
                                        $isCorrect = $answer['is_correct'];
                                        $class = '';
                                        $icon = '';
                                        
                                        if ($isUserAnswer && $isCorrect) {
                                            $class = 'border-success bg-success bg-opacity-10';
                                            $icon = '<i class="fas fa-check-circle text-success"></i>';
                                        } elseif ($isUserAnswer && !$isCorrect) {
                                            $class = 'border-danger bg-danger bg-opacity-10';
                                            $icon = '<i class="fas fa-times-circle text-danger"></i>';
                                        } elseif (!$isUserAnswer && $isCorrect) {
                                            $class = 'border-success';
                                            $icon = '<i class="fas fa-check-circle text-success"></i>';
                                        }
                                        ?>
                                        <div class="answer-option <?php echo $class; ?>" style="pointer-events: none;">
                                            <?php echo $icon; ?>
                                                <?php echo htmlspecialchars($answer['answer_text']); ?>
                                                <?php if ($answer['answer_image']) {
                                                    $aimg = UPLOAD_URL . '/answers/' . $answer['answer_image'];
                                                ?>
                                                <br><img src="<?php echo $aimg; ?>" class="answer-image" alt="Answer image">
                                                <?php } ?>
                                                <?php if ($isCorrect && !$isUserAnswer) { ?>
                                                    <span class="badge bg-success">Đáp án đúng</span>
                                                <?php } ?>
                                        </div>
                                        <?php } ?>
                                        <?php if (empty($question['answers'])) { ?>
                                            <p class="text-muted">Không có lựa chọn để hiển thị.</p>
                                        <?php } ?>
                                    </div>
                                    
                                <?php } elseif ($question['question_type'] === 'input') { ?>
                                    <div class="mt-3">
                                        <p><strong>Câu trả lời của bạn:</strong> 
                                            <span class="text-<?php echo $userAnswer['is_correct'] ? 'success' : 'danger'; ?>">
                                                <?php echo htmlspecialchars($userAnswer['answer_text']); ?>
                                            </span>
                                        </p>
                                        <?php if (!$userAnswer['is_correct']) { ?>
                                        <p><strong>Đáp án đúng:</strong> 
                                            <?php
                                            $correctAnswers = $answerModel->getCorrectAnswers($question['id']);
                                            $texts = array_column($correctAnswers, 'answer_text');
                                            echo $texts ? htmlspecialchars(implode(', ', $texts)) : '<span class="text-muted">(chưa cấu hình đáp án đúng)</span>';
                                            ?>
                                        </p>
                                        <?php } ?>
                                    </div>
                                    
                                <?php } elseif ($question['question_type'] === 'matching') { ?>
                                    <?php
                                    // User matches: { leftPairId: rightPairId }
                                    $userMatchesRaw = $userAnswer['answer_text'] ?? '{}';
                                    if (!is_string($userMatchesRaw) || $userMatchesRaw === null) { $userMatchesRaw = '{}'; }
                                    $userMatches = json_decode($userMatchesRaw, true) ?? [];

                                    // Build correct pairs and optional labels from answers
                                    $pairs = [];
                                    foreach ($question['answers'] as $ans) {
                                        $pair = json_decode($ans['answer_text'] ?? '', true);
                                        if (is_array($pair) && isset($pair['pair_id'])) {
                                            $pairs[$pair['pair_id']] = [
                                                'left' => $pair['left'] ?? ('Cặp #' . $pair['pair_id']),
                                                'right' => $pair['right'] ?? ('Cặp #' . $pair['pair_id'])
                                            ];
                                        }
                                    }
                                    ?>
                                    <div class="mt-3">
                                        <?php if (empty($pairs)) { ?>
                                            <p class="text-muted">Không có dữ liệu cặp để hiển thị.</p>
                                        <?php } else { ?>
                                            <?php foreach ($pairs as $pid => $label) { ?>
                                                        <?php
                                                        $chosen = $userMatches[$pid] ?? null;
                                                        // chosen label if available
                                                        $chosenLabel = $chosen && isset($pairs[$chosen]) ? $pairs[$chosen]['right'] : ($chosen ? (string)$chosen : '(không chọn)');
                                                        $correctLabel = $label['right'] ?? '(chưa cấu hình)';
                                                        $isRight = ($chosen !== null && (string)$chosen === (string)$pid);
                                                        $class = $isRight ? 'border-success bg-success bg-opacity-10' : 'border-danger bg-danger bg-opacity-10';
                                                        ?>
                                                        <div class="answer-option <?php echo $class; ?> d-flex align-items-center justify-content-between" style="pointer-events:none;">
                                                            <div>
                                                                <strong><?php echo htmlspecialchars($label['left']); ?></strong>
                                                                <span class="mx-2">→</span>
                                                                <span class="ms-1"><?php echo htmlspecialchars($chosenLabel); ?></span>
                                                            </div>
                                                            <div class="text-end">
                                                                <?php if ($isRight) { ?>
                                                                    <span class="badge bg-success"><i class="fas fa-check-circle"></i> Đúng</span>
                                                                <?php } else { ?>
                                                                    <div><span class="badge bg-danger">Bạn nối: <?php echo htmlspecialchars((string)$chosenLabel); ?></span></div>
                                                                    <div class="mt-1"><span class="badge bg-success">Đúng: <?php echo htmlspecialchars($correctLabel); ?></span></div>
                                                                <?php } ?>
                                                            </div>
                                                        </div>
                                                    <?php } ?>
                                        <?php } ?>
                                    </div>

                                <?php } elseif ($question['question_type'] === 'essay') { ?>
                                    <div class="mt-3">
                                        <p><strong>Câu trả lời của bạn:</strong></p>
                                        <div class="p-3 bg-light rounded">
                                            <?php echo nl2br(htmlspecialchars($userAnswer['answer_text'])); ?>
                                        </div>
                                        <p class="mt-2"><small class="text-muted">Câu tự luận sẽ được giáo viên chấm điểm</small></p>
                                    </div>
                                <?php } ?>
                                
                                <!-- Explanation -->
                                <?php if ($question['explanation']) { ?>
                                <div class="alert alert-info mt-3">
                                    <strong><i class="fas fa-lightbulb"></i> Giải thích:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($question['explanation'])); ?>
                                </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                    <?php } ?>
                </div>
            </div>
            <?php } ?>
            
            <div class="text-center my-4">
                <a href="../dashboard.php" class="btn btn-primary btn-lg">
                    <i class="fas fa-home"></i> Về trang chủ
                </a>
                <?php if ($exam['allow_review']) { ?>
                <button onclick="window.print()" class="btn btn-outline-secondary btn-lg">
                    <i class="fas fa-print"></i> In kết quả
                </button>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
