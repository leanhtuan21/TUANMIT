<?php
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/QuestionBank.php';

$bankModel = new QuestionBank($db);
$currentUser = getCurrentUser();

// Handle delete via POST (safer)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['id'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token không hợp lệ');
        redirect('/views/admin/question_banks/index.php');
    }

    $id = (int)$_POST['id'];
    // check ownership or admin
    $stmt = $db->prepare('SELECT * FROM question_banks WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $bank = $stmt->fetch();
    if (!$bank) {
        setFlash('error', 'Ngân hàng không tồn tại');
        redirect('/views/admin/question_banks/index.php');
    }
    if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
        setFlash('error', 'Bạn không có quyền xóa ngân hàng này');
        redirect('/views/admin/question_banks/index.php');
    }

    // Delete item files and items first
    $stmtItems = $db->prepare('SELECT * FROM question_bank_items WHERE bank_id = :bank_id');
    $stmtItems->execute([':bank_id' => $id]);
    $items = $stmtItems->fetchAll();
    foreach ($items as $it) {
        // delete question image
        if (!empty($it['question_image'])) {
            $path = 'questions/' . $it['question_image'];
            if (deleteFile($path)) {
                logActivity('Deleted bank item question image', ['bank_id' => $id, 'item_id' => $it['id'], 'file' => $path]);
            }
        }
        // delete answer images
        $answers = $it['answers'] ? json_decode($it['answers'], true) : [];
        foreach ($answers as $a) {
            if (!empty($a['answer_image'])) {
                $path = 'answers/' . $a['answer_image'];
                if (deleteFile($path)) {
                    logActivity('Deleted bank item answer image', ['bank_id' => $id, 'item_id' => $it['id'], 'file' => $path]);
                }
            }
        }
        // remove DB row
        $bankModel->deleteItem($it['id']);
    }

    if ($bankModel->deleteBank($id)) {
        logActivity('Deleted question bank', ['bank_id' => $id, 'deleted_by' => $currentUser['id']]);
        setFlash('success', 'Đã xóa ngân hàng');
    } else {
        setFlash('error', 'Không thể xóa ngân hàng');
    }
    redirect('/views/admin/question_banks/index.php');
}

// Admins see all banks; teachers see their own + public banks
if ($currentUser['role'] === 'admin') {
    $banks = $bankModel->getAllBanks();
} else {
    $banks = $bankModel->getBanksForUser($currentUser['id'], true);
}

// Search/filter
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $banks = array_filter($banks, function($b) use ($q) {
        return (stripos($b['name'] ?? '', $q) !== false) || (stripos($b['subject'] ?? '', $q) !== false);
    });
    $banks = array_values($banks);
}

$title = 'Quản lý Ngân hàng câu hỏi';
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../../_sidebar.php'; ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Ngân hàng câu hỏi</h1>
                <p class="text-muted">Danh sách ngân hàng câu hỏi (của bạn và các ngân hàng public)</p>
            </div>

            <?php $flash = getFlash(); if ($flash) { ?>
                <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
                    <?php echo htmlspecialchars($flash['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>

            <div class="mb-3">
                <a href="create.php" class="btn btn-primary"><i class="fas fa-plus"></i> Tạo ngân hàng mới</a>
                <form method="GET" class="d-inline-block ms-3">
                    <div class="input-group">
                        <input type="text" name="q" class="form-control" placeholder="Tìm kiếm ngân hàng..." value="<?php echo htmlspecialchars($q ?? ''); ?>">
                        <button class="btn btn-outline-secondary" type="submit">Tìm</button>
                    </div>
                </form>
            </div>

            <div class="card shadow">
                <div class="card-body">
                    <?php if (empty($banks)) { ?>
                        <div class="text-center py-5 text-muted">Chưa có ngân hàng nào</div>
                    <?php } else { ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Tên</th>
                                        <th>Chủ sở hữu</th>
                                        <th>Môn</th>
                                        <th>Public</th>
                                        <th>Ngày tạo</th>
                                        <th>Hành động</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($banks as $b) { ?>
                                        <tr>
                                            <td><?php echo $b['id']; ?></td>
                                            <td><?php echo htmlspecialchars($b['name']); ?></td>
                                            <td><?php echo $b['owner_id'] == $currentUser['id'] ? 'Bạn' : 'User ' . $b['owner_id']; ?></td>
                                            <td><?php echo htmlspecialchars($b['subject']); ?></td>
                                            <td><?php echo $b['is_public'] ? 'Yes' : 'No'; ?></td>
                                            <td><?php echo $b['created_at']; ?></td>
                                            <td>
                                                <a href="view.php?id=<?php echo $b['id']; ?>" class="btn btn-sm btn-info">Xem</a>
                                                    <?php if ($currentUser['role'] === 'admin' || $b['owner_id'] == $currentUser['id']) { ?>
                                                        <a href="edit.php?id=<?php echo $b['id']; ?>" class="btn btn-sm btn-secondary">Sửa</a>
                                                        <form method="POST" class="d-inline-block delete-bank-form">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="id" value="<?php echo $b['id']; ?>">
                                                            <button class="btn btn-sm btn-danger">Xóa</button>
                                                        </form>
                                                    <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    <?php } ?>
                </div>
            </div>

        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>

<!-- Modal: Confirm Delete Bank -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Xác nhận xóa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Bạn có chắc muốn xóa ngân hàng câu hỏi này? Hành động sẽ xóa tất cả câu hỏi và các tệp hình ảnh liên quan.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="confirmDeleteBtn" class="btn btn-danger">Xóa</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let formToSubmit = null;
    const deleteModalEl = document.getElementById('confirmDeleteModal');
    const deleteModal = new bootstrap.Modal(deleteModalEl);
    document.querySelectorAll('.delete-bank-form').forEach(function(f) {
        f.addEventListener('submit', function(e) {
            e.preventDefault();
            formToSubmit = f;
            deleteModal.show();
            return false;
        });
    });

    document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
        if (formToSubmit) formToSubmit.submit();
    });
});
</script>
