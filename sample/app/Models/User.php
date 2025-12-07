<?php
namespace App\Models;

class User {
    private $db;
    
    public function __construct() {
        $this->db = \App\Core\Database::getInstance();
    }
    
    public function find($id) {
        $this->db->query("SELECT * FROM users WHERE id = ?", [$id]);
        return $this->db->first();
    }
    
    public function findByEmail($email) {
        $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);
        return $this->db->first();
    }
    
    public function findByUsername($username) {
        $this->db->query("SELECT * FROM users WHERE username = ?", [$username]);
        return $this->db->first();
    }
    
    public function create($data) {
        $userId = $this->db->insert('users', [
            'username' => $data['username'],
            'email' => $data['email'],
            'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT),
            'full_name' => $data['full_name'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
        return $userId;
    }
    
    public function update($id, $data) {
        $updateData = [];
        
        if (isset($data['username'])) {
            $updateData['username'] = $data['username'];
        }
        
        if (isset($data['email'])) {
            $updateData['email'] = $data['email'];
        }
        
        if (isset($data['full_name'])) {
            $updateData['full_name'] = $data['full_name'];
        }
        
        if (isset($data['bio'])) {
            $updateData['bio'] = $data['bio'];
        }
        
        if (isset($data['profile_image'])) {
            $updateData['profile_image'] = $data['profile_image'];
        }
        
        if (isset($data['theme'])) {
            $updateData['theme'] = $data['theme'];
        }
        
        if (isset($data['language'])) {
            $updateData['language'] = $data['language'];
        }
        
        if (isset($data['timezone'])) {
            $updateData['timezone'] = $data['timezone'];
        }
        
        if (!empty($updateData)) {
            $updateData['updated_at'] = date('Y-m-d H:i:s');
            return $this->db->update('users', $id, $updateData);
        }
        
        return false;
    }
    
    public function updatePassword($id, $password) {
        return $this->db->update('users', $id, [
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function delete($id) {
        // Soft delete
        return $this->db->update('users', $id, [
            'is_active' => 0,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function getAll($page = 1, $perPage = 20) {
        $offset = ($page - 1) * $perPage;
        
        $this->db->query(
            "SELECT SQL_CALC_FOUND_ROWS * FROM users WHERE is_active = 1 ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [$perPage, $offset]
        );
        
        $users = $this->db->results();
        
        $this->db->query("SELECT FOUND_ROWS() as total");
        $total = $this->db->first()['total'];
        
        return [
            'users' => $users,
            'total' => $total,
            'pages' => ceil($total / $perPage),
            'current_page' => $page,
        ];
    }
    
    public function getStatistics($userId) {
        $this->db->query("
            SELECT 
                COUNT(*) as total_entries,
                SUM(word_count) as total_words,
                AVG(CASE mood 
                    WHEN 'happy' THEN 5
                    WHEN 'excited' THEN 4
                    WHEN 'calm' THEN 3
                    WHEN 'neutral' THEN 2
                    WHEN 'tired' THEN 1
                    WHEN 'sad' THEN 0
                    WHEN 'angry' THEN -1
                    ELSE 2
                END) as avg_mood_score,
                MAX(created_at) as last_entry_date,
                DATEDIFF(CURDATE(), MAX(created_at)) as days_since_last_entry
            FROM diary_entries 
            WHERE user_id = ? AND deleted_at IS NULL
        ", [$userId]);
        
        return $this->db->first();
    }
    
    public function getActivity($userId, $limit = 10) {
        $this->db->query("
            SELECT 
                'entry' as type,
                title,
                created_at as date,
                'Created new entry' as description
            FROM diary_entries 
            WHERE user_id = ? AND deleted_at IS NULL
            UNION ALL
            SELECT 
                'image' as type,
                original_name as title,
                uploaded_at as date,
                'Uploaded image' as description
            FROM entry_images 
            WHERE user_id = ?
            ORDER BY date DESC
            LIMIT ?
        ", [$userId, $userId, $limit]);
        
        return $this->db->results();
    }
    
    public function search($query, $page = 1, $perPage = 20) {
        $offset = ($page - 1) * $perPage;
        
        $this->db->query("
            SELECT SQL_CALC_FOUND_ROWS * 
            FROM users 
            WHERE is_active = 1 
            AND (username LIKE ? OR email LIKE ? OR full_name LIKE ?)
            ORDER BY username
            LIMIT ? OFFSET ?
        ", ["%{$query}%", "%{$query}%", "%{$query}%", $perPage, $offset]);
        
        $users = $this->db->results();
        
        $this->db->query("SELECT FOUND_ROWS() as total");
        $total = $this->db->first()['total'];
        
        return [
            'users' => $users,
            'total' => $total,
            'pages' => ceil($total / $perPage),
            'current_page' => $page,
        ];
    }
}