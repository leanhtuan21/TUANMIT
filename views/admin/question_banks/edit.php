<?php
/**
 * Edit Question Bank (Admin/Owner)
 */
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/QuestionBank.php';

$bankModel = new QuestionBank($db);
$currentUser = getCurrentUser();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    setFlash('error', 'Ngân hàng không hợp lệ');
    redirect('/views/admin/question_banks/index.php');
}

$stmt = $db->prepare('SELECT * FROM question_banks WHERE id = :id');
$stmt->execute([':id' => $id]);
$bank = $stmt->fetch();
if (!$bank) {
    setFlash('error', 'Ngân hàng không tồn tại');
    redirect('/views/admin/question_banks/index.php');
}

// Permission: only owner or admin can edit
if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
    setFlash('error', 'Bạn không có quyền sửa ngân hàng này');
    redirect('/views/admin/question_banks/index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $name = trim($_POST['name'] ?? '');
        $subject = trim($_POST['subject'] ?? null);
        $is_public = !empty($_POST['is_public']) ? 1 : 0;

        if ($name === '') {
            $error = 'Vui lòng nhập tên ngân hàng';
        } else {
            if ($bankModel->updateBank($id, ['name' => $name, 'subject' => $subject, 'is_public' => $is_public])) {
                setFlash('success', 'Cập nhật thành công');
                redirect('/views/admin/question_banks/view.php?id=' . $id);
            } else {
                $error = 'Không thể cập nhật ngân hàng';
            }
        }
    }
}

$title = 'Sửa ngân hàng: ' . htmlspecialchars($bank['name']);
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../_sidebar.php'; ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Sửa ngân hàng câu hỏi</h1>
            </div>

            <?php if ($error) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php } ?>

            <div class="card shadow">
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrfField(); ?>
                        <div class="mb-3">
                            <label class="form-label">Tên ngân hàng <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required value="<?php echo htmlspecialchars($bank['name']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Môn học</label>
                            <input type="text" name="subject" class="form-control" value="<?php echo htmlspecialchars($bank['subject']); ?>">
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="is_public" name="is_public" value="1" <?php echo $bank['is_public'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="is_public">Công khai (public)</label>
                        </div>
                        <div class="d-flex justify-content-between">
                            <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary">Quay lại</a>
                            <button class="btn btn-primary">Lưu thay đổi</button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
