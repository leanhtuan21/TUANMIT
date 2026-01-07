<?php
/**
 * Global sidebar dispatcher
 * Includes a role-specific sidebar if present (views/admin/_sidebar.php, views/teacher/_sidebar.php, views/student/_sidebar.php)
 */
if (session_status() == PHP_SESSION_NONE) {
    @session_start();
}

$role = $_SESSION['role'] ?? '';
$role = in_array($role, ['admin','teacher','student']) ? $role : 'student';
$roleSidebar = __DIR__ . '/' . $role . '/_sidebar.php';

if (is_file($roleSidebar)) {
    include $roleSidebar;
    return;
}

// Fallback minimal sidebar (should rarely be used)
?>
<nav class="col-md-2 d-md-block sidebar">
    <div class="position-sticky pt-3">
        <div class="text-center mb-4">
            <i class="fas fa-user fa-3x text-white"></i>
            <h5 class="mt-2"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Người dùng'); ?></h5>
            <small><?php echo htmlspecialchars(ucfirst($role)); ?></small>
        </div>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/<?php echo $role; ?>/dashboard.php">
                    <i class="fas fa-home"></i> Trang chủ
                </a>
            </li>
            <li class="nav-item mt-2">
                <a class="nav-link" href="<?php echo APP_URL; ?>/views/profile.php">
                    <i class="fas fa-user"></i> Tài khoản
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?php echo APP_URL; ?>/views/auth/logout.php">
                    <i class="fas fa-sign-out-alt"></i> Đăng xuất
                </a>
            </li>
        </ul>
    </div>
</nav>
