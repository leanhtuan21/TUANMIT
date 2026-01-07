<?php
/**
 * Submission Model
 * Xử lý các thao tác liên quan đến bài làm
 */

class Submission {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Create new submission
     */
    public function create($data) {
        try {
            // Prevent creating duplicate in-progress submissions
            $userId = $data['user_id'] ?? null;
            $examId = $data['exam_id'] ?? null;
            if ($userId && $examId) {
                // If an in-progress exists, return it
                $existing = $this->findInProgress($userId, $examId);
                if ($existing) {
                    return $existing['id'];
                }

                // Quick time-window guard: if a submission was just created for same user/exam within last 5 seconds,
                // assume duplicate flow and return that id instead of creating a new one.
                $sqlRecent = "SELECT id, created_at FROM submissions WHERE user_id = :user_id AND exam_id = :exam_id ORDER BY created_at DESC LIMIT 1";
                $stmtRecent = $this->db->prepare($sqlRecent);
                $stmtRecent->execute([':user_id' => $userId, ':exam_id' => $examId]);
                $recent = $stmtRecent->fetch();
                if ($recent) {
                    $createdAt = strtotime($recent['created_at']);
                    if ($createdAt !== false && (time() - $createdAt) < 5) {
                        return $recent['id'];
                    }
                }
            }

            $sql = "INSERT INTO submissions (
                        user_id, exam_id, start_time, ip_address, user_agent, session_id
                    ) VALUES (
                        :user_id, :exam_id, NOW(), :ip_address, :user_agent, :session_id
                    )";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':user_id' => $data['user_id'],
                ':exam_id' => $data['exam_id'],
                ':ip_address' => $data['ip_address'] ?? null,
                ':user_agent' => $data['user_agent'] ?? null,
                ':session_id' => $data['session_id'] ?? session_id()
            ]);

            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log("Submission create error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update submission
     */
    public function update($id, $data) {
        try {
            $fields = [];
            $params = [':id' => $id];
            
            $allowedFields = [
                'submit_time', 'score', 'total_points', 'time_taken',
                'status', 'violations_count', 'is_suspicious'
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
            
            $sql = "UPDATE submissions SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $ok = $stmt->execute($params);
            if (!$ok) {
                // Log failed execute with params for debugging
                try {
                    $dir = __DIR__ . '/../logs';
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);
                    $path = $dir . '/submit_failures_' . date('Y-m-d') . '.log';
                    $entry = [
                        'ts' => date('c'),
                        'tag' => 'update_failed',
                        'submission_id' => $id,
                        'sql' => $sql,
                        'params' => $params
                    ];
                    @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
                } catch (
                Exception $e) {}
            }
            return $ok;
        } catch (PDOException $e) {
            error_log("Submission update error: " . $e->getMessage());
            // Also persist detailed error to daily log for diagnosis
            try {
                $dir = __DIR__ . '/../logs';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $path = $dir . '/submit_failures_' . date('Y-m-d') . '.log';
                $entry = [
                    'ts' => date('c'),
                    'tag' => 'update_exception',
                    'submission_id' => $id,
                    'message' => $e->getMessage(),
                    'sql' => $sql,
                    'params' => $params
                ];
                @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
            } catch (Exception $ee) {}
            return false;
        }
    }
    
    /**
     * Submit exam
     */
    public function submit($submissionId, $autoSubmit = false) {
        $submission = $this->findById($submissionId);
        if (!$submission) {
            return false;
        }
        
        $startTime = strtotime($submission['start_time']);
        $timeTaken = time() - $startTime;
        
        // Calculate score
        $score = $this->calculateScore($submissionId);

        // Attempt to update submission record and log on failure
        try {
            $ok = $this->update($submissionId, [
                'submit_time' => date('Y-m-d H:i:s'),
                'time_taken' => $timeTaken,
                'score' => $score['score'],
                'total_points' => $score['total_points'],
                'status' => 'submitted'
            ]);
            if (!$ok) {
                // Persist a helpful log entry
                try {
                    $dir = __DIR__ . '/../logs';
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);
                    $path = $dir . '/submit_failures_' . date('Y-m-d') . '.log';
                    $entry = [
                        'ts' => date('c'),
                        'tag' => 'submit_failed_model',
                        'submission_id' => $submissionId,
                        'score' => $score,
                        'time_taken' => $timeTaken
                    ];
                    @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
                } catch (Exception $e) {}
            }

            return $ok;
        } catch (Exception $e) {
            error_log('[Submission] Exception during submit(): ' . $e->getMessage());
            try {
                $dir = __DIR__ . '/../logs';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $path = $dir . '/submit_failures_' . date('Y-m-d') . '.log';
                $entry = [
                    'ts' => date('c'),
                    'tag' => 'submit_exception',
                    'submission_id' => $submissionId,
                    'message' => $e->getMessage()
                ];
                @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
            } catch (Exception $ee) {}
            return false;
        }
    }
    
    /**
     * Calculate score
     */
    public function calculateScore($submissionId) {
        $sql = "SELECT 
                    SUM(points_earned) as earned,
                    (SELECT SUM(points) FROM questions WHERE exam_id = s.exam_id) as total
                FROM user_answers ua
                INNER JOIN submissions s ON ua.submission_id = s.id
                WHERE ua.submission_id = :submission_id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':submission_id' => $submissionId]);
        $result = $stmt->fetch();
        
        $earned = $result['earned'] ?? 0;
        $total = $result['total'] ?? 1;
        $score = ($earned / $total) * 100;
        
        return [
            'score' => round($score, 2),
            'points_earned' => $earned,
            'total_points' => $total
        ];
    }
    
    /**
     * Grade submission (auto-grade)
     */
    public function gradeSubmission($submissionId) {
        $submission = $this->findById($submissionId);
        if (!$submission) {
            return false;
        }
        
        // Get all user answers
        $sql = "SELECT * FROM user_answers WHERE submission_id = :submission_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':submission_id' => $submissionId]);
        $userAnswers = $stmt->fetchAll();
        
        require_once __DIR__ . '/Question.php';
        require_once __DIR__ . '/Answer.php';
        $questionModel = new Question($this->db);
        $answerModel = new Answer($this->db);
        
        foreach ($userAnswers as $userAnswer) {
            $question = $questionModel->findById($userAnswer['question_id']);
            if (!$question) continue;
            
            $isCorrect = false;
            $pointsEarned = 0;
            
            switch ($question['question_type']) {
                case 'radio':
                case 'select':
                    // Single choice
                    $answerIds = json_decode($userAnswer['answer_ids'], true);
                    // Fallback: some older saves may have answer_text containing the selected id as string
                    if (empty($answerIds) && !empty($userAnswer['answer_text']) && ctype_digit((string)$userAnswer['answer_text'])) {
                        $answerIds = [(int)$userAnswer['answer_text']];
                    }
                    if ($answerIds && count($answerIds) == 1) {
                        $aid = (int)$answerIds[0];
                        if ($answerModel->isCorrect($aid)) {
                            $isCorrect = true;
                            $pointsEarned = $question['points'];
                        }
                    }
                    break;
                    
                case 'checkbox':
                    // Multiple choice
                    $answerIds = json_decode($userAnswer['answer_ids'], true);
                    // Fallback: if answer_ids empty but answer_text contains JSON or CSV of ids, try to parse
                    if (empty($answerIds) && !empty($userAnswer['answer_text'])) {
                        // Try JSON
                        $maybe = json_decode($userAnswer['answer_text'], true);
                        if (is_array($maybe)) {
                            $answerIds = $maybe;
                        } else {
                            // Maybe a comma-separated list
                            if (strpos($userAnswer['answer_text'], ',') !== false) {
                                $parts = explode(',', $userAnswer['answer_text']);
                                $answerIds = array_map('intval', array_map('trim', $parts));
                            } elseif (ctype_digit((string)$userAnswer['answer_text'])) {
                                $answerIds = [(int)$userAnswer['answer_text']];
                            }
                        }
                    }
                    $correctAnswers = $answerModel->getCorrectAnswers($question['id']);
                    $correctIds = array_column($correctAnswers, 'id');
                    
                    if ($answerIds && count($answerIds) == count($correctIds)) {
                        $answerIds = array_map('intval', $answerIds);
                        sort($answerIds);
                        sort($correctIds);
                        if ($answerIds === $correctIds) {
                            $isCorrect = true;
                            $pointsEarned = $question['points'];
                        }
                    }
                    break;
                    
                case 'input':
                    // Text input - check against correct answers stored in database
                    // For input type, we need to get correct answer from question explanation or separate table
                    // For now, this needs manual grading
                        // Normalize user input (Unicode-aware, case-insensitive, collapse whitespace)
                        $userText = (string)($userAnswer['answer_text'] ?? '');
                        if (class_exists('Normalizer')) {
                            try { $userText = Normalizer::normalize($userText, Normalizer::FORM_C); } catch (Exception $e) {}
                        }
                        $userText = mb_strtolower($userText, 'UTF-8');
                        $userText = preg_replace('/\s+/u', ' ', trim($userText));

                        // Get correct answers from answers table (stored as answer_text)
                        $correctAnswers = $answerModel->getCorrectAnswers($question['id']);
                        foreach ($correctAnswers as $correct) {
                            $candidate = (string)($correct['answer_text'] ?? '');
                            if (class_exists('Normalizer')) {
                                try { $candidate = Normalizer::normalize($candidate, Normalizer::FORM_C); } catch (Exception $e) {}
                            }
                            $candidate = mb_strtolower($candidate, 'UTF-8');
                            $candidate = preg_replace('/\s+/u', ' ', trim($candidate));
                            if ($candidate === $userText) {
                                $isCorrect = true;
                                $pointsEarned = $question['points'];
                                break;
                            }
                        }
                    break;
                    
                    case 'matching':
                        // Matching pairs - check if user selected correct pair_id for each left item
                        $userMatches = json_decode($userAnswer['answer_text'], true);
                        if (!$userMatches) {
                            break;
                        }
                    
                        // Get correct pairs from answers
                        $correctPairs = [];
                        $allAnswers = $answerModel->getByQuestion($question['id']);
                        foreach ($allAnswers as $answer) {
                            $pair = json_decode($answer['answer_text'], true);
                            if ($pair && isset($pair['pair_id'])) {
                                $correctPairs[$pair['pair_id']] = $pair['pair_id'];
                            }
                        }
                    
                        // Check if all user matches are correct
                        $allCorrect = true;
                        $correctCount = 0;
                        foreach ($correctPairs as $leftPairId => $rightPairId) {
                            if (!isset($userMatches[$leftPairId]) || $userMatches[$leftPairId] != $rightPairId) {
                                $allCorrect = false;
                            } else {
                                $correctCount++;
                            }
                        }
                    
                        // Award points: all or nothing, or partial credit per pair
                        if ($allCorrect && count($userMatches) == count($correctPairs)) {
                            $isCorrect = true;
                            $pointsEarned = $question['points'];
                        } else {
                            // Partial credit: points divided by number of pairs
                            $pairCount = max(1, count($correctPairs));
                            $pointsEarned = ($correctCount / $pairCount) * $question['points'];
                        }
                        break;
                    
                case 'essay':
                    // Essay needs manual grading
                    continue 2;
            }
            
            // Update user answer
            $sql = "UPDATE user_answers SET is_correct = :is_correct, points_earned = :points_earned WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':is_correct' => $isCorrect ? 1 : 0,
                ':points_earned' => $pointsEarned,
                ':id' => $userAnswer['id']
            ]);
        }
        
        // Update submission score
        $score = $this->calculateScore($submissionId);
        $this->update($submissionId, [
            'score' => $score['score'],
            'total_points' => $score['total_points'],
            'status' => 'graded'
        ]);
        
        return true;
    }
    
    /**
     * Find submission by ID
     */
    public function findById($id) {
        $sql = "SELECT s.*, e.title as exam_title, u.full_name as student_name, u.username
                FROM submissions s 
                LEFT JOIN exams e ON s.exam_id = e.id
                LEFT JOIN users u ON s.user_id = u.id
                WHERE s.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Find an in-progress submission for a user and exam (if any)
     */
    public function findInProgress($userId, $examId) {
        $sql = "SELECT * FROM submissions WHERE user_id = :user_id AND exam_id = :exam_id AND status = 'in_progress' ORDER BY created_at DESC LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':exam_id' => $examId]);
        return $stmt->fetch();
    }
    
    /**
     * Get submissions by exam
     */
    public function getByExam($examId, $limit = 50, $offset = 0) {
        $sql = "SELECT s.*, u.full_name as student_name, u.username
                FROM submissions s 
                LEFT JOIN users u ON s.user_id = u.id
                WHERE s.exam_id = :exam_id
                ORDER BY s.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':exam_id', $examId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get submissions by user
     */
    public function getByUser($userId, $limit = 50, $offset = 0) {
        $sql = "SELECT s.*, e.title as exam_title
                FROM submissions s 
                LEFT JOIN exams e ON s.exam_id = e.id
                WHERE s.user_id = :user_id
                ORDER BY s.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get user answers for submission
     */
    public function getUserAnswers($submissionId) {
        $sql = "SELECT ua.*, q.question_text, q.question_type, q.points as max_points
                FROM user_answers ua
                LEFT JOIN questions q ON ua.question_id = q.id
                WHERE ua.submission_id = :submission_id
                ORDER BY q.order_index";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':submission_id' => $submissionId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Save user answer
     */
    public function saveAnswer($submissionId, $questionId, $answerData) {
        try {
            // Check if answer already exists
            $sql = "SELECT id FROM user_answers WHERE submission_id = :submission_id AND question_id = :question_id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':submission_id' => $submissionId,
                ':question_id' => $questionId
            ]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                // Update
                $sql = "UPDATE user_answers SET answer_ids = :answer_ids, answer_text = :answer_text WHERE id = :id";
                $stmt = $this->db->prepare($sql);
                return $stmt->execute([
                    ':answer_ids' => $answerData['answer_ids'] ?? null,
                    ':answer_text' => $answerData['answer_text'] ?? null,
                    ':id' => $existing['id']
                ]);
            } else {
                // Insert
                $sql = "INSERT INTO user_answers (submission_id, question_id, answer_ids, answer_text) 
                        VALUES (:submission_id, :question_id, :answer_ids, :answer_text)";
                $stmt = $this->db->prepare($sql);
                return $stmt->execute([
                    ':submission_id' => $submissionId,
                    ':question_id' => $questionId,
                    ':answer_ids' => $answerData['answer_ids'] ?? null,
                    ':answer_text' => $answerData['answer_text'] ?? null
                ]);
            }
        } catch (PDOException $e) {
            error_log("Save answer error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Increment violations
     */
    public function incrementViolations($submissionId) {
        $sql = "UPDATE submissions SET violations_count = violations_count + 1, is_suspicious = 1 WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $submissionId]);
    }
    
    /**
     * Get statistics
     */
    public function getStatistics($examId = null) {
        if ($examId) {
            $sql = "SELECT 
                        COUNT(*) as total_submissions,
                        AVG(score) as avg_score,
                        MAX(score) as max_score,
                        MIN(score) as min_score,
                        COUNT(DISTINCT user_id) as total_students
                    FROM submissions 
                    WHERE exam_id = :exam_id AND status = 'graded'";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':exam_id' => $examId]);
        } else {
            $sql = "SELECT 
                        COUNT(*) as total_submissions,
                        AVG(score) as avg_score,
                        COUNT(DISTINCT user_id) as total_students
                    FROM submissions 
                    WHERE status = 'graded'";
            $stmt = $this->db->query($sql);
        }
        
        return $stmt->fetch();
    }
    
    /**
     * Get statistics by multiple exams (for teachers)
     */
    public function getStatisticsByExams($examIds) {
        if (empty($examIds)) {
            return [
                'total_submissions' => 0,
                'avg_score' => 0,
                'max_score' => 0,
                'min_score' => 0,
                'total_students' => 0
            ];
        }
        
        $placeholders = implode(',', array_fill(0, count($examIds), '?'));
        $sql = "SELECT 
                    COUNT(*) as total_submissions,
                    AVG(score) as avg_score,
                    MAX(score) as max_score,
                    MIN(score) as min_score,
                    COUNT(DISTINCT user_id) as total_students
                FROM submissions 
                WHERE exam_id IN ($placeholders) AND status = 'graded'";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($examIds);
        
        return $stmt->fetch();
    }
}
