<?php
/**
 * Exam Model
 * Xử lý các thao tác liên quan đến đề thi
 */

class Exam {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Create new exam
     */
    public function create($data) {
        try {
            $sql = "INSERT INTO exams (
                        title, description, duration_minutes, start_time, end_time,
                        pass_score, total_questions, question_limit, shuffle_questions, shuffle_answers, show_results,
                        allow_review, max_attempts, require_fullscreen, enable_camera,
                        max_violations, status, created_by
                    ) VALUES (
                        :title, :description, :duration_minutes, :start_time, :end_time,
                        :pass_score, :total_questions, :question_limit, :shuffle_questions, :shuffle_answers, :show_results,
                        :allow_review, :max_attempts, :require_fullscreen, :enable_camera,
                        :max_violations, :status, :created_by
                    )";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':title' => $data['title'],
                ':description' => $data['description'] ?? null,
                ':duration_minutes' => $data['duration_minutes'],
                ':start_time' => $data['start_time'],
                ':end_time' => $data['end_time'],
                ':pass_score' => $data['pass_score'] ?? 50,
                ':total_questions' => $data['total_questions'] ?? 0,
                ':question_limit' => array_key_exists('question_limit', $data) ? $data['question_limit'] : null,
                ':shuffle_questions' => $data['shuffle_questions'] ?? 1,
                ':shuffle_answers' => $data['shuffle_answers'] ?? 1,
                ':show_results' => $data['show_results'] ?? 1,
                ':allow_review' => $data['allow_review'] ?? 0,
                ':max_attempts' => $data['max_attempts'] ?? 1,
                ':require_fullscreen' => $data['require_fullscreen'] ?? 1,
                ':enable_camera' => $data['enable_camera'] ?? 0,
                ':max_violations' => $data['max_violations'] ?? 3,
                ':status' => $data['status'] ?? 'draft',
                ':created_by' => $data['created_by']
            ]);
            
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log("Exam create error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update exam
     */
    public function update($id, $data) {
        try {
            $fields = [];
            $params = [':id' => $id];
            
            $allowedFields = [
                'title', 'description', 'duration_minutes', 'start_time', 'end_time',
                'pass_score', 'shuffle_questions', 'shuffle_answers', 'show_results',
                'allow_review', 'max_attempts', 'require_fullscreen', 'enable_camera',
                'max_violations', 'status', 'question_limit'
            ];
            
            foreach ($data as $key => $value) {
                if (in_array($key, $allowedFields)) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                }
            }
            
            if (empty($fields)) {
                return false;
            }
            
            $sql = "UPDATE exams SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Exam update error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete exam
     */
    /**
     * Delete exam with optional backup of exam data and image files
     *
     * @param int $id
     * @param bool $createBackup whether to create a JSON + file backup before deletion
     * @return bool
     */
    public function delete($id, $createBackup = true) {
        try {
            // Start transaction so backup and delete are atomic-ish
            $this->db->beginTransaction();

            if ($createBackup) {
                // Gather exam data
                $stmt = $this->db->prepare("SELECT * FROM exams WHERE id = :id");
                $stmt->execute([':id' => $id]);
                $exam = $stmt->fetch();

                // Questions
                $stmt = $this->db->prepare("SELECT * FROM questions WHERE exam_id = :id");
                $stmt->execute([':id' => $id]);
                $questions = $stmt->fetchAll();

                // Answers for each question
                $answers = [];
                $answerStmt = $this->db->prepare("SELECT * FROM answers WHERE question_id = :qid");
                foreach ($questions as $q) {
                    $answerStmt->execute([':qid' => $q['id']]);
                    $answers[$q['id']] = $answerStmt->fetchAll();
                }

                // Enrollments and assigned teachers
                $stmt = $this->db->prepare("SELECT * FROM exam_enrollments WHERE exam_id = :id");
                $stmt->execute([':id' => $id]);
                $enrollments = $stmt->fetchAll();

                $stmt = $this->db->prepare("SELECT * FROM exam_teachers WHERE exam_id = :id");
                $stmt->execute([':id' => $id]);
                $teachers = $stmt->fetchAll();

                $backup = [
                    'exam' => $exam,
                    'questions' => $questions,
                    'answers' => $answers,
                    'enrollments' => $enrollments,
                    'teachers' => $teachers,
                    'exported_at' => date('c')
                ];

                // Prepare backup directory under uploads/backups
                $base = realpath(__DIR__ . '/..');
                $uploadsDir = $base . '/uploads';
                $backupRoot = $uploadsDir . '/backups';
                if (!is_dir($backupRoot)) {
                    @mkdir($backupRoot, 0755, true);
                }

                $ts = date('YmdHis');
                $backupDir = $backupRoot . "/exam_{$id}_{$ts}";
                if (!is_dir($backupDir)) {
                    @mkdir($backupDir, 0755, true);
                }

                // Save JSON backup
                $jsonFile = $backupDir . '/backup.json';
                @file_put_contents($jsonFile, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

                // Move related image files (questions and answers) into backup folder.
                $questionsImgDir = $uploadsDir . '/questions';
                $answersImgDir = $uploadsDir . '/answers';
                $destQuestionsDir = $backupDir . '/questions_files';
                $destAnswersDir = $backupDir . '/answers_files';
                @mkdir($destQuestionsDir, 0755, true);
                @mkdir($destAnswersDir, 0755, true);

                // Helper to move file reliably (rename if possible, else copy+unlink)
                $moveFile = function($src, $dst) {
                    if (!is_file($src)) return false;
                    // Try rename (fast & atomic on same filesystem)
                    if (@rename($src, $dst)) return true;
                    // Fallback to copy + unlink
                    if (@copy($src, $dst)) {
                        @unlink($src);
                        return true;
                    }
                    return false;
                };

                foreach ($questions as $q) {
                    if (!empty($q['question_image'])) {
                        $src = $questionsImgDir . '/' . $q['question_image'];
                        $dst = $destQuestionsDir . '/' . basename($q['question_image']);
                        // attempt move; if fails, continue but log
                        if (!@$moveFile($src, $dst)) {
                            error_log("Failed to move question image: $src to $dst");
                        }
                    }
                    // move answers for this question
                    foreach ($answers[$q['id']] as $a) {
                        if (!empty($a['answer_image'])) {
                            $src = $answersImgDir . '/' . $a['answer_image'];
                            $dst = $destAnswersDir . '/' . basename($a['answer_image']);
                            if (!@$moveFile($src, $dst)) {
                                error_log("Failed to move answer image: $src to $dst");
                            }
                        }
                    }
                }
            }

            // Now delete the exam row (DB cascade will remove questions/answers/etc.)
            $sql = "DELETE FROM exams WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([':id' => $id]);

            if ($result) {
                $this->db->commit();
                return true;
            } else {
                $this->db->rollBack();
                return false;
            }
        } catch (PDOException $e) {
            error_log("Exam delete error: " . $e->getMessage());
            try { $this->db->rollBack(); } catch (Exception $ex) {}
            return false;
        }
    }
    
    /**
     * Find exam by ID
     */
    public function findById($id) {
        $sql = "SELECT e.*, u.full_name as creator_name 
                FROM exams e 
                LEFT JOIN users u ON e.created_by = u.id 
                WHERE e.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }
    
    /**
     * Get all exams with pagination
     */
    public function getAll($status = null, $limit = 20, $offset = 0) {
        if ($status) {
            $sql = "SELECT e.*, u.full_name as creator_name,
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count
                    FROM exams e 
                    LEFT JOIN users u ON e.created_by = u.id 
                    WHERE e.status = :status 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        } else {
            $sql = "SELECT e.*, u.full_name as creator_name,
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count
                    FROM exams e 
                    LEFT JOIN users u ON e.created_by = u.id 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Count exams
     */
    public function count($status = null) {
        if ($status) {
            $sql = "SELECT COUNT(*) as total FROM exams WHERE status = :status";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':status' => $status]);
        } else {
            $sql = "SELECT COUNT(*) as total FROM exams";
            $stmt = $this->db->query($sql);
        }
        
        $result = $stmt->fetch();
        return $result['total'];
    }
    
    /**
     * Get available exams for student
     */
    public function getAvailableForStudent($userId) {
        $sql = "SELECT e.*, 
                (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count,
                (SELECT COUNT(*) FROM submissions WHERE exam_id = e.id AND user_id = :user_id) as attempts_used,
                CASE 
                    WHEN NOW() < e.start_time THEN 'upcoming'
                    WHEN NOW() > e.end_time THEN 'expired'
                    ELSE 'active'
                END as exam_status
                FROM exams e
                INNER JOIN exam_enrollments ee ON e.id = ee.exam_id
                WHERE ee.user_id = :user_id2 
                AND e.status = 'published'
                ORDER BY e.start_time ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':user_id2' => $userId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Check if user can take exam
     */
    public function canUserTakeExam($examId, $userId) {
        $exam = $this->findById($examId);
        if (!$exam) {
            return ['can_take' => false, 'reason' => 'Đề thi không tồn tại'];
        }
        
        // Check if exam is published
        if ($exam['status'] !== 'published') {
            return ['can_take' => false, 'reason' => 'Đề thi chưa được công bố'];
        }
        
        // Check time
        $now = time();
        if ($now < strtotime($exam['start_time'])) {
            return ['can_take' => false, 'reason' => 'Chưa đến giờ thi'];
        }
        if ($now > strtotime($exam['end_time'])) {
            return ['can_take' => false, 'reason' => 'Đã hết hạn thi'];
        }
        
        // Check enrollment
        $sql = "SELECT * FROM exam_enrollments WHERE exam_id = :exam_id AND user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId, ':user_id' => $userId]);
        $enrollment = $stmt->fetch();
        
        if (!$enrollment) {
            return ['can_take' => false, 'reason' => 'Bạn chưa được phân quyền thi'];
        }
        
        // Check attempts
        $sql = "SELECT COUNT(*) as count FROM submissions WHERE exam_id = :exam_id AND user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId, ':user_id' => $userId]);
        $result = $stmt->fetch();
        
        if ($result['count'] >= $exam['max_attempts']) {
            return ['can_take' => false, 'reason' => 'Đã hết số lần thi'];
        }
        
        // Check if there's an in-progress submission
        $sql = "SELECT * FROM submissions WHERE exam_id = :exam_id AND user_id = :user_id AND status = 'in_progress'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId, ':user_id' => $userId]);
        $inProgress = $stmt->fetch();
        
        if ($inProgress) {
            return ['can_take' => true, 'reason' => 'continue', 'submission_id' => $inProgress['id']];
        }
        
        return ['can_take' => true, 'reason' => 'start'];
    }
    
    /**
     * Enroll user to exam
     */
    public function enrollUser($examId, $userId) {
        try {
            $sql = "INSERT INTO exam_enrollments (exam_id, user_id) VALUES (:exam_id, :user_id)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':exam_id' => $examId, ':user_id' => $userId]);
        } catch (PDOException $e) {
            // Ignore duplicate entry error
            return false;
        }
    }
    
    /**
     * Get enrolled users
     */
    public function getEnrolledUsers($examId) {
        $sql = "SELECT u.*, ee.enrolled_at 
                FROM users u 
                INNER JOIN exam_enrollments ee ON u.id = ee.user_id 
                WHERE ee.exam_id = :exam_id 
                ORDER BY u.full_name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Update total questions count
     */
    public function updateQuestionCount($examId) {
        $sql = "UPDATE exams SET total_questions = (SELECT COUNT(*) FROM questions WHERE exam_id = :exam_id) WHERE id = :exam_id2";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':exam_id' => $examId, ':exam_id2' => $examId]);
    }
    
    /**
     * Get exams by creator (for teachers)
     */
    public function getByCreator($userId, $status = null, $limit = 1000, $offset = 0) {
        if ($status) {
            $sql = "SELECT e.*, 
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count,
                    (SELECT COUNT(*) FROM submissions WHERE exam_id = e.id) as submission_count
                    FROM exams e 
                    WHERE e.created_by = :user_id AND e.status = :status 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        } else {
            $sql = "SELECT e.*, 
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count,
                    (SELECT COUNT(*) FROM submissions WHERE exam_id = e.id) as submission_count
                    FROM exams e 
                    WHERE e.created_by = :user_id 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get exams by teacher (creator OR assigned)
     */
    public function getByTeacher($teacherId, $status = null, $limit = 1000, $offset = 0) {
        if ($status) {
            $sql = "SELECT DISTINCT e.*, 
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count,
                    (SELECT COUNT(*) FROM submissions WHERE exam_id = e.id) as submission_count,
                    CASE WHEN e.created_by = :user_id THEN 1 ELSE 0 END as is_creator
                    FROM exams e 
                    LEFT JOIN exam_teachers et ON e.id = et.exam_id
                    WHERE (e.created_by = :user_id2 OR et.teacher_id = :user_id3) 
                    AND e.status = :status 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':user_id', $teacherId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id2', $teacherId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id3', $teacherId, PDO::PARAM_INT);
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        } else {
            $sql = "SELECT DISTINCT e.*, 
                    (SELECT COUNT(*) FROM questions WHERE exam_id = e.id) as question_count,
                    (SELECT COUNT(*) FROM submissions WHERE exam_id = e.id) as submission_count,
                    CASE WHEN e.created_by = :user_id THEN 1 ELSE 0 END as is_creator
                    FROM exams e 
                    LEFT JOIN exam_teachers et ON e.id = et.exam_id
                    WHERE e.created_by = :user_id2 OR et.teacher_id = :user_id3 
                    ORDER BY e.created_at DESC 
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':user_id', $teacherId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id2', $teacherId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id3', $teacherId, PDO::PARAM_INT);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Assign teacher to exam
     */
    public function assignTeacher($examId, $teacherId, $assignedBy, $permissions = []) {
        try {
            $sql = "INSERT INTO exam_teachers (
                        exam_id, teacher_id, assigned_by, 
                        can_edit, can_grade, can_view_stats
                    ) VALUES (
                        :exam_id, :teacher_id, :assigned_by,
                        :can_edit, :can_grade, :can_view_stats
                    )";
            
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':exam_id' => $examId,
                ':teacher_id' => $teacherId,
                ':assigned_by' => $assignedBy,
                ':can_edit' => $permissions['can_edit'] ?? 1,
                ':can_grade' => $permissions['can_grade'] ?? 1,
                ':can_view_stats' => $permissions['can_view_stats'] ?? 1
            ]);
        } catch (PDOException $e) {
            error_log("Assign teacher error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Remove teacher from exam
     */
    public function removeTeacher($examId, $teacherId) {
        try {
            $sql = "DELETE FROM exam_teachers WHERE exam_id = :exam_id AND teacher_id = :teacher_id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':exam_id' => $examId, ':teacher_id' => $teacherId]);
        } catch (PDOException $e) {
            error_log("Remove teacher error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get assigned teachers for exam
     */
    public function getAssignedTeachers($examId) {
        $sql = "SELECT u.id, u.username, u.email, u.full_name, 
                et.assigned_at, et.can_edit, et.can_grade, et.can_view_stats,
                assigner.full_name as assigned_by_name
                FROM exam_teachers et
                INNER JOIN users u ON et.teacher_id = u.id
                LEFT JOIN users assigner ON et.assigned_by = assigner.id
                WHERE et.exam_id = :exam_id
                ORDER BY u.full_name";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Check if teacher is assigned to exam
     */
    public function isTeacherAssigned($examId, $teacherId) {
        $sql = "SELECT * FROM exam_teachers WHERE exam_id = :exam_id AND teacher_id = :teacher_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId, ':teacher_id' => $teacherId]);
        return $stmt->fetch() !== false;
    }
    
    /**
     * Check if teacher has permission on exam (creator or assigned)
     */
    public function hasTeacherPermission($examId, $teacherId, $permission = null) {
        $exam = $this->findById($examId);
        
        // Creator has all permissions
        if ($exam && $exam['created_by'] == $teacherId) {
            return true;
        }
        
        // Check assigned permissions
        $sql = "SELECT * FROM exam_teachers WHERE exam_id = :exam_id AND teacher_id = :teacher_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId, ':teacher_id' => $teacherId]);
        $assignment = $stmt->fetch();
        
        if (!$assignment) {
            return false;
        }
        
        // If no specific permission is checked, return true (teacher is assigned)
        if (!$permission) {
            return true;
        }
        
        // Check specific permission
        return !empty($assignment[$permission]);
    }
    
    /**
     * Update teacher permissions
     */
    public function updateTeacherPermissions($examId, $teacherId, $permissions) {
        try {
            $fields = [];
            $params = [':exam_id' => $examId, ':teacher_id' => $teacherId];
            
            $allowedFields = ['can_edit', 'can_grade', 'can_view_stats'];
            
            foreach ($permissions as $key => $value) {
                if (in_array($key, $allowedFields)) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value ? 1 : 0;
                }
            }
            
            if (empty($fields)) {
                return false;
            }
            
            $sql = "UPDATE exam_teachers SET " . implode(', ', $fields) . 
                   " WHERE exam_id = :exam_id AND teacher_id = :teacher_id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Update teacher permissions error: " . $e->getMessage());
            return false;
        }
    }
}
