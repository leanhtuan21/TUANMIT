<?php
/**
 * Admin Dashboard
 */

require_once __DIR__ . '/../../includes/init.php';
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../models/User.php';
require_once __DIR__ . '/../../models/Exam.php';
require_once __DIR__ . '/../../models/Submission.php';

$userModel = new User($db);
$examModel = new Exam($db);
$submissionModel = new Submission($db);

// Get statistics based on role
$isTeacher = $_SESSION['role'] === 'teacher';
$userId = $_SESSION['user_id'];

if ($isTeacher) {
    // Teacher sees only their own exams
    $myExams = $examModel->getByTeacher($userId);
    $totalExams = count($myExams);
    $publishedExams = count(array_filter($myExams, fn($e) => $e['status'] === 'published'));
    $draftExams = count(array_filter($myExams, fn($e) => $e['status'] === 'draft'));

    $examIds = array_column($myExams, 'id');
    if (!empty($examIds)) {
        $stats = $submissionModel->getStatisticsByExams($examIds);

        // Get total submissions for teacher's exams
        $placeholders = implode(',', array_fill(0, count($examIds), '?'));
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM submissions WHERE exam_id IN ($placeholders)");
        $stmt->execute($examIds);
        $totalSubmissions = $stmt->fetch()['count'];

        // Get unique students who took teacher's exams
        $stmt = $db->prepare("SELECT COUNT(DISTINCT user_id) as count FROM submissions WHERE exam_id IN ($placeholders)");
        $stmt->execute($examIds);
        $totalStudentsInExams = $stmt->fetch()['count'];

        // Get today's submissions for teacher's exams
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM submissions WHERE exam_id IN ($placeholders) AND DATE(start_time) = CURDATE()");
        $stmt->execute($examIds);
        $todaySubmissions = $stmt->fetch()['count'];

        // Get active exams (ongoing)
        $now = date('Y-m-d H:i:s');
        $activeExamsCount = count(array_filter($myExams, function ($e) use ($now) {
            return $e['status'] === 'published' && $e['start_time'] <= $now && $e['end_time'] >= $now;
        }));
    } else {
        $stats = ['avg_score' => 0, 'total_submissions' => 0, 'total_students' => 0];
        $totalSubmissions = 0;
        $totalStudentsInExams = 0;
        $todaySubmissions = 0;
        $activeExamsCount = 0;
    }

    $totalUsers = null; // Teachers don't see user stats
    $totalStudents = null;
    $totalTeachers = null;
    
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
                            if (!empty($t['teacher_id']) && (int)$t['teacher_id'] === (int)$userId) { $allowed = true; break; }
                        }
                    }
                }
            }

            if ($allowed) $backupCount++;
        }
    }
} else {
    // Admin sees all
    $totalUsers = $userModel->count();
    $totalStudents = $userModel->count('student');
    $totalTeachers = $userModel->count('teacher');
    $totalExams = $examModel->count();
    $publishedExams = $examModel->count('published');
    $draftExams = $examModel->count('draft');
    $stats = $submissionModel->getStatistics();

    // Get total submissions
    $stmt = $db->query("SELECT COUNT(*) as count FROM submissions");
    $totalSubmissions = $stmt->fetch()['count'];

    // Get today's submissions
    $stmt = $db->query("SELECT COUNT(*) as count FROM submissions WHERE DATE(start_time) = CURDATE()");
    $todaySubmissions = $stmt->fetch()['count'];

    // Get active exams count
    $now = date('Y-m-d H:i:s');
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM exams WHERE status = 'published' AND start_time <= ? AND end_time >= ?");
    $stmt->execute([$now, $now]);
    $activeExamsCount = $stmt->fetch()['count'];

    // Get total students who have taken exams
    $stmt = $db->query("SELECT COUNT(DISTINCT user_id) as count FROM submissions");
    $totalStudentsInExams = $stmt->fetch()['count'];
}

