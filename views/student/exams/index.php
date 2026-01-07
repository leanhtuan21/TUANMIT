<?php
/**
 * Student Exams List
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole('student');

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Submission.php';
$examModel = new Exam($db);
$submissionModel = new Submission($db);

$exams = $examModel->getAvailableForStudent($_SESSION['user_id']);

$title = 'Bài thi của tôi';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <?php include __DIR__ . '/../_sidebar.php'; ?>

        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="container mt-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3><i class="fas fa-book"></i> Bài thi</h3>
                    <div class="d-flex align-items-center gap-3">
                        <a href="../dashboard.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Trang chủ</a>
                    </div>
                </div>

                <?php if (empty($exams)) { ?>
                    <div class="alert alert-info"><i class="fas fa-info-circle"></i> Hiện chưa có bài thi nào khả dụng.</div>
                <?php } else { ?>
                    <div class="row">
                        <?php foreach ($exams as $exam) { ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($exam['title']); ?></h5>
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-question-circle"></i> <?php echo $exam['question_count']; ?> câu hỏi
                                        &nbsp;&nbsp;<i class="fas fa-clock"></i> <?php echo $exam['duration_minutes']; ?> phút
                                        &nbsp;&nbsp;<i class="fas fa-redo"></i> <?php echo $exam['attempts_used']; ?>/<?php echo $exam['max_attempts']; ?> lần
                                    </p>
                                    <p class="small mb-3"><strong>Thời gian:</strong> <?php echo formatDateTime($exam['start_time']); ?> - <?php echo formatDateTime($exam['end_time']); ?></p>
                                    <?php $canTake = $examModel->canUserTakeExam($exam['id'], $_SESSION['user_id']); ?>
                                    <?php if ($canTake['can_take']) { ?>
                                        <?php if (($canTake['reason'] ?? '') === 'continue') { ?>
                                            <a class="btn btn-warning" href="take.php?id=<?php echo $exam['id']; ?>&submission_id=<?php echo $canTake['submission_id']; ?>"><i class="fas fa-play"></i> Tiếp tục</a>
                                        <?php } else { ?>
                                            <a class="btn btn-primary" href="start.php?id=<?php echo $exam['id']; ?>"><i class="fas fa-pencil-alt"></i> Vào thi</a>
                                        <?php } ?>
                                    <?php } else { ?>
                                        <button class="btn btn-secondary" disabled><i class="fas fa-lock"></i> <?php echo $canTake['reason']; ?></button>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
