<?php
/**
 * Main Entry Point
 * Trang chủ hệ thống
 */

require_once __DIR__ . '/includes/init.php';

// Redirect based on login status and role
if (isLoggedIn()) {
    $user = getCurrentUser();
    
    switch ($user['role']) {
        case 'admin':
        case 'teacher':
            redirect('/views/admin/dashboard.php');
            break;
        case 'student':
            redirect('/views/student/dashboard.php');
            break;
        default:
            redirect('/views/auth/login.php');
            exit;
    }
} else {
    redirect('/views/auth/login.php');
}
