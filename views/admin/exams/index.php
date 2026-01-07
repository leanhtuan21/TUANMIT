<?php
/**
 * Exam List - Admin
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
$examModel = new Exam($db);

$isTeacher = $_SESSION['role'] === 'teacher';
$userId = $_SESSION['user_id'];

// Handle delete
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $examId = $_GET['id'];
    
    // Check ownership if teacher
    if ($isTeacher) {
        $exam = $examModel->findById($examId);
        if (!$exam || $exam['created_by'] != $userId) {
            setFlash('error', 'Bạn không có quyền xóa đề thi này');
            redirect('/views/admin/exams/index.php');
        }
    }
    
    if ($examModel->delete($examId)) {
        setFlash('success', 'Xóa đề thi thành công');
    } else {
        setFlash('error', 'Không thể xóa đề thi');
    }
    redirect('/views/admin/exams/index.php');
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$status = $_GET['status'] ?? null;

// Get exams based on role
if ($isTeacher) {
    $exams = $examModel->getByTeacher($userId, $status, $limit, $offset);
    $totalExams = count($examModel->getByTeacher($userId, $status));
} else {
    $exams = $examModel->getAll($status, $limit, $offset);
    $totalExams = $examModel->count($status);
}

$pagination = paginate($totalExams, $page, $limit);

$title = 'Quản lý đề thi';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-file-alt"></i> Quản lý đề thi</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="create.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Tạo đề thi mới
                    </a>
                </div>
            </div>
            
            <!-- Filter -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <div class="btn-group" role="group">
                        <a href="index.php" class="btn btn-outline-primary <?php echo !$status ? 'active' : ''; ?>">
                            Tất cả (<?php echo $isTeacher ? count($examModel->getByTeacher($userId)) : $examModel->count(); ?>)
                        </a>
                        <a href="?status=draft" class="btn btn-outline-secondary <?php echo $status === 'draft' ? 'active' : ''; ?>">
                            Nháp (<?php echo $isTeacher ? count($examModel->getByTeacher($userId, 'draft')) : $examModel->count('draft'); ?>)
                        </a>
                        <a href="?status=published" class="btn btn-outline-success <?php echo $status === 'published' ? 'active' : ''; ?>">
                            Đã công bố (<?php echo $isTeacher ? count($examModel->getByTeacher($userId, 'published')) : $examModel->count('published'); ?>)
                        </a>
                        <a href="?status=archived" class="btn btn-outline-dark <?php echo $status === 'archived' ? 'active' : ''; ?>">
                            Lưu trữ (<?php echo $isTeacher ? count($examModel->getByTeacher($userId, 'archived')) : $examModel->count('archived'); ?>)
                        </a>
                    </div>
                </div>
                <div class="col-md-6">
                    <form method="GET" class="d-flex" onsubmit="return false;">
                        <input type="text" name="search" class="form-control me-2" placeholder="Tìm kiếm đề thi..." value="<?php echo $_GET['search'] ?? ''; ?>" data-client-search-target="#exams-table tbody" data-client-search-mode="table">
                        <button type="button" class="btn btn-outline-secondary">
                            <i class="fas fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Exam Table -->
            <div class="card shadow">
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="exams-table" class="table table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">ID</th>
                                    <th>Tiêu đề</th>
                                    <th>Số câu hỏi</th>
                                    <th>Thời gian</th>
                                    <th>Bắt đầu</th>
                                    <th>Kết thúc</th>
                                    <th>Trạng thái</th>
                                    <th style="width: 200px;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($exams)) { ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">Chưa có đề thi nào</p>
                                        <a href="create.php" class="btn btn-primary">Tạo đề thi đầu tiên</a>
                                    </td>
                                </tr>
                                <?php } else { ?>
                                <?php foreach ($exams as $exam) { ?>
                                <?php
                                    // Prepare a compact searchable string for client-side search
                                    $searchable = trim(strtolower(($exam['title'] ?? '') . ' ' . ($exam['description'] ?? '') . ' ' . ($exam['status'] ?? '')));
                                ?>
                                <tr data-search="<?php echo htmlspecialchars($searchable); ?>">
                                    <td><?php echo $exam['id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($exam['title']); ?></strong>
                                        <?php if ($exam['description']) { ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars(substr($exam['description'], 0, 50)); ?>...</small>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?php echo $exam['question_count']; ?> câu</span>
                                    </td>
                                    <td><?php echo $exam['duration_minutes']; ?> phút</td>
                                    <td><small><?php echo formatDateTime($exam['start_time'], 'd/m H:i'); ?></small></td>
                                    <td><small><?php echo formatDateTime($exam['end_time'], 'd/m H:i'); ?></small></td>
                                    <td>
                                        <?php
                                        $badges = [
                                            'draft' => 'warning',
                                            'published' => 'success',
                                            'archived' => 'secondary'
                                        ];
                                        $badgeClass = $badges[$exam['status']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?php echo $badgeClass; ?>">
                                            <?php echo ucfirst($exam['status']); ?>
                                        </span>
                                    </td>
                                    <td class="table-actions">
                                        <a href="edit.php?id=<?php echo $exam['id']; ?>" 
                                           class="btn btn-sm btn-info" title="Sửa">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="questions.php?exam_id=<?php echo $exam['id']; ?>" 
                                           class="btn btn-sm btn-primary" title="Câu hỏi">
                                            <i class="fas fa-question-circle"></i>
                                        </a>
                                        <a href="enrollments.php?exam_id=<?php echo $exam['id']; ?>" 
                                           class="btn btn-sm btn-success" title="Phân quyền học sinh">
                                            <i class="fas fa-users"></i>
                                        </a>
                                        <?php if (!$isTeacher) { // Chỉ admin mới thấy nút quản lý giáo viên ?>
                                        <a href="teachers.php?exam_id=<?php echo $exam['id']; ?>" 
                                           class="btn btn-sm btn-secondary" title="Quản lý giáo viên">
                                            <i class="fas fa-chalkboard-teacher"></i>
                                        </a>
                                        <?php } ?>
                                        <a href="../submissions/index.php?exam_id=<?php echo $exam['id']; ?>" 
                                           class="btn btn-sm btn-warning" title="Bài làm">
                                            <i class="fas fa-clipboard-list"></i>
                                        </a>
                                                    <?php
                                                        // Delete button: only show to admin or the creator (teacher who created the exam)
                                                        $canDelete = !$isTeacher || (isset($exam['created_by']) && $exam['created_by'] == $userId);
                                                        if ($canDelete) {
                                                    ?>
                                                    <a href="?action=delete&id=<?php echo $exam['id']; ?>" 
                                                       class="btn btn-sm btn-danger" title="Xóa"
                                                       data-confirm="Bạn có chắc muốn xóa đề thi này?">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                    <?php } ?>
                                    </td>
                                </tr>
                                <?php } ?>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($pagination['total_pages'] > 1) { ?>
                    <nav>
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?php echo !$pagination['has_prev'] ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $status ? '&status=' . $status : ''; ?>">
                                    Trước
                                </a>
                            </li>
                            
                            <?php for ($i = 1; $i <= $pagination['total_pages']; $i++) { ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?><?php echo $status ? '&status=' . $status : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                            <?php } ?>
                            
                            <li class="page-item <?php echo !$pagination['has_next'] ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $status ? '&status=' . $status : ''; ?>">
                                    Sau
                                </a>
                            </li>
                        </ul>
                    </nav>
                    <?php } ?>
                </div>
            </div>
        </main>
    </div>
</div>

<?php
// Ensure client-side search is initialized for this page in case auto-init missed it
$extra_js = "<script>document.addEventListener('DOMContentLoaded', function(){ try{ var inp = document.querySelector('input[name=\'search\']'); if(inp && typeof initClientSideSearch === 'function'){ initClientSideSearch(inp); console.debug('explicit initClientSideSearch called for exams index'); } }catch(e){ console.error('explicit initClientSideSearch failed', e); } });</script>";
?>
<?php include __DIR__ . '/../../layouts/footer.php'; ?>
