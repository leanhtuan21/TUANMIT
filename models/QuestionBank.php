<?php
/**
 * QuestionBank Model
 * Lưu trữ và truy vấn ngân hàng câu hỏi (cho admin & teacher)
 */

class QuestionBank {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function createBank($data) {
        $sql = "INSERT INTO question_banks (name, owner_id, subject, is_public) VALUES (:name, :owner_id, :subject, :is_public)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':name' => $data['name'],
            ':owner_id' => $data['owner_id'],
            ':subject' => $data['subject'] ?? null,
            ':is_public' => !empty($data['is_public']) ? 1 : 0
        ]);
        return $this->db->lastInsertId();
    }

    public function addItem($bankId, $item) {
        $sql = "INSERT INTO question_bank_items (bank_id, question_type, question_text, question_image, points, difficulty, explanation, answers, order_index) 
                VALUES (:bank_id, :question_type, :question_text, :question_image, :points, :difficulty, :explanation, :answers, :order_index)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':bank_id' => $bankId,
            ':question_type' => $item['question_type'],
            ':question_text' => $item['question_text'],
            ':question_image' => $item['question_image'] ?? null,
            ':points' => $item['points'] ?? 1.0,
            ':difficulty' => $item['difficulty'] ?? 'medium',
            ':explanation' => $item['explanation'] ?? null,
            ':answers' => isset($item['answers']) ? json_encode($item['answers'], JSON_UNESCAPED_UNICODE) : null,
            ':order_index' => $item['order_index'] ?? 0
        ]);
    }

    public function getBanksForUser($userId, $includePublic = true) {
        if ($includePublic) {
            $sql = "SELECT * FROM question_banks WHERE owner_id = :uid OR is_public = 1 ORDER BY created_at DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':uid' => $userId]);
        } else {
            $sql = "SELECT * FROM question_banks WHERE owner_id = :uid ORDER BY created_at DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':uid' => $userId]);
        }
        return $stmt->fetchAll();
    }

    public function getAllBanks() {
        $sql = "SELECT * FROM question_banks ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getItems($bankId) {
        $sql = "SELECT * FROM question_bank_items WHERE bank_id = :bank_id ORDER BY order_index ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':bank_id' => $bankId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['answers'] = $r['answers'] ? json_decode($r['answers'], true) : [];
        }
        return $rows;
    }

    public function countItems($bankId) {
        $sql = "SELECT COUNT(*) as c FROM question_bank_items WHERE bank_id = :bank_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':bank_id' => $bankId]);
        $row = $stmt->fetch();
        return $row ? (int)$row['c'] : 0;
    }

    public function getItemsPaged($bankId, $offset = 0, $limit = 20) {
        $sql = "SELECT * FROM question_bank_items WHERE bank_id = :bank_id ORDER BY order_index ASC LIMIT :offset, :limit";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':bank_id', $bankId, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['answers'] = $r['answers'] ? json_decode($r['answers'], true) : [];
        }
        return $rows;
    }

    public function getRandomItemsByDifficulty($bankId, $difficulty, $limit) {
        $sql = "SELECT * FROM question_bank_items WHERE bank_id = :bank_id AND difficulty = :difficulty ORDER BY RAND() LIMIT :limit";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':bank_id', $bankId, PDO::PARAM_INT);
        $stmt->bindValue(':difficulty', $difficulty, PDO::PARAM_STR);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['answers'] = $r['answers'] ? json_decode($r['answers'], true) : [];
        }
        return $rows;
    }

    public function deleteBank($bankId) {
        $sql = "DELETE FROM question_banks WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $bankId]);
    }

    public function updateBank($bankId, $data) {
        $sql = "UPDATE question_banks SET name = :name, subject = :subject, is_public = :is_public WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':subject' => $data['subject'] ?? null,
            ':is_public' => !empty($data['is_public']) ? 1 : 0,
            ':id' => $bankId
        ]);
    }

    public function deleteItem($itemId) {
        $sql = "DELETE FROM question_bank_items WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $itemId]);
    }

    public function updateItem($itemId, $item) {
        $sql = "UPDATE question_bank_items SET question_type = :question_type, question_text = :question_text, question_image = :question_image, points = :points, difficulty = :difficulty, explanation = :explanation, answers = :answers, order_index = :order_index WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':question_type' => $item['question_type'],
            ':question_text' => $item['question_text'],
            ':question_image' => $item['question_image'] ?? null,
            ':points' => $item['points'] ?? 1.0,
            ':difficulty' => $item['difficulty'] ?? 'medium',
            ':explanation' => $item['explanation'] ?? null,
            ':answers' => isset($item['answers']) ? json_encode($item['answers'], JSON_UNESCAPED_UNICODE) : null,
            ':order_index' => $item['order_index'] ?? 0,
            ':id' => $itemId
        ]);
    }
}

?>
