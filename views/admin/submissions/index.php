<?php
/**
 * Submissions Management
 * Xem và quản lý bài làm của học sinh
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/User.php';
require_once __DIR__ . '/../../../models/Submission.php';

$examModel = new Exam($db);
$userModel = new User($db);
$submissionModel = new Submission($db);

$currentUser = getCurrentUser();
$isTeacher = $currentUser['role'] === 'teacher';
$userId = $currentUser['id'];
// admin flag for masking sensitive fields
$isAdmin = hasRole('admin');

$success = '';
$error = '';

// Get exam_id from URL if provided
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : null;

// Get exams based on role
if ($isTeacher) {
    $exams = $examModel->getByTeacher($userId);
} else {
    $exams = $examModel->getAll(null, 1000, 0);
}

// If exam_id is provided, check permission and show students
$selectedExam = null;
$submissions = [];

if ($exam_id) {
    // Check if teacher has permission to view this exam
    if ($isTeacher) {
        $hasPermission = false;
        foreach ($exams as $exam) {
            if ($exam['id'] == $exam_id) {
                $hasPermission = true;
                break;
            }
        }
        
        if (!$hasPermission) {
            setFlash('error', 'Bạn không có quyền xem bài làm của đề thi này');
            redirect('/views/admin/submissions/index.php');
        }
    }
    
    // Get exam info
    $selectedExam = $examModel->findById($exam_id);
    
    if ($selectedExam) {
        // Get submissions for this exam
        $sql = "SELECT s.*, 
                u.username, u.full_name, u.email,
                (SELECT COUNT(*) FROM monitoring_logs WHERE submission_id = s.id) as violation_count
                FROM submissions s
                JOIN users u ON s.user_id = u.id
                WHERE s.exam_id = :exam_id
                ORDER BY s.start_time DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([':exam_id' => $exam_id]);
        $submissions = $stmt->fetchAll();
    }
}

$title = 'Quản lý bài làm';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-clipboard-check"></i> Quản lý bài làm
                    <?php if ($selectedExam) { ?>
                        <small class="text-muted">- <?php echo htmlspecialchars($selectedExam['title']); ?></small>
                    <?php } ?>
                </h1>
                <?php if ($selectedExam) { ?>
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Quay lại danh sách đề thi
                </a>
                <?php } ?>
            </div>
            
            <?php if ($success) { ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <?php if ($error) { ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <?php if (!$exam_id) { ?>
                <!-- Hiển thị danh sách đề thi -->
                <div class="card shadow">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-file-alt"></i> Chọn đề thi để xem bài làm
                            <?php if ($isTeacher) { ?>
                                        <small class="text-muted">(Đề thi của bạn)</small>
                                    <?php } ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($exams)) { ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> 
                                <?php if ($isTeacher) { ?>
                                    Bạn chưa có đề thi nào. Hãy tạo đề thi mới hoặc đợi admin phân quyền cho bạn.
                                <?php } else { ?>
                                    Chưa có đề thi nào. Hãy tạo đề thi mới.
                                <?php } ?>
                            </div>
                        <?php } else { ?>
                            <div class="row">
                                <?php foreach ($exams as $exam) { ?>
                                    <?php
                                    // Get submission count for this exam
                                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM submissions WHERE exam_id = ?");
                                    $stmt->execute([$exam['id']]);
                                    $submissionCount = $stmt->fetch()['count'];
                                    
                                    // Get graded count
                                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM submissions WHERE exam_id = ? AND status = 'graded'");
                                    $stmt->execute([$exam['id']]);
                                    $gradedCount = $stmt->fetch()['count'];
                                    
                                    // Get average score
                                    $stmt = $db->prepare("SELECT AVG(score) as avg FROM submissions WHERE exam_id = ? AND score IS NOT NULL");
                                    $stmt->execute([$exam['id']]);
                                    $avgScore = $stmt->fetch()['avg'];
                                    ?>
                                    <div class="col-md-6 col-lg-4 mb-4">
                                        <div class="card h-100 shadow-sm hover-card">
                                            <div class="card-body">
                                                <h5 class="card-title">
                                                    <i class="fas fa-file-alt text-primary"></i>
                                                    <?php echo htmlspecialchars($exam['title']); ?>
                                                </h5>
                                                <p class="card-text text-muted mb-3">
                                                    <small>
                                                        <i class="fas fa-clock"></i> <?php echo $exam['duration_minutes']; ?> phút |
                                                        <i class="fas fa-question-circle"></i> <?php echo $exam['question_count']; ?> câu
                                                    </small>
                                                </p>
                                                
                                                <div class="mb-3">
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span><i class="fas fa-clipboard-list"></i> Tổng bài làm:</span>
                                                        <strong class="text-primary"><?php echo $submissionCount; ?></strong>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span><i class="fas fa-check-circle"></i> Đã chấm:</span>
                                                        <strong class="text-success"><?php echo $gradedCount; ?></strong>
                                                    </div>
                                                    <div class="d-flex justify-content-between">
                                                        <span><i class="fas fa-star"></i> Điểm TB:</span>
                                                        <strong class="text-warning">
                                                            <?php echo $avgScore ? number_format($avgScore, 2) : 'N/A'; ?>
                                                        </strong>
                                                    </div>
                                                </div>
                                                
                                                <a href="?exam_id=<?php echo $exam['id']; ?>" class="btn btn-primary w-100">
                                                    <i class="fas fa-eye"></i> Xem bài làm
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            <?php } else { ?>
                <!-- Hiển thị danh sách sinh viên đã làm bài -->
                <?php if ($selectedExam) { ?>
                    <!-- Exam Info -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-8">
                                    <h5 class="mb-3"><?php echo htmlspecialchars($selectedExam['title']); ?></h5>
                                    <p class="text-muted mb-0">
                                        <i class="fas fa-clock"></i> <?php echo $selectedExam['duration_minutes']; ?> phút |
                                        <i class="fas fa-question-circle"></i> <?php echo $selectedExam['question_count'] ?? 0; ?> câu hỏi |
                                        <i class="fas fa-calendar"></i> 
                                        <?php echo date('d/m/Y H:i', strtotime($selectedExam['start_time'])); ?> - 
                                        <?php echo date('d/m/Y H:i', strtotime($selectedExam['end_time'])); ?>
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <div class="badge bg-<?php echo $selectedExam['status'] === 'published' ? 'success' : 'warning'; ?> fs-6">
                                        <?php echo $selectedExam['status'] === 'published' ? 'Đã công bố' : 'Nháp'; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Statistics Cards -->
                    <?php
                    $totalSubs = count($submissions);
                    $gradedSubs = count(array_filter($submissions, fn($s) => $s['status'] === 'graded'));
                    $avgScore = 0;
                    $passCount = 0;
                    if ($totalSubs > 0) {
                        $scores = array_filter(array_column($submissions, 'score'), fn($s) => $s !== null);
                        if (!empty($scores)) {
                            $avgScore = array_sum($scores) / count($scores);
                            $passCount = count(array_filter($scores, fn($s) => $s >= $selectedExam['pass_score']));
                        }
                    }
                    $passRate = $totalSubs > 0 ? ($passCount / $totalSubs * 100) : 0;
                    ?>
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card border-primary">
                                <div class="card-body text-center">
                                    <h3 class="text-primary"><?php echo $totalSubs; ?></h3>
                                    <p class="text-muted mb-0">Tổng bài làm</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-success">
                                <div class="card-body text-center">
                                    <h3 class="text-success"><?php echo $gradedSubs; ?></h3>
                                    <p class="text-muted mb-0">Đã chấm</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-info">
                                <div class="card-body text-center">
                                    <h3 class="text-info"><?php echo number_format($avgScore, 2); ?></h3>
                                    <p class="text-muted mb-0">Điểm TB</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-warning">
                                <div class="card-body text-center">
                                    <h3 class="text-warning"><?php echo number_format($passRate, 1); ?>%</h3>
                                    <p class="text-muted mb-0">Tỷ lệ đậu</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Submissions Table -->
                    <div class="card shadow">
                        <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-users"></i> Danh sách sinh viên làm bài
                                </h5>
                            </div>
                            <div class="card-body pb-0">
                                <div class="row mb-3">
                                            <div class="col-md-6">
                                                <input type="text" id="submission-search" class="form-control" placeholder="Tìm theo tên, username hoặc email..." data-client-search-target=".table tbody" data-client-search-mode="table">
                                            </div>
                                    <div class="col-md-6 text-end">
                                        <small class="text-muted">Lọc nhanh trên danh sách trang hiện tại</small>
                                    </div>
                                </div>
                            </div>
                        <div class="card-body">
                            <?php if (empty($submissions)) { ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i> Chưa có sinh viên nào làm bài thi này.
                                </div>
                            <?php } else { ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>STT</th>
                                                <th>Sinh viên</th>
                                                <th>Email</th>
                                                <th>Thời gian bắt đầu</th>
                                                <th>Thời gian nộp</th>
                                                <th>Điểm</th>
                                                <th>Vi phạm</th>
                                                <th>Trạng thái</th>
                                                <th>Thao tác</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($submissions as $index => $submission) { ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($submission['full_name']); ?></strong><br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($submission['username']); ?></small>
                                                    </td>
                                                    <td>
                                                        <?php echo $isAdmin ? htmlspecialchars($submission['email']) : htmlspecialchars(mask_email($submission['email'] ?? '')); ?>
                                                    </td>
                                                    <td>
                                                        <small><?php echo date('d/m/Y H:i:s', strtotime($submission['start_time'])); ?></small>
                                                    </td>
                                                    <td>
                                                        <?php if ($submission['submit_time']) { ?>
                                                            <small><?php echo date('d/m/Y H:i:s', strtotime($submission['submit_time'])); ?></small>
                                                        <?php } else { ?>
                                                            <span class="badge bg-warning">Chưa nộp</span>
                                                        <?php } ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($submission['score'] !== null) { ?>
                                                            <span class="badge bg-<?php echo $submission['score'] >= $selectedExam['pass_score'] ? 'success' : 'danger'; ?>">
                                                                <?php echo number_format($submission['score'], 2); ?>
                                                            </span>
                                                        <?php } else { ?>
                                                            <span class="text-muted">-</span>
                                                        <?php } ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($submission['violation_count'] > 0) { ?>
                                                            <span class="badge bg-danger">
                                                                <?php echo $submission['violation_count']; ?>
                                                            </span>
                                                        <?php } else { ?>
                                                            <span class="badge bg-success">0</span>
                                                        <?php } ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        $statusBadge = [
                                                            'in_progress' => 'warning',
                                                            'submitted' => 'info',
                                                            'graded' => 'success'
                                                        ];
                                                        $statusText = [
                                                            'in_progress' => 'Đang làm',
                                                            'submitted' => 'Đã nộp',
                                                            'graded' => 'Đã chấm'
                                                        ];
                                                        ?>
                                                        <span class="badge bg-<?php echo $statusBadge[$submission['status']] ?? 'secondary'; ?>">
                                                            <?php echo $statusText[$submission['status']] ?? $submission['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <a href="view.php?id=<?php echo $submission['id']; ?>" 
                                                           class="btn btn-sm btn-info" 
                                                           title="Xem chi tiết">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                    <script>
                    // client-side search is handled by assets/js/common.js initClientSideSearch auto-init
                    </script>
                <?php } ?>
            <?php } ?>
        </main>
    </div>
</div>

<style>
.hover-card {
    transition: transform 0.2s, box-shadow 0.2s;
}
.hover-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.2) !important;
}
</style>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
