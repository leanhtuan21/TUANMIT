<?php
/**
 * Helper Functions
 * Các hàm hỗ trợ chung
 */

/**
 * Sanitize input data
 */
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Redirect to a specific page
 */
function redirect($url) {
    header("Location: " . APP_URL . "/" . ltrim($url, '/'));
    exit();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get current user data
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'full_name' => $_SESSION['full_name'] ?? '',
        'role' => $_SESSION['role'] ?? 'student',
        'email' => $_SESSION['email'] ?? ''
    ];
}

/**
 * Check if user has specific role
 */
function hasRole($role) {
    if (!isLoggedIn()) {
        return false;
    }
    // Support single role string or array of roles
    if (is_array($role)) {
        return in_array($_SESSION['role'], $role, true);
    }
    return $_SESSION['role'] === $role;
}

/**
 * Require login
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        redirect('/views/auth/login.php');
    }
}

/**
 * Require specific role
 */
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        redirect('/index.php?error=unauthorized');
    }
}

/**
 * Flash message
 */
function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type, // success, error, warning, info
        'message' => $message
    ];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Format date time
 */
function formatDateTime($datetime, $format = 'd/m/Y H:i') {
    if (empty($datetime)) return '';
    return date($format, strtotime($datetime));
}

/**
 * Calculate time difference in minutes
 */
function getTimeDifferenceInMinutes($start, $end) {
    $start_time = strtotime($start);
    $end_time = strtotime($end);
    return round(($end_time - $start_time) / 60);
}

/**
 * Generate random string
 */
function generateRandomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

/**
 * Upload image file
 */
function uploadImage($file, $folder = 'questions') {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Không có file được upload', 'error' => 'Không có file được upload'];
    }
    
    // Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'message' => 'File quá lớn. Kích thước tối đa: 5MB', 'error' => 'File quá lớn'];
    }
    
    // Check file type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime, ALLOWED_IMAGE_TYPES)) {
        return ['success' => false, 'message' => 'Định dạng file không hợp lệ', 'error' => 'Định dạng file không hợp lệ'];
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '_' . time() . '.' . $extension;
    $upload_dir = UPLOAD_PATH . '/' . $folder;
    
    // Create directory if not exists
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $target_path = $upload_dir . '/' . $filename;
    
    // Prefer move_uploaded_file for security, but if it fails try a copy+unlink fallback
    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        error_log('uploadImage: moved file to ' . $target_path . ' (original tmp: ' . ($file['tmp_name'] ?? '') . ')');
        return [
            'success' => true,
            'filename' => $filename,
            'path' => $folder . '/' . $filename,
            'url' => UPLOAD_URL . '/' . $folder . '/' . $filename
        ];
    }

    // Fallback: try copy then unlink
    $copySucceeded = false;
    if (is_readable($file['tmp_name'])) {
        $copySucceeded = @copy($file['tmp_name'], $target_path);
        if ($copySucceeded) {
            // try to remove the tmp file
            @unlink($file['tmp_name']);
            error_log('uploadImage: copied file to ' . $target_path . ' via fallback copy (original tmp: ' . ($file['tmp_name'] ?? '') . ')');
            return [
                'success' => true,
                'filename' => $filename,
                'path' => $folder . '/' . $filename,
                'url' => UPLOAD_URL . '/' . $folder . '/' . $filename,
                'fallback' => true
            ];
        }
    }

    // Log detailed failure for debugging
    $fileInfo = var_export([
        'tmp_name' => $file['tmp_name'] ?? null,
        'name' => $file['name'] ?? null,
        'size' => $file['size'] ?? null,
        'error' => $file['error'] ?? null,
        'target' => $target_path,
        'upload_dir_exists' => file_exists($upload_dir),
        'upload_dir_writable' => is_writable($upload_dir)
    ], true);
    error_log('uploadImage: failed to move or copy uploaded file. Details: ' . $fileInfo);

    return ['success' => false, 'message' => 'Lỗi khi upload file', 'error' => 'Lỗi khi upload file'];
}

/**
 * Delete file
 */
function deleteFile($path) {
    $full_path = UPLOAD_PATH . '/' . $path;
    if (file_exists($full_path)) {
        return unlink($full_path);
    }
    return false;
}

/**
 * Shuffle array with seed (consistent shuffle for same user)
 */
function shuffleWithSeed(&$array, $seed) {
    mt_srand($seed);
    $count = count($array);
    for ($i = $count - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        $temp = $array[$i];
        $array[$i] = $array[$j];
        $array[$j] = $temp;
    }
    mt_srand(); // Reset seed
}

/**
 * Log activity
 */
function logActivity($message, $data = []) {
    $log_file = ROOT_PATH . '/logs/activity_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);
    
    if (!file_exists($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    // enrich with current session user info if available
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'user_id' => $_SESSION['user_id'] ?? 'guest',
        'username' => $_SESSION['username'] ?? null,
        'full_name' => $_SESSION['full_name'] ?? null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'message' => $message,
        'data' => $data
    ];
    
    file_put_contents($log_file, json_encode($log_entry) . PHP_EOL, FILE_APPEND);
}

/**
 * Get client IP
 */
function getClientIP() {
    $ip = '';
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    return $ip;
}

/**
 * Mask email for non-admin viewers (e.g., show 'x***@domain.com')
 */
function mask_email($email) {
    if (empty($email)) return '';
    if (strpos($email, '@') === false) {
        return substr($email,0,1) . '***';
    }
    list($local, $domain) = explode('@', $email, 2);
    $visible = strlen($local) > 0 ? substr($local, 0, 1) : '';
    return $visible . '***@' . $domain;
}

/**
 * Mask full name (optional) - returns first name initial + '***' + last name if available
 */
function mask_name($fullName) {
    if (empty($fullName)) return '';
    $parts = explode(' ', trim($fullName));
    if (count($parts) === 1) {
        return substr($parts[0],0,1) . '***';
    }
    $first = substr($parts[0],0,1);
    $last = end($parts);
    return $first . '*** ' . $last;
}

/**
 * Check if exam is active
 */
function isExamActive($start_time, $end_time) {
    $now = time();
    $start = strtotime($start_time);
    $end = strtotime($end_time);
    return ($now >= $start && $now <= $end);
}

/**
 * Pagination helper
 */
function paginate($total_items, $current_page, $items_per_page = ITEMS_PER_PAGE) {
    $total_pages = ceil($total_items / $items_per_page);
    $current_page = max(1, min($current_page, $total_pages));
    $offset = ($current_page - 1) * $items_per_page;
    
    return [
        'total_items' => $total_items,
        'total_pages' => $total_pages,
        'current_page' => $current_page,
        'items_per_page' => $items_per_page,
        'offset' => $offset,
        'has_prev' => $current_page > 1,
        'has_next' => $current_page < $total_pages
    ];
}
