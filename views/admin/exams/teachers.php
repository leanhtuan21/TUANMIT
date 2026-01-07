<?php
/**
 * Quản lý giáo viên cho đề thi (Chỉ Admin)
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole('admin'); // Chỉ admin mới được phân quyền giáo viên

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/User.php';

$db = Database::getInstance()->getConnection();
$examModel = new Exam($db);
$userModel = new User($db);

$examId = $_GET['exam_id'] ?? null;

if (!$examId) {
    header('Location: /views/admin/exams/index.php');
    exit;
}

$exam = $examModel->findById($examId);
if (!$exam) {
    die("Đề thi không tồn tại");
}

// Xử lý thêm giáo viên
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_teacher') {
        $teacherId = $_POST['teacher_id'];
        $permissions = [
            'can_edit' => isset($_POST['can_edit']) ? 1 : 0,
            'can_grade' => isset($_POST['can_grade']) ? 1 : 0,
            'can_view_stats' => isset($_POST['can_view_stats']) ? 1 : 0
        ];

        // Server-side guard: do not allow assigning the exam creator — creator has implicit rights
        if ((int)$teacherId === (int)$exam['created_by']) {
            $error = "Không thể phân quyền cho người tạo đề; họ đã có quyền mặc định.";
        } else {
            if ($examModel->assignTeacher($examId, $teacherId, $_SESSION['user_id'], $permissions)) {
                $success = "Đã thêm giáo viên thành công!";
            } else {
                $error = "Không thể thêm giáo viên. Có thể giáo viên đã được phân quyền.";
            }
        }
    } elseif ($_POST['action'] === 'remove_teacher') {
        $teacherId = $_POST['teacher_id'];
        if ($examModel->removeTeacher($examId, $teacherId)) {
            $success = "Đã xóa giáo viên thành công!";
        } else {
            $error = "Không thể xóa giáo viên.";
        }
    } elseif ($_POST['action'] === 'update_permissions') {
        $teacherId = $_POST['teacher_id'];
        $permissions = [
            'can_edit' => isset($_POST['can_edit']) ? 1 : 0,
            'can_grade' => isset($_POST['can_grade']) ? 1 : 0,
            'can_view_stats' => isset($_POST['can_view_stats']) ? 1 : 0
        ];
        
        if ($examModel->updateTeacherPermissions($examId, $teacherId, $permissions)) {
            $success = "Đã cập nhật quyền thành công!";
        } else {
            $error = "Không thể cập nhật quyền.";
        }
    }
}

// Lấy danh sách giáo viên đã được phân quyền
$assignedTeachers = $examModel->getAssignedTeachers($examId);

// Lấy danh sách tất cả giáo viên để thêm
$allTeachers = $userModel->getUsersByRole('teacher');
$assignedIds = array_column($assignedTeachers, 'id');
// Exclude the exam creator from the available list — creator has implicit full rights
$availableTeachers = array_filter($allTeachers, function($teacher) use ($assignedIds, $exam) {
    return !in_array($teacher['id'], $assignedIds) && $teacher['id'] != $exam['created_by'];
});

$title = "Quản lý giáo viên - " . $exam['title'];
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../../_sidebar.php'; ?>

        <!-- Main content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <div>
                    <h1 class="h2">
                        <i class="fas fa-chalkboard-teacher"></i> Quản lý giáo viên
                    </h1>
                    <p class="text-muted mb-0">
                        <strong>Đề thi:</strong> <?php echo htmlspecialchars($exam['title']); ?>
                        <span class="badge bg-info ms-2">
                            <i class="fas fa-user"></i> Người tạo: <?php echo htmlspecialchars($exam['creator_name']); ?>
                        </span>
                    </p>
                </div>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>

            <?php if (isset($success)) { ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>

            <?php if (isset($error)) { ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>

            <!-- Thêm giáo viên mới -->
            <?php if (!empty($availableTeachers)) { ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-user-plus"></i> Thêm giáo viên</h5>
                </div>
                <div class="card-body">
                    <form method="POST" class="row g-3">
                        <input type="hidden" name="action" value="add_teacher">
                        
                        <div class="col-md-4">
                            <label class="form-label">Chọn giáo viên</label>
                            <select name="teacher_id" class="form-select" required>
                                <option value="">-- Chọn giáo viên --</option>
                                <?php foreach ($availableTeachers as $teacher) { ?>
                                    <option value="<?php echo $teacher['id']; ?>">
                                        <?php echo htmlspecialchars($teacher['full_name']); ?> 
                                        (<?php echo htmlspecialchars($teacher['email']); ?>)
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Quyền hạn</label>
                            <div class="d-flex gap-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="can_edit" id="can_edit" checked>
                                    <label class="form-check-label" for="can_edit">
                                        <i class="fas fa-edit text-primary"></i> Chỉnh sửa
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="can_grade" id="can_grade" checked>
                                    <label class="form-check-label" for="can_grade">
                                        <i class="fas fa-check-circle text-success"></i> Chấm điểm
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="can_view_stats" id="can_view_stats" checked>
                                    <label class="form-check-label" for="can_view_stats">
                                        <i class="fas fa-chart-bar text-info"></i> Xem thống kê
                                    </label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-plus"></i> Thêm
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php } ?>

            <!-- Danh sách giáo viên đã được phân quyền -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-users"></i> Giáo viên được phân quyền 
                        <span class="badge bg-primary"><?php echo count($assignedTeachers); ?></span>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($assignedTeachers)) { ?>
                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle"></i> 
                            Chưa có giáo viên nào được phân quyền cho đề thi này.
                        </div>
                    <?php } else { ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Giáo viên</th>
                                        <th>Email</th>
                                        <th>Quyền hạn</th>
                                        <th>Người phân quyền</th>
                                        <th>Ngày phân quyền</th>
                                        <th width="120">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignedTeachers as $teacher) { ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($teacher['full_name']); ?></strong>
                                            </td>
                                            <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                            <td>
                                                <form method="POST" class="permissions-form">
                                                    <input type="hidden" name="action" value="update_permissions">
                                                    <input type="hidden" name="teacher_id" value="<?php echo $teacher['id']; ?>">
                                                    
                                                    <div class="d-flex gap-2 flex-wrap">
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="checkbox" 
                                                                   name="can_edit" id="edit_<?php echo $teacher['id']; ?>" 
                                                                   <?php echo $teacher['can_edit'] ? 'checked' : ''; ?>
                                                                   onchange="this.form.submit()">
                                                            <label class="form-check-label" for="edit_<?php echo $teacher['id']; ?>">
                                                                <small><i class="fas fa-edit text-primary"></i> Chỉnh sửa</small>
                                                            </label>
                                                        </div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="checkbox" 
                                                                   name="can_grade" id="grade_<?php echo $teacher['id']; ?>" 
                                                                   <?php echo $teacher['can_grade'] ? 'checked' : ''; ?>
                                                                   onchange="this.form.submit()">
                                                            <label class="form-check-label" for="grade_<?php echo $teacher['id']; ?>">
                                                                <small><i class="fas fa-check-circle text-success"></i> Chấm điểm</small>
                                                            </label>
                                                        </div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="checkbox" 
                                                                   name="can_view_stats" id="stats_<?php echo $teacher['id']; ?>" 
                                                                   <?php echo $teacher['can_view_stats'] ? 'checked' : ''; ?>
                                                                   onchange="this.form.submit()">
                                                            <label class="form-check-label" for="stats_<?php echo $teacher['id']; ?>">
                                                                <small><i class="fas fa-chart-bar text-info"></i> Thống kê</small>
                                                            </label>
                                                        </div>
                                                    </div>
                                                </form>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo htmlspecialchars($teacher['assigned_by_name']); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo date('d/m/Y H:i', strtotime($teacher['assigned_at'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php $formId = 'remove_teacher_form_' . $teacher['id']; ?>
                                                <form method="POST" style="display: inline;" id="<?php echo $formId; ?>">
                                                        <input type="hidden" name="action" value="remove_teacher">
                                                        <input type="hidden" name="teacher_id" value="<?php echo $teacher['id']; ?>">
                                                        <button type="button" class="btn btn-sm btn-danger" data-confirm="Bạn có chắc muốn xóa giáo viên này?" data-confirm-form="#<?php echo $formId; ?>">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <div class="alert alert-info mt-4">
                <h6><i class="fas fa-info-circle"></i> Lưu ý về quyền hạn:</h6>
                <ul class="mb-0">
                    <li><strong>Chỉnh sửa:</strong> Có thể sửa thông tin đề thi, thêm/xóa câu hỏi</li>
                    <li><strong>Chấm điểm:</strong> Có thể xem và chấm điểm bài làm của học sinh</li>
                    <li><strong>Xem thống kê:</strong> Có thể xem các báo cáo và thống kê về đề thi</li>
                    <li><strong>Người tạo:</strong> Có toàn quyền với đề thi, không thể xóa khỏi danh sách</li>
                </ul>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
