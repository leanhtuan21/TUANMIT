<?php
/**
 * Logout
 */

require_once __DIR__ . '/../../includes/init.php';

// Log activity
if (isLoggedIn()) {
    logActivity('User logged out', ['user_id' => $_SESSION['user_id']]);
}

// Destroy session
session_unset();
session_destroy();

// Redirect to login
redirect('/views/auth/login.php');
