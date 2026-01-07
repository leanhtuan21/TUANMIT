<?php
/**
 * View Violations
 * Xem chi tiết vi phạm của bài làm
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Submission.php';
require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/User.php';

$submissionModel = new Submission($db);
$examModel = new Exam($db);
$userModel = new User($db);

$submission_id = (int)($_GET['id'] ?? 0);

// Get submission
if (!empty($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
} else {
    $error = null;
}
$submission = $submissionModel->findById($submission_id);
if (!$submission) {
    $error = 'Bài làm không tồn tại';
}

// Get exam
$exam = $examModel->findById($submission['exam_id']);

// Get user
$user = $userModel->findById($submission['user_id']);

// Check permission
$currentUser = getCurrentUser();
if ($currentUser['role'] === 'teacher') {
    // Allow if teacher is creator OR assigned with can_view_stats permission
    $allowed = $examModel->hasTeacherPermission($exam['id'], $currentUser['id'], 'can_view_stats');
    if (!$allowed) {
        $error = 'Bạn không có quyền xem vi phạm này';
    }
}

// Get violations
if (!$error) {
    $sql = "SELECT * FROM monitoring_logs WHERE submission_id = :submission_id ORDER BY timestamp ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute([':submission_id' => $submission_id]);
    $violations = $stmt->fetchAll();

    // Group by type (use event_type fallback)
    $grouped_violations = [];
    foreach ($violations as $v) {
        $type = $v['event_type'] ?? ($v['violation_type'] ?? 'other');
        if (!isset($grouped_violations[$type])) {
            $grouped_violations[$type] = [];
        }
        $grouped_violations[$type][] = $v;
    }
}

$title = 'Vi phạm - ' . htmlspecialchars($user['full_name'] ?? '');
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <?php if (!empty($error)) { ?>
    <div class="alert alert-danger mt-4 mb-4 text-center">
        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
    </div>
    <?php exit; } ?>
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-exclamation-triangle text-danger"></i> Vi phạm phát hiện
                </h1>
                <div class="btn-toolbar">
                    <a href="view.php?id=<?php echo $submission_id; ?>" class="btn btn-outline-secondary me-2">
                        <i class="fas fa-eye"></i> Xem bài làm
                    </a>
                    <a href="index.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>
            
            <!-- Submission Info -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <p class="mb-1"><strong>Học sinh:</strong></p>
                            <p><?php echo htmlspecialchars($user['full_name']); ?></p>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>Đề thi:</strong></p>
                            <p><?php echo htmlspecialchars($exam['title']); ?></p>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>Thời gian thi:</strong></p>
                            <p>
                                <?php
                                $startTime = $submission['start_time'] ?? null;
                                if ($startTime) {
                                    echo date('d/m/Y H:i', strtotime($startTime));
                                } else {
                                    echo '<span class="text-muted">N/A</span>';
                                }
                                ?>
                            </p>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>Tổng vi phạm:</strong></p>
                            <p><span class="badge bg-danger fs-5"><?php echo count($violations); ?></span></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (empty($violations)) { ?>
            <!-- No Violations -->
            <div class="card shadow">
                <div class="card-body text-center py-5">
                    <i class="fas fa-check-circle fa-5x text-success mb-3"></i>
                    <h3>Không có vi phạm</h3>
                    <p class="text-muted">Học sinh đã làm bài nghiêm túc, không có hành vi gian lận</p>
                </div>
            </div>
            <?php } else { ?>
            
            <!-- Violation Summary -->
            <div class="row mb-4">
                <?php foreach ($grouped_violations as $type => $items) { ?>
                <div class="col-md-3">
                    <div class="card border-danger">
                        <div class="card-body text-center">
                            <h3 class="text-danger"><?php echo count($items); ?></h3>
                            <p class="mb-0 small"><?php echo htmlspecialchars($type); ?></p>
                        </div>
                    </div>
                </div>
                <?php } ?>
            </div>
            
            <!-- Timeline -->
            <div class="card shadow">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-clock"></i> Dòng thời gian vi phạm</h5>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php foreach ($violations as $index => $violation) { ?>
                        <div class="timeline-item mb-4 pb-4 <?php echo $index < count($violations) - 1 ? 'border-bottom' : ''; ?>">
                                    <div class="d-flex">
                                <div class="timeline-marker">
                                    <div class="bg-danger rounded-circle" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-exclamation text-white"></i>
                                    </div>
                                </div>
                                <div class="timeline-content ms-3 flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1">
                                                <span class="badge bg-danger"><?php echo htmlspecialchars($violation['violation_type'] ?? $violation['event_type'] ?? ''); ?></span>
                                            </h6>
                                            <p class="text-muted mb-2">
                                                <i class="fas fa-clock"></i> 
                                                <?php echo isset($violation['created_at']) && $violation['created_at'] ? date('d/m/Y H:i:s', strtotime($violation['created_at'])) : ''; ?>
                                            </p>
                                        </div>
                                        <span class="badge bg-secondary">#<?php echo $index + 1; ?></span>
                                    </div>
                                    
                                    <?php if (!empty($violation['details'])) { ?>
                                    <div class="alert alert-warning mb-0">
                                        <strong>Chi tiết:</strong> <?php echo nl2br(htmlspecialchars($violation['details'])); ?>
                                    </div>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            
            <!-- Violation Details Table -->
            <div class="card shadow mt-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-table"></i> Chi tiết vi phạm</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Thời gian</th>
                                    <th>Loại vi phạm</th>
                                    <th>Chi tiết</th>
                                    <th>Thời gian từ bắt đầu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($violations as $index => $violation) { ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo isset($violation['created_at']) && $violation['created_at'] ? date('H:i:s', strtotime($violation['created_at'])) : ''; ?></td>
                                    <td>
                                        <span class="badge bg-danger">
                                            <?php echo htmlspecialchars($violation['violation_type'] ?? $violation['event_type'] ?? ''); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($violation['details'] ?? 'N/A'); ?></td>
                                    <td>
                                        <?php
                                        $time_diff = 0;
                                        if (!empty($violation['created_at']) && !empty($submission['started_at'])) {
                                            $time_diff = strtotime($violation['created_at']) - strtotime($submission['started_at']);
                                        }
                                        $minutes = floor($time_diff / 60);
                                        $seconds = $time_diff % 60;
                                        echo sprintf('%02d:%02d', $minutes, $seconds);
                                        ?>
                                    </td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Warning Alert -->
            <div class="alert alert-danger mt-4">
                <h5 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Cảnh báo</h5>
                <p>Học sinh này đã có <strong><?php echo count($violations); ?> lần vi phạm</strong> trong quá trình làm bài.</p>
                <p class="mb-0">Vui lòng xem xét kỹ kết quả bài thi và có thể yêu cầu học sinh thi lại nếu cần thiết.</p>
            </div>
            
            <?php } ?>
            
        </main>
    </div>
</div>

<style>
.timeline {
    position: relative;
}
.timeline-item {
    position: relative;
}
.timeline-marker {
    flex-shrink: 0;
}
.timeline::before {
    content: '';
    position: absolute;
    left: 20px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #dee2e6;
}
</style>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
