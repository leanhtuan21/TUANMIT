<?php
/**
 * Teacher Dashboard
 */

require_once __DIR__ . '/../../includes/init.php';
requireRole('teacher');

require_once __DIR__ . '/../../models/Exam.php';
require_once __DIR__ . '/../../models/Submission.php';

$examModel = new Exam($db);
$submissionModel = new Submission($db);

// Get teacher's statistics
$teacherId = $_SESSION['user_id'];
$myExams = $examModel->getByTeacher($teacherId);
$totalExams = count($myExams);
$publishedExams = count(array_filter($myExams, fn($e) => $e['status'] === 'published'));

// Count backups relevant to this teacher (folders in uploads/backups)
$backupCount = 0;
$base = realpath(__DIR__ . '/../../');
$uploadsDir = $base . '/uploads';
$backupRoot = $uploadsDir . '/backups';
$allowedExamIds = array_map('intval', array_column($myExams, 'id'));
if (is_dir($backupRoot)) {
    $dir = new DirectoryIterator($backupRoot);
    foreach ($dir as $file) {
        if ($file->isDot()) continue;
        if (!$file->isDir()) continue;
        $bname = $file->getFilename();
        $bpath = $file->getRealPath();

        $allowed = false;
        // parse exam id from folder name
        if (preg_match('/^exam_(\d+)_/', $bname, $m)) {
            $eid = (int)$m[1];
            if (in_array($eid, $allowedExamIds, true)) $allowed = true;
        }

        // if not allowed yet, try reading backup.json to see if teacher is listed
        if (!$allowed) {
            $jsonFile = $bpath . '/backup.json';
            if (is_file($jsonFile)) {
                $data = @json_decode(@file_get_contents($jsonFile), true);
                if (is_array($data) && !empty($data['teachers']) && is_array($data['teachers'])) {
                    foreach ($data['teachers'] as $t) {
                        if (!empty($t['teacher_id']) && (int)$t['teacher_id'] === (int)$teacherId) { $allowed = true; break; }
                    }
                }
            }
        }

        if ($allowed) $backupCount++;
    }
}

// Get submissions for teacher's exams
$examIds = array_column($myExams, 'id');
$totalSubmissions = 0;
$avgScore = 0;

if (!empty($examIds)) {
    $stats = $submissionModel->getStatisticsByExams($examIds);
    $totalSubmissions = $stats['total_submissions'] ?? 0;
    $avgScore = $stats['avg_score'] ?? 0;
}

$title = 'Trang Giáo Viên';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../_sidebar.php'; ?>
        
        <!-- Main content -->
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Dashboard Giáo Viên</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="../admin/exams/create.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus"></i> Tạo đề thi mới
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card stat-card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                        Đề thi của tôi
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalExams; ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-file-alt fa-2x text-gray-300 icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card stat-card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                        Đã công bố
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $publishedExams; ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-check-circle fa-2x text-gray-300 icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card stat-card border-left-info shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                        Bài làm
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalSubmissions; ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-clipboard-check fa-2x text-gray-300 icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card stat-card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Điểm TB
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo number_format($avgScore, 2); ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-star fa-2x text-gray-300 icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Recent Exams -->
            <div class="row">
                <div class="col-lg-8 mb-4">
                    <div class="card shadow">
                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold text-primary">Đề thi gần đây của tôi</h6>
                            <a href="../admin/exams/index.php" class="btn btn-sm btn-outline-primary">Xem tất cả</a>
                        </div>
                        <div class="card-body">
                            <?php if (empty($myExams)) { ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                Bạn chưa tạo đề thi nào. <a href="../admin/exams/create.php">Tạo đề thi đầu tiên</a>
                            </div>
                            <?php } else { ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Tiêu đề</th>
                                            <th>Câu hỏi</th>
                                            <th>Thời gian</th>
                                            <th>Trạng thái</th>
                                            <th>Thao tác</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $recentExams = array_slice($myExams, 0, 5);
                                        foreach ($recentExams as $exam) {
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($exam['title']); ?></td>
                                            <td><?php echo $exam['question_count'] ?? 0; ?></td>
                                            <td><?php echo $exam['duration_minutes']; ?> phút</td>
                                            <td>
                                                <span class="badge badge-<?php echo $exam['status']; ?>">
                                                    <?php echo ucfirst($exam['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="../admin/exams/edit.php?id=<?php echo $exam['id']; ?>" 
                                                   class="btn btn-sm btn-info" title="Sửa">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="../admin/exams/questions.php?exam_id=<?php echo $exam['id']; ?>" 
                                                   class="btn btn-sm btn-primary" title="Câu hỏi">
                                                    <i class="fas fa-question-circle"></i>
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
                </div>
                
                <!-- Quick Actions -->
                <div class="col-lg-4 mb-4">
                    <div class="card shadow">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary">Thao tác nhanh</h6>
                        </div>
                        <div class="card-body">
                            <div class="list-group">
                                <a href="../admin/exams/create.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-plus-circle text-primary"></i> Tạo đề thi mới
                                </a>
                                <a href="../admin/submissions/index.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-clipboard-check text-info"></i> Xem bài làm
                                </a>
                                <a href="statistics.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-chart-line text-warning"></i> Thống kê chi tiết
                                </a>
                                <a href="../admin/exams/backups.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <span><i class="fas fa-hdd text-secondary"></i> Quản lý backup đề thi</span>
                                    <span class="badge bg-secondary rounded-pill"><?php echo $backupCount; ?></span>
                                </a>
                            </div>
                            
                            <hr>
                            
                            <div class="alert alert-info">
                                <i class="fas fa-lightbulb"></i>
                                <strong>Gợi ý</strong><br>
                                <small>
                                    • Thêm câu hỏi vào đề thi<br>
                                    • Phân quyền học sinh<br>
                                    • Chấm bài tự luận
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
