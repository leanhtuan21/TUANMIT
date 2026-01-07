<?php
/**
 * Register Page
 */

require_once __DIR__ . '/../../includes/init.php';

// If already logged in, redirect
if (isLoggedIn()) {
    redirect('/index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        $error = 'Token không hợp lệ';
    } else {
        $username = sanitize($_POST['username']);
        $email = sanitize($_POST['email']);
        $full_name = sanitize($_POST['full_name']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validation
        if (empty($username) || empty($email) || empty($full_name) || empty($password)) {
            $error = 'Vui lòng điền đầy đủ thông tin';
        } elseif (strlen($username) < 3) {
            $error = 'Tên đăng nhập phải có ít nhất 3 ký tự';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email không hợp lệ';
        } elseif (strlen($password) < 6) {
            $error = 'Mật khẩu phải có ít nhất 6 ký tự';
        } elseif ($password !== $confirm_password) {
            $error = 'Mật khẩu xác nhận không khớp';
        } else {
            require_once __DIR__ . '/../../models/User.php';
            $userModel = new User($db);
            
            // Check if username/email exists
            if ($userModel->usernameExists($username)) {
                $error = 'Tên đăng nhập đã tồn tại';
            } elseif ($userModel->emailExists($email)) {
                $error = 'Email đã được sử dụng';
            } else {
                // Create user
                $userId = $userModel->create([
                    'username' => $username,
                    'email' => $email,
                    'password' => $password,
                    'full_name' => $full_name,
                    'role' => 'student'
                ]);
                
                if ($userId) {
                    $success = 'Đăng ký thành công! Bạn có thể đăng nhập ngay.';
                    // Clear form
                    $username = $email = $full_name = '';
                } else {
                    $error = 'Không thể tạo tài khoản. Vui lòng thử lại.';
                }
            }
        }
    }
}

$title = 'Đăng ký';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid vh-100">
    <div class="row h-100">
        <div class="col-md-6 d-none d-md-flex align-items-center justify-content-center bg-primary text-white">
            <div class="text-center">
                <i class="fas fa-user-plus fa-5x mb-4"></i>
                <h1 class="display-4 mb-3">Tham gia ngay!</h1>
                <p class="lead">Tạo tài khoản để bắt đầu làm bài thi</p>
            </div>
        </div>
        
        <div class="col-md-6 d-flex align-items-center justify-content-center">
            <div class="login-form" style="max-width: 500px; width: 100%;">
                <h2 class="text-center mb-4">
                    <i class="fas fa-user-plus"></i> Đăng Ký
                </h2>
                
                <?php if ($error) { ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php } ?>
                
                <?php if ($success) { ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php } ?>
                
                <form method="POST" action="">
                    <?php echo csrfField(); ?>
                    
                    <div class="mb-3">
                        <label for="full_name" class="form-label">
                            <i class="fas fa-user"></i> Họ và tên
                        </label>
                        <input type="text" class="form-control" id="full_name" name="full_name" 
                               value="<?php echo htmlspecialchars($full_name ?? ''); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="username" class="form-label">
                            <i class="fas fa-user-circle"></i> Tên đăng nhập
                        </label>
                        <input type="text" class="form-control" id="username" name="username" 
                               value="<?php echo htmlspecialchars($username ?? ''); ?>" required minlength="3">
                        <small class="text-muted">Tối thiểu 3 ký tự</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">
                            <i class="fas fa-envelope"></i> Email
                        </label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?php echo htmlspecialchars($email ?? ''); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock"></i> Mật khẩu
                        </label>
                        <input type="password" class="form-control" id="password" name="password" required minlength="6">
                        <small class="text-muted">Tối thiểu 6 ký tự</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">
                            <i class="fas fa-lock"></i> Xác nhận mật khẩu
                        </label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 mb-3">
                        <i class="fas fa-user-plus"></i> Đăng Ký
                    </button>
                    
                    <div class="text-center">
                        <p class="mb-0">
                            Đã có tài khoản? 
                            <a href="login.php">Đăng nhập ngay</a>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
