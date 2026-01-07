-- =============================================
-- HỆ THỐNG KIỂM TRA TRẮC NGHIỆM
-- Database Schema
-- =============================================

DROP DATABASE IF EXISTS webtracnghiem;
CREATE DATABASE webtracnghiem CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE webtracnghiem;

-- =============================================
-- Bảng người dùng
-- =============================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'teacher', 'student') DEFAULT 'student',
    status ENUM('active', 'inactive', 'banned') DEFAULT 'active',
    avatar VARCHAR(255) DEFAULT NULL,
    last_login DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng đề thi
-- =============================================
CREATE TABLE exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    duration_minutes INT NOT NULL DEFAULT 60,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    pass_score DECIMAL(5,2) DEFAULT 50.00,
    total_questions INT DEFAULT 0,
    question_limit INT DEFAULT NULL,
    shuffle_questions BOOLEAN DEFAULT TRUE,
    shuffle_answers BOOLEAN DEFAULT TRUE,
    show_results BOOLEAN DEFAULT TRUE,
    allow_review BOOLEAN DEFAULT FALSE,
    max_attempts INT DEFAULT 1,
    require_fullscreen BOOLEAN DEFAULT TRUE,
    enable_camera BOOLEAN DEFAULT FALSE,
    max_violations INT DEFAULT 3,
    status ENUM('draft', 'published', 'archived') DEFAULT 'draft',
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_status (status),
    INDEX idx_start_time (start_time),
    INDEX idx_end_time (end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng câu hỏi
-- =============================================
CREATE TABLE questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    question_type ENUM('radio', 'checkbox', 'input', 'essay') NOT NULL,
    question_text TEXT NOT NULL,
    question_image VARCHAR(255) DEFAULT NULL,
    points DECIMAL(5,2) DEFAULT 1.00,
    difficulty ENUM('easy', 'medium', 'hard') DEFAULT 'medium',
    explanation TEXT DEFAULT NULL,
    order_index INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    INDEX idx_exam_id (exam_id),
    INDEX idx_type (question_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng đáp án
-- =============================================
CREATE TABLE answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question_id INT NOT NULL,
    answer_text TEXT NOT NULL,
    answer_image VARCHAR(255) DEFAULT NULL,
    is_correct BOOLEAN DEFAULT FALSE,
    order_index INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    INDEX idx_question_id (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng bài làm
-- =============================================
CREATE TABLE submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    exam_id INT NOT NULL,
    start_time DATETIME NOT NULL,
    submit_time DATETIME DEFAULT NULL,
    score DECIMAL(5,2) DEFAULT 0.00,
    total_points DECIMAL(5,2) DEFAULT 0.00,
    time_taken INT DEFAULT 0, -- Seconds
    status ENUM('in_progress', 'submitted', 'graded', 'expired') DEFAULT 'in_progress',
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    violations_count INT DEFAULT 0,
    is_suspicious BOOLEAN DEFAULT FALSE,
    session_id VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    INDEX idx_user_exam (user_id, exam_id),
    INDEX idx_status (status),
    INDEX idx_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng câu trả lời của học sinh
-- =============================================
CREATE TABLE user_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    submission_id INT NOT NULL,
    question_id INT NOT NULL,
    answer_ids TEXT DEFAULT NULL, -- JSON array for checkbox
    answer_text TEXT DEFAULT NULL, -- For input/essay questions
    is_correct BOOLEAN DEFAULT FALSE,
    points_earned DECIMAL(5,2) DEFAULT 0.00,
    time_spent INT DEFAULT 0, -- Seconds on this question
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    INDEX idx_submission (submission_id),
    INDEX idx_question (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng log giám sát
-- =============================================
CREATE TABLE monitoring_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    submission_id INT NOT NULL,
    event_type ENUM(
        'tab_switch', 'copy_attempt', 'paste_attempt', 
        'right_click', 'devtools_open', 'fullscreen_exit',
        'suspicious_time', 'camera_blocked', 'multiple_tabs',
        'keyboard_shortcut', 'window_blur', 'other'
    ) NOT NULL,
    event_data JSON DEFAULT NULL,
    severity ENUM('low', 'medium', 'high', 'critical') DEFAULT 'low',
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
    INDEX idx_submission (submission_id),
    INDEX idx_event_type (event_type),
    INDEX idx_severity (severity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng phân quyền giáo viên cho đề thi
-- =============================================
CREATE TABLE exam_teachers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    teacher_id INT NOT NULL,
    assigned_by INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    can_edit BOOLEAN DEFAULT TRUE,
    can_grade BOOLEAN DEFAULT TRUE,
    can_view_stats BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_exam_teacher (exam_id, teacher_id),
    INDEX idx_exam (exam_id),
    INDEX idx_teacher (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng phân quyền học sinh vào bài thi
-- =============================================
CREATE TABLE exam_enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    user_id INT NOT NULL,
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    attempts_used INT DEFAULT 0,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_enrollment (exam_id, user_id),
    INDEX idx_exam (exam_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Bảng lưu trữ ngân hàng câu hỏi (Question Banks)
-- =============================================
CREATE TABLE question_banks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    owner_id INT NOT NULL,
    subject VARCHAR(100) DEFAULT NULL,
    is_public BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE question_bank_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bank_id INT NOT NULL,
    question_type ENUM('radio','checkbox','input','matching','essay') NOT NULL,
    question_text TEXT NOT NULL,
    question_image VARCHAR(255) DEFAULT NULL,
    points DECIMAL(5,2) DEFAULT 1.00,
    difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
    explanation TEXT DEFAULT NULL,
    answers JSON DEFAULT NULL,
    order_index INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bank_id) REFERENCES question_banks(id) ON DELETE CASCADE,
    INDEX idx_bank (bank_id),
    INDEX idx_difficulty (difficulty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Insert dữ liệu mẫu
-- =============================================

-- Admin user (password: admin123)
INSERT INTO users (username, email, password_hash, full_name, role) VALUES
('admin', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'admin'),
('teacher1', 'teacher@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Giáo Viên Nguyễn Văn A', 'teacher'),
('student1', 'student1@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Học Sinh Trần Thị B', 'student'),
('student2', 'student2@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Học Sinh Lê Văn C', 'student');

-- Đề thi mẫu
INSERT INTO exams (title, description, duration_minutes, start_time, end_time, total_questions, created_by, status) VALUES
('Kiểm Tra Toán Học Lớp 10', 'Đề kiểm tra giữa kỳ môn Toán', 60, '2025-10-20 08:00:00', '2025-10-20 23:59:59', 10, 1, 'published'),
('Tiếng Anh - Level A2', 'Bài kiểm tra trình độ tiếng Anh', 45, '2025-10-18 08:00:00', '2025-10-25 23:59:59', 15, 1, 'published');

-- Câu hỏi mẫu cho đề thi Toán
INSERT INTO questions (exam_id, question_type, question_text, points, difficulty, order_index) VALUES
(1, 'radio', 'Kết quả của phép tính 2 + 2 là?', 1.00, 'easy', 1),
(1, 'checkbox', 'Chọn các số chẵn:', 2.00, 'easy', 2),
(1, 'input', 'Giải phương trình: x + 5 = 10. Giá trị của x là?', 2.00, 'medium', 3),
(1, 'radio', 'Đạo hàm của hàm số y = x² là?', 2.00, 'medium', 4);

-- Đáp án cho câu 1 (radio)
INSERT INTO answers (question_id, answer_text, is_correct, order_index) VALUES
(1, '3', FALSE, 1),
(1, '4', TRUE, 2),
(1, '5', FALSE, 3),
(1, '6', FALSE, 4);

-- Đáp án cho câu 2 (checkbox)
INSERT INTO answers (question_id, answer_text, is_correct, order_index) VALUES
(2, '2', TRUE, 1),
(2, '3', FALSE, 2),
(2, '4', TRUE, 3),
(2, '5', FALSE, 4),
(2, '6', TRUE, 5);

-- Câu 3 là input, không cần bảng answers (kiểm tra text)

-- Đáp án cho câu 4 (radio)
INSERT INTO answers (question_id, answer_text, is_correct, order_index) VALUES
(4, 'y\' = x', FALSE, 1),
(4, 'y\' = 2x', TRUE, 2),
(4, 'y\' = x²', FALSE, 3),
(4, 'y\' = 2', FALSE, 4);

-- Phân quyền học sinh vào bài thi
INSERT INTO exam_enrollments (exam_id, user_id) VALUES
(1, 3),
(1, 4),
(2, 3),
(2, 4);

-- =============================================
-- Views để thống kê
-- =============================================

-- View thống kê điểm theo bài thi
CREATE VIEW exam_statistics AS
SELECT 
    e.id as exam_id,
    e.title,
    COUNT(DISTINCT s.user_id) as total_students,
    AVG(s.score) as average_score,
    MAX(s.score) as highest_score,
    MIN(s.score) as lowest_score,
    COUNT(s.id) as total_submissions
FROM exams e
LEFT JOIN submissions s ON e.id = s.exam_id AND s.status = 'graded'
GROUP BY e.id, e.title;

-- View thống kê vi phạm
CREATE VIEW violation_statistics AS
SELECT 
    s.id as submission_id,
    u.full_name,
    e.title as exam_title,
    s.violations_count,
    s.is_suspicious,
    COUNT(ml.id) as total_events,
    GROUP_CONCAT(DISTINCT ml.event_type) as event_types
FROM submissions s
JOIN users u ON s.user_id = u.id
JOIN exams e ON s.exam_id = e.id
LEFT JOIN monitoring_logs ml ON s.id = ml.submission_id
WHERE s.violations_count > 0 OR s.is_suspicious = TRUE
GROUP BY s.id, u.full_name, e.title, s.violations_count, s.is_suspicious;
