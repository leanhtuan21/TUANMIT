<!-- Admin/Teacher Sidebar -->
<?php 
$isTeacher = isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
$isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';

// Normalize current script path for robust checks across environments (same logic as teacher sidebar)
$currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
$inExamsSection = strpos($currentPath, '/exams/') !== false || strpos($currentPath, '/admin/exams/') !== false;
// Use basename to reliably detect backups.php (avoids partial-match issues)
$isBackupsPage = basename($_SERVER['PHP_SELF'] ?? '') === 'backups.php' || strpos($currentPath, '/exams/backups.php') !== false;
// other helpers
$inSubmissionsSection = strpos($currentPath, '/submissions/') !== false;
$inUsersSection = strpos($currentPath, '/users/') !== false;
$isProfilePage = (strpos($currentPath, '/profile.php') !== false || basename($_SERVER['PHP_SELF']) == 'profile.php');
?>
<nav class="col-md-2 d-md-block sidebar">
    <div class="position-sticky pt-3">
        <div class="text-center mb-4">
            <?php if ($isTeacher) { ?>
                <i class="fas fa-chalkboard-teacher fa-3x text-white"></i>
            <?php } else { ?>
                <i class="fas fa-user-shield fa-3x text-white"></i>
            <?php } ?>
            <h5 class="mt-2"><?php echo htmlspecialchars($_SESSION['full_name']); ?></h5>
            <small><?php echo $isTeacher ? 'Giáo viên' : 'Administrator'; ?></small>
        </div>
        
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($inExamsSection && !$isBackupsPage) ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/exams/index.php">
                    <i class="fas fa-file-alt"></i> Quản lý đề thi
                </a>
            </li>
            <?php if ($isAdmin || $isTeacher) { ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $isBackupsPage ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/exams/backups.php">
                    <i class="fas fa-hdd"></i> Quản lý backup đề thi
                </a>
            </li>
            <?php } ?>
            <li class="nav-item">
                <a class="nav-link <?php echo strpos($currentPath, '/question_banks/') !== false ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/question_banks/index.php">
                    <i class="fas fa-book"></i> Ngân hàng câu hỏi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $inSubmissionsSection ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/submissions/index.php">
                    <i class="fas fa-clipboard-check"></i> Bài làm
                </a>
            </li>
            <?php if ($isAdmin) { ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $inUsersSection ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/users/index.php">
                    <i class="fas fa-users"></i> Người dùng
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo strpos($currentPath, '/logs/') !== false ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/logs/index.php">
                    <i class="fas fa-file-alt"></i> Nhật ký hoạt động
                </a>
            </li>
            <?php } ?>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'statistics.php' ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/admin/statistics.php">
                    <i class="fas fa-chart-bar"></i> Thống kê
                </a>
            </li>
            <li class="nav-item mt-2">
                <a class="nav-link <?php echo $isProfilePage ? 'active' : ''; ?>" href="<?php echo APP_URL; ?>/views/profile.php">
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