$title = 'Admin Dashboard';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../_sidebar.php'; ?>

        <!-- Main content -->
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div
                class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Dashboard</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="exams/create.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus p-2"></i> Tạo đề thi mới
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
                                        <?php echo $isTeacher ? 'Đề thi của tôi' : 'Tổng đề thi'; ?>
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalExams; ?></div>
                                    <small class="text-muted">
                                        <i class="fas fa-check-circle text-success"></i> Công bố:
                                        <?php echo $publishedExams; ?>
                                        <i class="fas fa-edit text-warning ms-2"></i> Nháp: <?php echo $draftExams; ?>
                                    </small>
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
                                        <?php echo $isTeacher ? 'Lượt làm bài' : 'Tổng bài làm'; ?>
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalSubmissions; ?>
                                    </div>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar-day"></i> Hôm nay: <?php echo $todaySubmissions; ?>
                                    </small>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-clipboard-list fa-2x text-gray-300 icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!$isTeacher) { ?>
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stat-card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                            Người dùng
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalUsers; ?></div>
                                        <small class="text-muted">
                                            <i class="fas fa-user-graduate"></i> Học sinh: <?php echo $totalStudents; ?>
                                            <i class="fas fa-chalkboard-teacher ms-2"></i> GV: <?php echo $totalTeachers; ?>
                                        </small>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-users fa-2x text-gray-300 icon"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } else { ?>
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stat-card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                            Học sinh tham gia
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo $totalStudentsInExams; ?></div>
                                        <small class="text-muted">
                                            <i class="fas fa-poll"></i> Đang thi: <?php echo $activeExamsCount; ?>
                                        </small>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-user-graduate fa-2x text-gray-300 icon"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } ?>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card stat-card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Điểm trung bình
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo number_format($stats['avg_score'] ?? 0, 2); ?>/10
                                    </div>
                                    <small class="text-muted">
                                        <?php if ($isTeacher) { ?>
                                            <i class="fas fa-clipboard-check"></i> Đã chấm:
                                            <?php echo $stats['total_submissions'] ?? 0; ?>
                                        <?php } else { ?>
                                            <i class="fas fa-trophy"></i> Cao nhất:
                                            <?php echo number_format($stats['max_score'] ?? 0, 2); ?>
                                        <?php } ?>
                                    </small>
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
                            <h6 class="m-0 font-weight-bold text-primary">
                                <?php echo $isTeacher ? 'Đề thi của tôi' : 'Đề thi gần đây'; ?>
                            </h6>
                            <a href="exams/index.php" class="btn btn-sm btn-outline-primary">Xem tất cả</a>
                        </div>
                        <div class="card-body">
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
                                        if ($isTeacher) {
                                            $recentExams = array_slice($myExams ?? [], 0, 5);
                                        } else {
                                            $recentExams = $examModel->getAll(null, 5, 0);
                                        }
                                        foreach ($recentExams as $exam) {
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($exam['title']); ?></td>
                                                <td><?php echo $exam['question_count']; ?></td>
                                                <td><?php echo $exam['duration_minutes']; ?> phút</td>
                                                <td>
                                                    <span class="badge badge-<?php echo $exam['status']; ?>">
                                                        <?php echo ucfirst($exam['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="exams/edit.php?id=<?php echo $exam['id']; ?>"
                                                        class="btn btn-sm btn-info" title="Sửa">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="exams/questions.php?exam_id=<?php echo $exam['id']; ?>"
                                                        class="btn btn-sm btn-primary" title="Câu hỏi">
                                                        <i class="fas fa-question-circle"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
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
                                <a href="exams/create.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-plus-circle text-primary"></i> Tạo đề thi mới
                                </a>
                                <?php if (!$isTeacher) { ?>
                                    <a href="users/create.php" class="list-group-item list-group-item-action">
                                        <i class="fas fa-user-plus text-success"></i> Thêm người dùng
                                    </a>
                                <?php } ?>
                                <a href="exams/backups.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <span><i class="fas fa-folder-open text-secondary"></i> Quản lý backup đề thi</span>
                                    <?php if ($isTeacher && !empty($backupCount)) { ?><span class="badge bg-secondary rounded-pill"><?php echo $backupCount; ?></span><?php } ?>
                                </a>
                                <a href="submissions/index.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-clipboard-check text-info"></i> Xem bài làm
                                </a>
                                <a href="statistics.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-chart-line text-warning"></i> Thống kê chi tiết
                                </a>
                            </div>

                            <hr>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                <strong>Thống kê hôm nay</strong><br>
                                <small>
                                    <?php if ($isTeacher) { ?>
                                        Bài thi đang diễn ra: <strong><?php echo $activeExamsCount; ?></strong><br>
                                        Bài nộp hôm nay: <strong><?php echo $todaySubmissions; ?></strong><br>
                                        Học sinh tham gia: <strong><?php echo $totalStudentsInExams; ?></strong>
                                    <?php } else { ?>
                                        Bài thi đang diễn ra: <strong><?php echo $activeExamsCount; ?></strong><br>
                                        Bài nộp hôm nay: <strong><?php echo $todaySubmissions; ?></strong><br>
                                        Tổng học sinh làm bài: <strong><?php echo $totalStudentsInExams; ?></strong>
                                    <?php } ?>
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