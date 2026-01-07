<?php
/**
 * Answer Model
 * Xử lý các thao tác liên quan đến đáp án
 */

class Answer {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Create new answer
     */
    public function create($data) {
        try {
            $sql = "INSERT INTO answers (
                        question_id, answer_text, answer_image, is_correct, order_index
                    ) VALUES (
                        :question_id, :answer_text, :answer_image, :is_correct, :order_index
                    )";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':question_id' => $data['question_id'],
                ':answer_text' => $data['answer_text'],
                ':answer_image' => $data['answer_image'] ?? null,
                ':is_correct' => $data['is_correct'] ?? 0,
                ':order_index' => $data['order_index'] ?? 0
            ]);
            
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log("Answer create error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update answer
     */
    public function update($id, $data) {
        try {
            $fields = [];
            $params = [':id' => $id];
            
            $allowedFields = ['answer_text', 'answer_image', 'is_correct', 'order_index'];
            
            foreach ($data as $key => $value) {
                if (in_array($key, $allowedFields)) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                }
            }
            
            if (empty($fields)) {
                return false;
            }
            
            $sql = "UPDATE answers SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Answer update error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete answer
     */
    public function delete($id) {
        try {
            $sql = "DELETE FROM answers WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            error_log("Answer delete error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get answers by question ID
     *
     * @param int $questionId
     * @param bool $shuffle
     * @param int|null $userId
     * @return array<int, array> Returns a list of answers (each answer as associative array)
     */
    public function getByQuestionId($questionId, $shuffle = false, $userId = null) {
        $sql = "SELECT * FROM answers WHERE question_id = :question_id ORDER BY order_index ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':question_id' => $questionId]);
        $answers = $stmt->fetchAll();
        
        // Shuffle answers if needed (with seed for consistency)
        if ($shuffle && $userId) {
            $seed = crc32($userId . $questionId);
            mt_srand($seed);
            shuffle($answers);
            mt_srand(); // Reset seed
        }
        
        return $answers;
    }
    
    /**
     * Get correct answers for question
     *
     * @param int $questionId
     * @return array<int, array>
     */
    public function getCorrectAnswers($questionId) {
        $sql = "SELECT * FROM answers WHERE question_id = :question_id AND is_correct = 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':question_id' => $questionId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Check if answer is correct
     */
    public function isCorrect($answerId) {
        $sql = "SELECT is_correct FROM answers WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $answerId]);
        $result = $stmt->fetch();
        return $result ? (bool)$result['is_correct'] : false;
    }
    
    /**
     * Delete all answers for question
     *
     * @param int $questionId
     * @return bool
     */
    public function deleteByQuestionId($questionId) {
        try {
            $sql = "DELETE FROM answers WHERE question_id = :question_id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':question_id' => $questionId]);
        } catch (PDOException $e) {
            error_log("Answer delete by question error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Alias for deleteByQuestionId
     */
    public function deleteByQuestion($questionId) {
        return $this->deleteByQuestionId($questionId);
    }
    
    /**
     * Alias for getByQuestionId
     */
    public function getByQuestion($questionId, $shuffle = false, $userId = null) {
        return $this->getByQuestionId($questionId, $shuffle, $userId);
    }
}
