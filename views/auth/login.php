<?php
/**
 * Login Page
 */

require_once __DIR__ . '/../../includes/init.php';

// If already logged in, redirect
if (isLoggedIn()) {
    redirect('/index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = 'Token không hợp lệ. Vui lòng thử lại.';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        if (empty($username) || empty($password)) {
            $error = 'Vui lòng nhập đầy đủ thông tin';
        } else {
            require_once __DIR__ . '/../../models/User.php';
            $userModel = new User($db);
            
            $user = $userModel->findByCredentials($username);
            
            if ($user && $userModel->verifyPassword($password, $user['password_hash'])) {
                // Login successful
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['email'] = $user['email'];
                
                // Update last login
                $userModel->updateLastLogin($user['id']);
                
                // Log activity
                logActivity('User logged in', ['user_id' => $user['id'], 'username' => $user['username']]);
                
                // Redirect
                $redirect_to = $_SESSION['redirect_after_login'] ?? '/index.php';
                unset($_SESSION['redirect_after_login']);
                redirect($redirect_to);
            } else {
                $error = 'Tên đăng nhập hoặc mật khẩu không chính xác';
                logActivity('Failed login attempt', ['username' => $username]);
            }
        }
    }
}

$title = 'Đăng nhập';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid vh-100">
    <div class="row h-100">
        <!-- Left side - Image/Info -->
        <div class="col-md-6 d-none d-md-flex align-items-center justify-content-center bg-primary text-white">
            <div class="text-center">
                <i class="fas fa-graduation-cap fa-5x mb-4"></i>
                <h1 class="display-4 mb-3"><?php echo APP_NAME; ?></h1>
                <p class="lead">Hệ thống kiểm tra trắc nghiệm trực tuyến</p>
                <p>Bảo mật - Chính xác - Hiệu quả</p>
            </div>
        </div>
        
        <!-- Right side - Login Form -->
        <div class="col-md-6 d-flex align-items-center justify-content-center">
            <div class="login-form" style="max-width: 400px; width: 100%;">
                <h2 class="text-center mb-4">
                    <i class="fas fa-sign-in-alt"></i> Đăng Nhập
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
                        <label for="username" class="form-label">
                            <i class="fas fa-user"></i> Tên đăng nhập hoặc Email
                        </label>
                        <input type="text" class="form-control" id="username" name="username" 
                               value="<?php echo htmlspecialchars($username ?? ''); ?>" required autofocus>
                    </div>
                    
                    <div class="mb-3">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock"></i> Mật khẩu
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="remember" name="remember">
                        <label class="form-check-label" for="remember">
                            Ghi nhớ đăng nhập
                        </label>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 mb-3">
                        <i class="fas fa-sign-in-alt"></i> Đăng Nhập
                    </button>
                    
                    <div class="text-center">
                        <p class="mb-0">
                            Chưa có tài khoản? 
                            <a href="register.php">Đăng ký ngay</a>
                        </p>
                        <p class="mt-2">
                            <a href="forgot-password.php">Quên mật khẩu?</a>
                        </p>
                    </div>
                </form>
                
                <hr class="my-4">
                
                <div class="text-center text-muted small">
                    <p class="mb-1">Tài khoản demo:</p>
                    <p class="mb-0">
                        <strong>Admin:</strong> admin / admin123<br>
                        <strong>Giáo viên:</strong> teacher1 / admin123<br>
                        <strong>Học sinh:</strong> student1 / admin123
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle password visibility
document.getElementById('togglePassword').addEventListener('click', function() {
    const password = document.getElementById('password');
    const icon = this.querySelector('i');
    
    if (password.type === 'password') {
        password.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        password.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
});
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
