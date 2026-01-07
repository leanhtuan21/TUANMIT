<?php
/**
 * Student sidebar include
 * Usage: include __DIR__ . '/_sidebar.php' from any file under views/student or views/student/exams (use relative path)
 */
?>
<nav class="col-md-2 d-md-block sidebar">
    <div class="position-sticky pt-3">
        <div class="text-center mb-4">
            <i class="fas fa-user-graduate fa-3x text-white"></i>
            <h5 class="mt-2"><?php echo htmlspecialchars($_SESSION['full_name']); ?></h5>
            <small>Học sinh</small>
        </div>

        <?php
        // Robust current path check: combine REQUEST_URI and PHP_SELF to handle different server setups
        $reqUri = $_SERVER['REQUEST_URI'] ?? '';
        $phpSelf = $_SERVER['PHP_SELF'] ?? '';
        $currentCombined = strtolower(str_replace('\\', '/', $reqUri . '|' . $phpSelf));

        function _is_active($current, $patterns) {
            foreach ((array)$patterns as $p) {
                if ($p === basename($current) || strpos($current, strtolower($p)) !== false) return true;
            }
            return false;
        }
        ?>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo _is_active($phpSelf, 'dashboard.php') ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/student/dashboard.php">
                    <i class="fas fa-home"></i> Trang chủ
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo _is_active($currentCombined, ['/student/exams', '/views/student/exams', 'exams/index.php']) ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/student/exams/index.php">
                    <i class="fas fa-book"></i> Bài thi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo _is_active($currentCombined, ['/student/history.php', '/views/student/history.php', 'history.php']) ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/student/history.php">
                    <i class="fas fa-history"></i> Lịch sử thi
                </a>
            </li>
            <li class="nav-item mt-2">
                <a class="nav-link <?php echo _is_active($currentCombined, ['/views/profile.php', 'profile.php']) ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/profile.php">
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
