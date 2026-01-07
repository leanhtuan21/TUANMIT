<?php
/**
 * Teacher sidebar include
 * Usage: include __DIR__ . '/_sidebar.php' from any file under views/teacher
 */
?>
<nav class="col-md-2 d-md-block sidebar">
    <div class="position-sticky pt-3">
        <div class="text-center mb-4">
            <i class="fas fa-chalkboard-teacher fa-3x text-white"></i>
            <h5 class="mt-2"><?php echo htmlspecialchars($_SESSION['full_name']); ?></h5>
            <small>Giáo viên</small>
        </div>

        <?php 
        // Normalize current path (same approach as admin sidebar) for consistent active detection
        $currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';
        $inExamsSection = strpos($currentPath, '/exams/') !== false || strpos($currentPath, '/admin/exams/') !== false;
        $isBackupsPage = basename($_SERVER['PHP_SELF'] ?? '') === 'backups.php' || strpos($currentPath, '/exams/backups.php') !== false;
        ?>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/teacher/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($inExamsSection && !$isBackupsPage) ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/exams/index.php">
                    <i class="fas fa-file-alt"></i> Đề thi của tôi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo strpos($currentPath, '/submissions/') !== false ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/submissions/index.php">
                    <i class="fas fa-clipboard-check"></i> Bài làm
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $isBackupsPage ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/exams/backups.php">
                    <i class="fas fa-hdd"></i> Quản lý backup đề thi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo strpos($currentPath, '/question_banks/') !== false ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/question_banks/index.php">
                    <i class="fas fa-book"></i> Ngân hàng câu hỏi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'statistics.php' ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/teacher/statistics.php">
                    <i class="fas fa-chart-bar"></i> Thống kê
                </a>
            </li>
            <li class="nav-item mt-2">
                <a class="nav-link <?php echo (strpos($currentUri, '/views/profile.php') !== false || basename($_SERVER['PHP_SELF']) == 'profile.php') ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/profile.php">
                    <i class="fas fa-user-cog"></i> Tài khoản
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
