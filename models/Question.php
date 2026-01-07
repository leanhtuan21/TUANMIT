<?php
/**
 * Question Model
 * Xử lý các thao tác liên quan đến câu hỏi
 */

class Question {
    private $db;
    private $lastError = null;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Create new question
     */
    public function create($data) {
        try {
            $sql = "INSERT INTO questions (
                        exam_id, question_type, question_text, question_image,
                        points, difficulty, explanation, order_index
                    ) VALUES (
                        :exam_id, :question_type, :question_text, :question_image,
                        :points, :difficulty, :explanation, :order_index
                    )";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':exam_id' => $data['exam_id'],
                ':question_type' => $data['question_type'],
                ':question_text' => $data['question_text'],
                ':question_image' => $data['question_image'] ?? null,
                ':points' => $data['points'] ?? 1.00,
                ':difficulty' => $data['difficulty'] ?? 'medium',
                ':explanation' => $data['explanation'] ?? null,
                ':order_index' => $data['order_index'] ?? 0
            ]);
            
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            error_log("Question create error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get last error message from model operations
     */
    public function getLastError() {
        return $this->lastError;
    }
    
    /**
     * Update question
     */
    public function update($id, $data) {
        try {
            $fields = [];
            $params = [':id' => $id];
            
            $allowedFields = [
                'question_type', 'question_text', 'question_image',
                'points', 'difficulty', 'explanation', 'order_index'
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
            
            $sql = "UPDATE questions SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Question update error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete question
     */
    public function delete($id) {
        try {
            $sql = "DELETE FROM questions WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            error_log("Question delete error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Find question by ID
     */
    public function findById($id) {
        $sql = "SELECT * FROM questions WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }
    
    /**
     * Get questions by exam ID
     */
    public function getByExamId($examId, $shuffle = false, $userId = null) {
        $sql = "SELECT q.*,
                (SELECT COUNT(*) FROM answers WHERE question_id = q.id) as answer_count
                FROM questions q 
                WHERE q.exam_id = :exam_id 
                ORDER BY q.order_index ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId]);
        $questions = $stmt->fetchAll();
        
        // Shuffle questions if needed (with seed for consistency)
        if ($shuffle && $userId) {
            $seed = crc32($userId . $examId);
            mt_srand($seed);
            shuffle($questions);
            mt_srand(); // Reset seed
        }
        
        return $questions;
    }
    
    /**
     * Get question with answers
     */
    public function getWithAnswers($questionId, $shuffle = false, $userId = null) {
        $question = $this->findById($questionId);
        if (!$question) {
            return null;
        }
        
        require_once __DIR__ . '/Answer.php';
        $answerModel = new Answer($this->db);
        $question['answers'] = $answerModel->getByQuestionId($questionId, $shuffle, $userId);
        
        return $question;
    }
    
    /**
     * Get all questions for exam with answers
     */
    public function getAllWithAnswers($examId, $shuffleQuestions = false, $shuffleAnswers = false, $userId = null) {
        $questions = $this->getByExamId($examId, $shuffleQuestions, $userId);
        
        require_once __DIR__ . '/Answer.php';
        $answerModel = new Answer($this->db);
        
        foreach ($questions as &$question) {
            if ($question['question_type'] !== 'input' && $question['question_type'] !== 'essay') {
                $question['answers'] = $answerModel->getByQuestionId($question['id'], $shuffleAnswers, $userId);
            } else {
                $question['answers'] = [];
            }
        }
        
        return $questions;
    }
    
    /**
     * Count questions by exam
     */
    public function countByExam($examId) {
        $sql = "SELECT COUNT(*) as total FROM questions WHERE exam_id = :exam_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId]);
        $result = $stmt->fetch();
        return $result['total'];
    }
    
    /**
     * Get total points for exam
     */
    public function getTotalPoints($examId) {
        $sql = "SELECT SUM(points) as total FROM questions WHERE exam_id = :exam_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':exam_id' => $examId]);
        $result = $stmt->fetch();
        return $result['total'] ?? 0;
    }
    
    /**
     * Duplicate question
     */
    public function duplicate($questionId, $newExamId = null) {
        $question = $this->findById($questionId);
        if (!$question) {
            return false;
        }
        
        $data = [
            'exam_id' => $newExamId ?? $question['exam_id'],
            'question_type' => $question['question_type'],
            'question_text' => $question['question_text'] . ' (Copy)',
            'question_image' => $question['question_image'],
            'points' => $question['points'],
            'difficulty' => $question['difficulty'],
            'explanation' => $question['explanation'],
            'order_index' => $question['order_index']
        ];
        
        $newQuestionId = $this->create($data);
        
        // Duplicate answers
        if ($newQuestionId) {
            require_once __DIR__ . '/Answer.php';
            $answerModel = new Answer($this->db);
            $answers = $answerModel->getByQuestionId($questionId);
            
            foreach ($answers as $answer) {
                $answerModel->create([
                    'question_id' => $newQuestionId,
                    'answer_text' => $answer['answer_text'],
                    'answer_image' => $answer['answer_image'],
                    'is_correct' => $answer['is_correct'],
                    'order_index' => $answer['order_index']
                ]);
            }
        }
        
        return $newQuestionId;
    }
    
    /**
     * Alias for getByExamId
     */
    public function getAllByExam($examId, $shuffle = false, $userId = null) {
        return $this->getByExamId($examId, $shuffle, $userId);
    }
}
