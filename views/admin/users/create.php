<?php
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole('admin');

require_once __DIR__ . '/../../../models/User.php';
$userModel = new User($db);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $full_name = sanitize($_POST['full_name'] ?? '');
        $role = sanitize($_POST['role'] ?? 'student');
        $status = sanitize($_POST['status'] ?? 'active');
        $password = $_POST['password'] ?? '';

        // Validate
        if ($username === '' || $email === '' || $full_name === '' || $password === '') {
            $error = 'Vui lòng điền đầy đủ thông tin bắt buộc';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email không hợp lệ';
        } elseif ($userModel->usernameExists($username)) {
            $error = 'Tên đăng nhập đã tồn tại';
        } elseif ($userModel->emailExists($email)) {
            $error = 'Email đã tồn tại';
        } else {
            $data = compact('username','email','full_name','role','status','password');
            $createdId = $userModel->create($data);
            if ($createdId) {
                setFlash('success', 'Thêm người dùng thành công');
                redirect('/views/admin/users/index.php');
            } else {
                $error = 'Không thể thêm người dùng. Vui lòng thử lại.';
            }
        }
    }
}

$title = 'Thêm người dùng';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
  <div class="row">
  <?php include __DIR__ . '/../../_sidebar.php'; ?>
    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
      <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2"><i class="fas fa-user-plus"></i> Thêm người dùng</h1>
        <div>
          <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Quay lại</a>
        </div>
      </div>

      <?php if ($error) { ?>
        <div class="alert alert-danger alert-dismissible fade show">
          <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php } ?>

      <div class="card shadow">
        <div class="card-body">
          <form method="POST">
            <?php echo csrfField(); ?>
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label">Tên đăng nhập <span class="text-danger">*</span></label>
                <input type="text" name="username" class="form-control" required minlength="3" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
              </div>
              <div class="col-md-4">
                <label class="form-label">Email <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
              </div>
              <div class="col-md-4">
                <label class="form-label">Họ tên <span class="text-danger">*</span></label>
                <input type="text" name="full_name" class="form-control" required value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
              </div>

              <div class="col-md-4">
                <label class="form-label">Mật khẩu <span class="text-danger">*</span></label>
                <input type="password" name="password" class="form-control" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">Vai trò</label>
                <select name="role" class="form-select">
                  <option value="student" <?php echo (($_POST['role'] ?? '')==='student')?'selected':''; ?>>Học sinh</option>
                  <option value="teacher" <?php echo (($_POST['role'] ?? '')==='teacher')?'selected':''; ?>>Giáo viên</option>
                  <option value="admin" <?php echo (($_POST['role'] ?? '')==='admin')?'selected':''; ?>>Admin</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label">Trạng thái</label>
                <select name="status" class="form-select">
                  <option value="active" <?php echo (($_POST['status'] ?? 'active')==='active')?'selected':''; ?>>Hoạt động</option>
                  <option value="inactive" <?php echo (($_POST['status'] ?? '')==='inactive')?'selected':''; ?>>Vô hiệu hóa</option>
                </select>
              </div>
            </div>

            <div class="mt-4">
              <button class="btn btn-primary" type="submit"><i class="fas fa-save"></i> Lưu</button>
              <a class="btn btn-secondary" href="index.php">Hủy</a>
            </div>
          </form>
        </div>
      </div>
    </main>
  </div>
  
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
