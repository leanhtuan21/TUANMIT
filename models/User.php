<?php
/**
 * User Model
 * Xử lý các thao tác liên quan đến user
 */

class User {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Create new user
     */
    public function create($data) {
        try {
            $sql = "INSERT INTO users (username, email, password_hash, full_name, role, status) 
                    VALUES (:username, :email, :password_hash, :full_name, :role, :status)";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':username' => $data['username'],
                ':email' => $data['email'],
                ':password_hash' => password_hash($data['password'], HASH_ALGO, ['cost' => HASH_COST]),
                ':full_name' => $data['full_name'],
                ':role' => $data['role'] ?? 'student',
                ':status' => $data['status'] ?? 'active'
            ]);
            
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            return false;
        }
    }
    
    /**
     * Find user by username or email
     */
    public function findByCredentials($username) {
        $sql = "SELECT * FROM users WHERE (username = :username OR email = :email) AND status = 'active' LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':username' => $username,
            ':email' => $username
        ]);
        return $stmt->fetch();
    }
    
    /**
     * Find user by ID
     */
    public function findById($id) {
        $sql = "SELECT * FROM users WHERE id = :id LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }
    
    /**
     * Update user
     */
    public function update($id, $data) {
        try {
            // Whitelist fields
            $allowed = ['username', 'email', 'full_name', 'role', 'status', 'password'];
            $fields = [];
            $params = [':id' => $id];
            foreach ($allowed as $key) {
                if (!array_key_exists($key, $data)) continue;
                if ($key === 'password') {
                    if ($data['password'] === '' || $data['password'] === null) continue;
                    $fields[] = "password_hash = :password_hash";
                    $params[':password_hash'] = password_hash($data['password'], HASH_ALGO, ['cost' => HASH_COST]);
                } else {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $data[$key];
                }
            }
            
            if (empty($fields)) {
                return false;
            }
            
            $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            return false;
        }
    }
    
    /**
     * Delete user
     */
    public function delete($id) {
        try {
            $sql = "DELETE FROM users WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            return false;
        }
    }
    
    /**
     * Get all users with pagination
     */
    public function getAll($role = null, $limit = 20, $offset = 0) {
        if ($role) {
            $sql = "SELECT * FROM users WHERE role = :role ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':role', $role, PDO::PARAM_STR);
        } else {
            $sql = "SELECT * FROM users ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
            $stmt = $this->db->prepare($sql);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Count users
     */
    public function count($role = null) {
        if ($role) {
            $sql = "SELECT COUNT(*) as total FROM users WHERE role = :role";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':role' => $role]);
        } else {
            $sql = "SELECT COUNT(*) as total FROM users";
            $stmt = $this->db->query($sql);
        }
        
        $result = $stmt->fetch();
        return $result['total'];
    }
    
    /**
     * Get users by role
     */
    public function getUsersByRole($role) {
        $sql = "SELECT id, username, email, full_name, created_at 
                FROM users 
                WHERE role = :role AND status = 'active' 
                ORDER BY full_name ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':role' => $role]);
        return $stmt->fetchAll();
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    /**
     * Update last login
     */
    public function updateLastLogin($id) {
        $sql = "UPDATE users SET last_login = NOW() WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }
    
    /**
     * Check if username exists
     */
    public function usernameExists($username, $excludeId = null) {
        if ($excludeId) {
            $sql = "SELECT COUNT(*) as count FROM users WHERE username = :username AND id != :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':username' => $username, ':id' => $excludeId]);
        } else {
            $sql = "SELECT COUNT(*) as count FROM users WHERE username = :username";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':username' => $username]);
        }
        
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }
    
    /**
     * Check if email exists
     */
    public function emailExists($email, $excludeId = null) {
        if ($excludeId) {
            $sql = "SELECT COUNT(*) as count FROM users WHERE email = :email AND id != :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':email' => $email, ':id' => $excludeId]);
        } else {
            $sql = "SELECT COUNT(*) as count FROM users WHERE email = :email";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':email' => $email]);
        }
        
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }
}
