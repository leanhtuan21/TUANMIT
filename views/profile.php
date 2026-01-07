<?php
/**
 * Generic Profile Page (for admin / teacher / student)
 */

require_once __DIR__ . '/../includes/init.php';
requireLogin();

require_once __DIR__ . '/../models/User.php';
$userModel = new User($db);
$user = $userModel->findById($_SESSION['user_id']);

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [];
    if (isset($_POST['full_name'])) $data['full_name'] = trim($_POST['full_name']);
    if (isset($_POST['email'])) $data['email'] = trim($_POST['email']);

    if (!empty($_POST['new_password'])) {
        if (strlen($_POST['new_password']) < 6) {
            $error = 'Mật khẩu phải ít nhất 6 ký tự';
        } elseif ($_POST['new_password'] !== ($_POST['confirm_password'] ?? '')) {
            $error = 'Xác nhận mật khẩu không khớp';
        } else {
            $data['password'] = $_POST['new_password'];
        }
    }

    if (!$error) {
        if ($userModel->update($user['id'], $data)) {
            $success = 'Cập nhật tài khoản thành công';
            $_SESSION['full_name'] = $data['full_name'] ?? $_SESSION['full_name'];
            $user = $userModel->findById($user['id']);
        } else {
            $error = 'Không thể cập nhật tài khoản';
        }
    }
}

$roleLabel = isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : 'User';
$backLink = '/views/dashboard.php';
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') $backLink = '/views/student/dashboard.php';
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') $backLink = '/views/admin/dashboard.php';
if (isset($_SESSION['role']) && $_SESSION['role'] === 'teacher') $backLink = '/views/admin/dashboard.php';

$title = 'Tài khoản';
include __DIR__ . '/layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/_sidebar.php'; ?>

        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="container mt-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3><i class="fas fa-user"></i> Tài khoản</h3>
                    <a href="<?php echo APP_URL . $backLink; ?>" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Trang chủ</a>
                </div>

    <?php if ($success) { ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php } ?>
    <?php if ($error) { ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php } ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Họ và tên</label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tên đăng nhập</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" disabled>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Vai trò</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($roleLabel); ?>" disabled>
                    </div>
                </div>

                <hr>
                <h5 class="mb-3">Đổi mật khẩu</h5>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Mật khẩu mới</label>
                        <input type="password" name="new_password" class="form-control" placeholder="Ít nhất 6 ký tự">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Xác nhận mật khẩu</label>
                        <input type="password" name="confirm_password" class="form-control" placeholder="Nhập lại mật khẩu mới">
                    </div>
                </div>

                <div class="text-end">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/layouts/footer.php'; ?>
