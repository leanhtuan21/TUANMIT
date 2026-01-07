<?php
/**
 * Exam Enrollments Management
 * Quản lý phân quyền học sinh vào thi
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/User.php';

$examModel = new Exam($db);
$userModel = new User($db);

// admin flag for masking sensitive fields
$isAdmin = hasRole('admin');

$exam_id = (int)($_GET['exam_id'] ?? 0);
$success = '';
$error = '';

// Get exam info
$exam = $examModel->findById($exam_id);
if (!$exam) {
    $_SESSION['error'] = 'Đề thi không tồn tại';
    redirect('/views/admin/exams/index.php');
}

// Check permission
$currentUser = getCurrentUser();
if ($currentUser['role'] === 'teacher') {
    // Check if teacher created this exam OR is assigned to it
    $sql = "SELECT COUNT(*) as count FROM exams e
            LEFT JOIN exam_teachers et ON e.id = et.exam_id
            WHERE e.id = :exam_id 
            AND (e.created_by = :teacher_id OR et.teacher_id = :teacher_id2)";
    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':exam_id' => $exam_id,
        ':teacher_id' => $currentUser['id'],
        ':teacher_id2' => $currentUser['id']
    ]);
    $hasPermission = $stmt->fetch()['count'] > 0;
    
    if (!$hasPermission) {
        $_SESSION['error'] = 'Bạn không có quyền quản lý đề thi này';
        redirect('/views/admin/exams/index.php');
    }
}

// Handle enrollment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add') {
            $user_id = (int)($_POST['user_id'] ?? 0);
            if ($user_id) {
                try {
                    $sql = "INSERT INTO exam_enrollments (exam_id, user_id) 
                            VALUES (:exam_id, :user_id)";
                    $stmt = $db->prepare($sql);
                    $stmt->execute([
                        ':exam_id' => $exam_id,
                        ':user_id' => $user_id
                    ]);
                    $success = 'Đã thêm học sinh vào danh sách thi';
                } catch (PDOException $e) {
                    $error = 'Học sinh đã được phân quyền hoặc có lỗi xảy ra';
                }
            }
        } elseif ($action === 'remove') {
            $enrollment_id = (int)($_POST['enrollment_id'] ?? 0);
            if ($enrollment_id) {
                $sql = "DELETE FROM exam_enrollments WHERE id = :id AND exam_id = :exam_id";
                $stmt = $db->prepare($sql);
                $stmt->execute([':id' => $enrollment_id, ':exam_id' => $exam_id]);
                $success = 'Đã xóa học sinh khỏi danh sách thi';
            }
        } elseif ($action === 'add_all') {
            // Enroll all students
            try {
                $sql = "INSERT IGNORE INTO exam_enrollments (exam_id, user_id)
                        SELECT :exam_id, id FROM users WHERE role = 'student' AND status = 'active'";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':exam_id' => $exam_id
                ]);
                $success = 'Đã thêm tất cả học sinh vào danh sách thi';
            } catch (PDOException $e) {
                $error = 'Có lỗi xảy ra khi thêm học sinh';
            }
        } elseif ($action === 'remove_all') {
            $sql = "DELETE FROM exam_enrollments WHERE exam_id = :exam_id";
            $stmt = $db->prepare($sql);
            $stmt->execute([':exam_id' => $exam_id]);
            $success = 'Đã xóa tất cả học sinh khỏi danh sách thi';
        }
    }
}

// Get enrolled students
$sql = "SELECT e.id as enrollment_id, u.id, u.username, u.full_name, u.email, e.enrolled_at,
        (SELECT COUNT(*) FROM submissions s WHERE s.exam_id = :exam_id AND s.user_id = u.id) as has_submitted
        FROM exam_enrollments e
        JOIN users u ON e.user_id = u.id
        WHERE e.exam_id = :exam_id2
        ORDER BY u.full_name ASC";
$stmt = $db->prepare($sql);
$stmt->execute([':exam_id' => $exam_id, ':exam_id2' => $exam_id]);
$enrolled_students = $stmt->fetchAll();

// Get available students (not enrolled yet)
$sql = "SELECT u.id, u.username, u.full_name, u.email
        FROM users u
        WHERE u.role = 'student' 
        AND u.status = 'active'
        AND u.id NOT IN (SELECT user_id FROM exam_enrollments WHERE exam_id = :exam_id)
        ORDER BY u.full_name ASC";
$stmt = $db->prepare($sql);
$stmt->execute([':exam_id' => $exam_id]);
$available_students = $stmt->fetchAll();

$title = 'Phân quyền thi - ' . htmlspecialchars($exam['title']);
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-user-plus"></i> Phân quyền thi
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>
            
            <!-- Exam Info -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title"><?php echo htmlspecialchars($exam['title']); ?></h5>
                    <p class="card-text text-muted mb-2">
                        <i class="fas fa-clock"></i> <?php echo (int)$exam['duration_minutes']; ?> phút
                        <span class="ms-3"><i class="fas fa-question-circle"></i> <?php echo $exam['total_questions']; ?> câu hỏi</span>
                        <span class="ms-3"><i class="fas fa-calendar"></i> <?php echo date('d/m/Y H:i', strtotime($exam['start_time'])); ?> - <?php echo date('d/m/Y H:i', strtotime($exam['end_time'])); ?></span>
                    </p>
                    <div>
                        <span class="badge bg-<?php echo $exam['status'] === 'published' ? 'success' : 'warning'; ?>">
                            <?php echo $exam['status'] === 'published' ? 'Đã xuất bản' : 'Nháp'; ?>
                        </span>
                    </div>
                </div>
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
            
            <div class="row">
                <!-- Available Students -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-users"></i> Học sinh chưa được phân quyền (<?php echo count($available_students); ?>)</span>
                            <?php if (count($available_students) > 0) { ?>
                                <?php $addAllFormId = 'enroll_add_all_form_' . $exam_id; ?>
                                <form method="POST" style="display: inline;" id="<?php echo $addAllFormId; ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="add_all">
                                    <button type="button" class="btn btn-sm btn-light" data-confirm="Thêm tất cả học sinh vào danh sách thi?" data-confirm-form="#<?php echo $addAllFormId; ?>">
                                        <i class="fas fa-plus-circle"></i> Thêm tất cả
                                    </button>
                                </form>
                            <?php } ?>
                        </div>
                        <div class="card-body" style="max-height: 600px; overflow-y: auto;">
                            <?php if (count($available_students) > 0) { ?>
                                    <div class="mb-3">
                                        <input type="text" class="form-control" placeholder="Tìm học sinh..." data-client-search-target="#available-students-list" data-client-search-mode="list">
                                    </div>
                                    <div id="available-students-list" class="list-group">
                                        <?php foreach ($available_students as $student) { ?>
                                            <div class="list-group-item d-flex justify-content-between align-items-center" data-search-name="<?php echo htmlspecialchars($student['full_name'] . ' ' . $student['username']); ?>">
                                            <div>
                                                <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                <br>
                                                    <small class="text-muted">
                                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($student['username']); ?>
                                                    <span class="ms-2"><i class="fas fa-envelope"></i> <?php echo $isAdmin ? htmlspecialchars($student['email']) : htmlspecialchars(mask_email($student['email'] ?? '')); ?></span>
                                                </small>
                                            </div>
                                            <form method="POST" style="display: inline;">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="add">
                                                <input type="hidden" name="user_id" value="<?php echo $student['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-success">
                                                    <i class="fas fa-plus"></i> Thêm
                                                </button>
                                            </form>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } else { ?>
                                <p class="text-center text-muted py-4">
                                    <i class="fas fa-info-circle"></i> Không có học sinh nào
                                </p>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                
                <!-- Enrolled Students -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-check-circle"></i> Học sinh được phân quyền (<?php echo count($enrolled_students); ?>)</span>
                            <?php if (count($enrolled_students) > 0) { ?>
                                <?php $removeAllFormId = 'enroll_remove_all_form_' . $exam_id; ?>
                                <form method="POST" style="display: inline;" id="<?php echo $removeAllFormId; ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="remove_all">
                                    <button type="button" class="btn btn-sm btn-light" data-confirm="Xóa tất cả học sinh khỏi danh sách thi?" data-confirm-form="#<?php echo $removeAllFormId; ?>">
                                        <i class="fas fa-trash"></i> Xóa tất cả
                                    </button>
                                </form>
                            <?php } ?>
                        </div>
                        <div class="card-body" style="max-height: 600px; overflow-y: auto;">
                            <?php if (count($enrolled_students) > 0) { ?>
                                    <div class="mb-3">
                                        <input type="text" class="form-control" placeholder="Tìm học sinh đã phân công..." data-client-search-target="#enrolled-students-list" data-client-search-mode="list">
                                    </div>
                                    <div id="enrolled-students-list" class="list-group">
                                        <?php foreach ($enrolled_students as $student) { ?>
                                            <div class="list-group-item d-flex justify-content-between align-items-center" data-search-name="<?php echo htmlspecialchars($student['full_name'] . ' ' . $student['username']); ?>">
                                            <div>
                                                <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                <?php if ($student['has_submitted'] > 0) { ?>
                                                    <span class="badge bg-info ms-2">
                                                        <i class="fas fa-check"></i> Đã nộp bài
                                                    </span>
                                                <?php } ?>
                                                <br>
                                                    <small class="text-muted">
                                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($student['username']); ?>
                                                    <span class="ms-2"><i class="fas fa-envelope"></i> <?php echo $isAdmin ? htmlspecialchars($student['email']) : htmlspecialchars(mask_email($student['email'] ?? '')); ?></span>
                                                    <br>
                                                    <i class="fas fa-clock"></i> Phân quyền: <?php echo date('d/m/Y H:i', strtotime($student['enrolled_at'])); ?>
                                                </small>
                                            </div>
                                            <?php $removeSingleFormId = 'enroll_remove_single_' . $student['enrollment_id']; ?>
                                            <form method="POST" style="display: inline;" id="<?php echo $removeSingleFormId; ?>">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="remove">
                                                <input type="hidden" name="enrollment_id" value="<?php echo $student['enrollment_id']; ?>">
                                                <button type="button" class="btn btn-sm btn-danger" data-confirm="Xóa học sinh này khỏi danh sách thi?" data-confirm-form="#<?php echo $removeSingleFormId; ?>" <?php echo $student['has_submitted'] > 0 ? 'disabled title="Không thể xóa vì học sinh đã nộp bài"' : ''; ?>>
                                                    <i class="fas fa-times"></i> Xóa
                                                </button>
                                            </form>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } else { ?>
                                <p class="text-center text-muted py-4">
                                    <i class="fas fa-info-circle"></i> Chưa có học sinh nào được phân quyền
                                </p>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Statistics -->
            <div class="row mt-4">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-chart-bar"></i> Thống kê
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-md-3">
                                    <h3 class="text-primary"><?php echo count($enrolled_students); ?></h3>
                                    <p class="text-muted">Học sinh được phân quyền</p>
                                </div>
                                <div class="col-md-3">
                                    <h3 class="text-success">
                                        <?php 
                                        $submitted = array_filter($enrolled_students, function($s) { return $s['has_submitted'] > 0; });
                                        echo count($submitted);
                                        ?>
                                    </h3>
                                    <p class="text-muted">Đã nộp bài</p>
                                </div>
                                <div class="col-md-3">
                                    <h3 class="text-warning">
                                        <?php echo count($enrolled_students) - count($submitted); ?>
                                    </h3>
                                    <p class="text-muted">Chưa nộp bài</p>
                                </div>
                                <div class="col-md-3">
                                    <h3 class="text-info"><?php echo count($available_students); ?></h3>
                                    <p class="text-muted">Chưa được phân quyền</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
