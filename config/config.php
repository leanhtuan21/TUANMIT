<?php
/**
 * Configuration File
 * Cấu hình hệ thống
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'webtracnghiem');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Application Configuration
define('APP_NAME', 'Hệ Thống Trắc Nghiệm');
define('APP_URL', 'http://localhost:8080/WebTracNghiem');
define('APP_VERSION', '1.0.0');

// Path Configuration
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('UPLOAD_URL', APP_URL . '/uploads');

// Session Configuration
define('SESSION_LIFETIME', 7200); // 2 hours in seconds
define('SESSION_NAME', 'WEBTRACNGHIEM_SESSION');

// Security Configuration
define('HASH_ALGO', PASSWORD_BCRYPT);
define('HASH_COST', 10);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_TIMEOUT', 900); // 15 minutes

// Exam Security Settings
define('MAX_VIOLATIONS', 3); // Số lần vi phạm tối đa
define('AUTO_SAVE_INTERVAL', 30); // Auto save every 30 seconds
define('WARNING_TIME', 300); // Cảnh báo khi còn 5 phút

// Upload Configuration
define('MAX_FILE_SIZE', 5242880); // 5MB in bytes
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp']);

// Pagination
define('ITEMS_PER_PAGE', 20);

// Timezone
date_default_timezone_set('Asia/Ho_Chi_Minh');

// Error Reporting (Development)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// For Production, use:
// ini_set('display_errors', 0);
// error_reporting(0);
