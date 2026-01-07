<?php
/**
 * Student Dashboard
 */

require_once __DIR__ . '/../../includes/init.php';
requireRole('student');

require_once __DIR__ . '/../../models/Exam.php';
require_once __DIR__ . '/../../models/Submission.php';

$examModel = new Exam($db);
$submissionModel = new Submission($db);

// Get available exams
$availableExams = $examModel->getAvailableForStudent($_SESSION['user_id']);

// Get recent submissions
$recentSubmissions = $submissionModel->getByUser($_SESSION['user_id'], 10, 0);

$title = 'Student Dashboard';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../_sidebar.php'; ?>
        
        <!-- Main content -->
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="container mt-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Xin chào, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h1>
                <p class="text-muted">Chào mừng bạn đến với hệ thống thi trắc nghiệm</p>
            </div>
            
            <!-- Available Exams -->
            <h4 class="mb-3">Bài thi khả dụng</h4>
            <div class="row mb-4" id="available-exams">
                <?php if (empty($availableExams)) { ?>
                <div class="col-12">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Hiện tại chưa có bài thi nào khả dụng
                    </div>
                </div>
                <?php } else { ?>
                <?php foreach ($availableExams as $exam) { ?>
                <div class="col-md-6 mb-3">
                    <div class="card shadow-hover">
                        <div class="card-body">
                            <h5 class="card-title"><?php echo htmlspecialchars($exam['title']); ?></h5>
                            <p class="card-text text-muted">
                                <?php echo htmlspecialchars(substr($exam['description'] ?? '', 0, 100)); ?>
                            </p>
                            
                            <div class="mb-2">
                                <small class="text-muted">
                                    <i class="fas fa-question-circle"></i> <?php echo $exam['question_count']; ?> câu hỏi
                                    &nbsp;&nbsp;
                                    <i class="fas fa-clock"></i> <?php echo $exam['duration_minutes']; ?> phút
                                    &nbsp;&nbsp;
                                    <i class="fas fa-redo"></i> <?php echo $exam['attempts_used']; ?>/<?php echo $exam['max_attempts']; ?> lần
                                </small>
                            </div>
                            
                            <div class="mb-2">
                                <small>
                                    <strong>Thời gian:</strong> <?php echo formatDateTime($exam['start_time']); ?> 
                                    - <?php echo formatDateTime($exam['end_time']); ?>
                                </small>
                            </div>
                            
                            <?php
                            $canTake = $examModel->canUserTakeExam($exam['id'], $_SESSION['user_id']);
                            ?>
                            
                            <?php if ($canTake['can_take']) { ?>
                                <?php if ($canTake['reason'] === 'continue') { ?>
                                    <a href="exams/take.php?id=<?php echo $exam['id']; ?>&submission_id=<?php echo $canTake['submission_id']; ?>" 
                                       class="btn btn-warning btn-block">
                                        <i class="fas fa-play"></i> Tiếp tục làm bài
                                    </a>
                                <?php } else { ?>
                                    <a href="exams/start.php?id=<?php echo $exam['id']; ?>" 
                                       class="btn btn-primary btn-block">
                                        <i class="fas fa-pencil-alt"></i> Vào thi
                                    </a>
                                <?php } ?>
                            <?php } else { ?>
                                <button class="btn btn-secondary btn-block" disabled>
                                    <i class="fas fa-lock"></i> <?php echo $canTake['reason']; ?>
                                </button>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <?php } ?>
                <?php } ?>
            </div>
            
            <!-- Recent Results -->
            <h4 class="mb-3">Kết quả gần đây</h4>
            <div class="card shadow">
                <div class="card-body">
                    <?php if (empty($recentSubmissions)) { ?>
                    <p class="text-center text-muted py-4">Bạn chưa có bài thi nào</p>
                    <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Đề thi</th>
                                    <th>Ngày thi</th>
                                    <th>Điểm</th>
                                    <th>Trạng thái</th>
                                    <th>Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentSubmissions as $submission) { ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($submission['exam_title']); ?></td>
                                    <td><?php echo formatDateTime($submission['start_time']); ?></td>
                                    <td>
                                        <?php if ($submission['status'] === 'graded') { ?>
                                            <strong class="<?php echo $submission['score'] >= 50 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo number_format($submission['score'], 2); ?>
                                            </strong>
                                        <?php } else { ?>
                                            <span class="text-muted">-</span>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?php
                                        $statusBadges = [
                                            'in_progress' => 'warning',
                                            'submitted' => 'info',
                                            'graded' => 'success'
                                        ];
                                        $badge = $statusBadges[$submission['status']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?php echo $badge; ?>">
                                            <?php echo ucfirst($submission['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($submission['status'] === 'graded') { ?>
                                            <a href="exams/result.php?submission_id=<?php echo $submission['id']; ?>" 
                                               class="btn btn-sm btn-info">
                                                <i class="fas fa-eye"></i> Xem
                                            </a>
                                        <?php } elseif ($submission['status'] === 'in_progress') { ?>
                                            <a href="exams/take.php?id=<?php echo $submission['exam_id']; ?>&submission_id=<?php echo $submission['id']; ?>" 
                                               class="btn btn-sm btn-warning">
                                                <i class="fas fa-play"></i> Tiếp tục
                                            </a>
                                        <?php } ?>
                                    </td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php } ?>
                </div>
            </div> <!-- /.container -->
        </main>
    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
