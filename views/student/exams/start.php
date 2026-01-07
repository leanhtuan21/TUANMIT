<?php
/**
 * Start Exam - Show instructions
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole('student');

require_once __DIR__ . '/../../../models/Exam.php';
$examModel = new Exam($db);

$examId = $_GET['id'] ?? null;
if (!$examId) {
    redirect('/views/student/dashboard.php');
}

$exam = $examModel->findById($examId);
if (!$exam) {
    setFlash('error', 'Không tìm thấy đề thi');
    redirect('/views/student/dashboard.php');
}

// Check if user can take exam
$canTake = $examModel->canUserTakeExam($examId, $_SESSION['user_id']);
if (!$canTake['can_take']) {
    setFlash('error', $canTake['reason']);
    redirect('/views/student/dashboard.php');
}

// Handle start
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_exam'])) {
    require_once __DIR__ . '/../../../models/Submission.php';
    $submissionModel = new Submission($db);
    // Prevent duplicate in-progress submissions: if an in-progress exists, reuse it
    $existing = $submissionModel->findInProgress($_SESSION['user_id'], $examId);
    if ($existing) {
        // Redirect to existing in-progress submission
        redirect('/views/student/exams/take.php?id=' . $examId . '&submission_id=' . $existing['id']);
    }

    $submissionId = $submissionModel->create([
        'user_id' => $_SESSION['user_id'],
        'exam_id' => $examId,
        'ip_address' => getClientIP(),
        'user_agent' => $_SERVER['HTTP_USER_AGENT'],
        'session_id' => session_id()
    ]);

    if ($submissionId) {
        redirect('/views/student/exams/take.php?id=' . $examId . '&submission_id=' . $submissionId);
    } else {
        setFlash('error', 'Không thể bắt đầu bài thi');
    }
}

require_once __DIR__ . '/../../../models/Question.php';
$questionModel = new Question($db);
$totalQuestions = $questionModel->countByExam($examId);
$totalPoints = $questionModel->getTotalPoints($examId);

$title = 'Bắt đầu bài thi';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">
                    <h3 class="mb-0"><i class="fas fa-clipboard-list"></i> <?php echo htmlspecialchars($exam['title']); ?></h3>
                </div>
                <div class="card-body">
                    <h5 class="mb-4">Thông tin bài thi</h5>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong><i class="fas fa-question-circle"></i> Số câu hỏi:</strong> <?php echo $totalQuestions; ?></p>
                            <p><strong><i class="fas fa-star"></i> Tổng điểm:</strong> <?php echo $totalPoints; ?></p>
                            <p><strong><i class="fas fa-clock"></i> Thời gian:</strong> <?php echo $exam['duration_minutes']; ?> phút</p>
                        </div>
                        <div class="col-md-6">
                            <p><strong><i class="fas fa-calendar"></i> Bắt đầu:</strong> <?php echo formatDateTime($exam['start_time']); ?></p>
                            <p><strong><i class="fas fa-calendar-check"></i> Kết thúc:</strong> <?php echo formatDateTime($exam['end_time']); ?></p>
                            <p><strong><i class="fas fa-check-double"></i> Điểm đạt:</strong> <?php echo $exam['pass_score']; ?>%</p>
                        </div>
                    </div>
                    
                    <?php if ($exam['description']) { ?>
                    <div class="alert alert-info">
                        <strong>Mô tả:</strong><br>
                        <?php echo nl2br(htmlspecialchars($exam['description'])); ?>
                    </div>
                    <?php } ?>
                    
                    <h5 class="mt-4 mb-3">Quy định thi</h5>
                    <div class="alert alert-warning">
                        <h6><i class="fas fa-exclamation-triangle"></i> Chú ý quan trọng:</h6>
                        <ul class="mb-0">
                            <li>Bạn có <strong><?php echo $exam['duration_minutes']; ?> phút</strong> để hoàn thành bài thi</li>
                            <li>Hệ thống <strong>tự động lưu</strong> câu trả lời của bạn mỗi 30 giây</li>
                            <?php if ($exam['require_fullscreen']) { ?>
                            <li>Bài thi sẽ <strong>tự động chuyển sang chế độ fullscreen</strong></li>
                            <?php } ?>
                            <li><strong>KHÔNG được</strong> chuyển tab hoặc cửa sổ khác</li>
                            <li><strong>KHÔNG được</strong> thoát chế độ fullscreen</li>
                            <li><strong>KHÔNG được</strong> copy/paste hoặc mở Developer Tools</li>
                            <li>Vi phạm <strong><?php echo $exam['max_violations']; ?> lần</strong> sẽ tự động nộp bài</li>
                            <?php if ($exam['enable_camera']) { ?>
                            <li>Camera sẽ được <strong>bật để giám sát</strong></li>
                            <?php } ?>
                            <li>Bài thi sẽ <strong>tự động nộp</strong> khi hết giờ</li>
                        </ul>
                    </div>
                    
                    <div class="alert alert-success">
                        <h6><i class="fas fa-lightbulb"></i> Mẹo làm bài:</h6>
                        <ul class="mb-0">
                            <li>Đọc kỹ câu hỏi trước khi trả lời</li>
                            <li>Quản lý thời gian hợp lý</li>
                            <li>Kiểm tra kỹ trước khi nộp bài</li>
                            <li>Không làm mới trang (F5) trong khi thi</li>
                        </ul>
                    </div>
                    
                    <form method="POST" action="">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="agree" required>
                            <label class="form-check-label" for="agree">
                                <strong>Tôi đã đọc và đồng ý với các quy định trên</strong>
                            </label>
                        </div>
                        
                        <div class="d-flex justify-content-between">
                            <a href="../dashboard.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Quay lại
                            </a>
                            <button type="submit" name="start_exam" class="btn btn-primary">
                                <i class="fas fa-play"></i> Bắt đầu làm bài
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
