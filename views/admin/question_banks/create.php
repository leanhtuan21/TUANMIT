<?php
/**
 * Create Question Bank (Admin/Teacher)
 */
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/QuestionBank.php';

$bankModel = new QuestionBank($db);
$currentUser = getCurrentUser();

$error = '';
$success = '';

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
            $bankId = $bankModel->createBank([
                'name' => $name,
                'owner_id' => $currentUser['id'],
                'subject' => $subject,
                'is_public' => $is_public
            ]);
            if ($bankId) {
                $success = 'Tạo ngân hàng thành công';
                // redirect to view
                redirect('/views/admin/question_banks/view.php?id=' . $bankId);
            } else {
                $error = 'Không thể tạo ngân hàng';
            }
        }
    }
}

$title = 'Tạo ngân hàng câu hỏi mới';
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../_sidebar.php'; ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Tạo ngân hàng câu hỏi</h1>
            </div>

            <?php if ($error) { ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php } ?>
            <?php if ($success) { ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php } ?>

            <div class="card shadow">
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrfField(); ?>
                        <div class="mb-3">
                            <label class="form-label">Tên ngân hàng <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Môn học</label>
                            <input type="text" name="subject" class="form-control">
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="is_public" name="is_public" value="1">
                            <label class="form-check-label" for="is_public">Công khai (public)</label>
                        </div>
                        <div class="d-flex justify-content-between">
                            <a href="index.php" class="btn btn-secondary">Quay lại</a>
                            <button class="btn btn-primary">Tạo ngân hàng</button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
