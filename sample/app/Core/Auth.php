<?php
namespace App\Core;

class Auth {
    private static $instance;
    private $session;
    private $db;
    private $user = null;
    
    private function __construct() {
        $this->session = Session::getInstance();
        $this->db = Database::getInstance();
        
        $this->loadUser();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function loadUser() {
        $userId = $this->session->get('user_id');
        
        if ($userId) {
            $this->db->query("SELECT * FROM users WHERE id = ? AND is_active = 1", [$userId]);
            $this->user = $this->db->first();
            
            if ($this->user) {
                // Update last activity
                $this->session->set('last_activity', time());
                
                // Update login count if not set
                if (!$this->user['last_login']) {
                    $this->db->query("UPDATE users SET last_login = NOW(), login_count = login_count + 1 WHERE id = ?", [$userId]);
                }
            } else {
                $this->logout();
            }
        }
    }
    
    public function attempt($credentials) {
        $username = $credentials['username'] ?? '';
        $email = $credentials['email'] ?? '';
        $password = $credentials['password'] ?? '';
        
        $query = "SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1";
        $this->db->query($query, [$username ?: $email, $email ?: $username]);
        $user = $this->db->first();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            $this->login($user);
            return true;
        }
        
        return false;
    }
    
    public function login($user) {
        $this->session->set('user_id', $user['id']);
        $this->session->set('last_activity', time());
        $this->session->regenerate();
        
        // Update login stats
        $this->db->query(
            "UPDATE users SET last_login = NOW(), login_count = login_count + 1 WHERE id = ?",
            [$user['id']]
        );
        
        $this->user = $user;
        
        return true;
    }
    
    public function logout() {
        $this->session->destroy();
        $this->user = null;
        
        return true;
    }
    
    public function check() {
        // Check if user exists and session is not expired
        if (!$this->user) {
            return false;
        }
        
        // Check session timeout (24 hours)
        $lastActivity = $this->session->get('last_activity', 0);
        $timeout = 86400; // 24 hours in seconds
        
        if (time() - $lastActivity > $timeout) {
            $this->logout();
            return false;
        }
        
        // Update last activity
        $this->session->set('last_activity', time());
        
        return true;
    }
    
    public function user() {
        return $this->user;
    }
    
    public function id() {
        return $this->user['id'] ?? null;
    }
    
    public function isAdmin() {
        return $this->user['is_admin'] ?? false;
    }
    
    public function guest() {
        return !$this->check();
    }
    
    public function register($data) {
        $this->db->beginTransaction();
        
        try {
            // Check if username or email exists
            $this->db->query(
                "SELECT id FROM users WHERE username = ? OR email = ?",
                [$data['username'], $data['email']]
            );
            
            if ($this->db->count() > 0) {
                throw new \Exception('Username or email already exists');
            }
            
            // Create user
            $userId = $this->db->insert('users', [
                'username' => $data['username'],
                'email' => $data['email'],
                'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT),
                'full_name' => $data['full_name'] ?? null,
                'created_at' => date('Y-m-d H:i:s')
            ]);
            
            $this->db->commit();
            
            // Log the user in
            $this->db->query("SELECT * FROM users WHERE id = ?", [$userId]);
            $user = $this->db->first();
            
            if ($user) {
                $this->login($user);
            }
            
            return $userId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    public function updateProfile($data) {
        if (!$this->check()) {
            return false;
        }
        
        $updateData = [];
        
        if (isset($data['full_name'])) {
            $updateData['full_name'] = $data['full_name'];
        }
        
        if (isset($data['email'])) {
            $updateData['email'] = $data['email'];
        }
        
        if (isset($data['bio'])) {
            $updateData['bio'] = $data['bio'];
        }
        
        if (!empty($updateData)) {
            $updateData['updated_at'] = date('Y-m-d H:i:s');
            $this->db->update('users', $this->id(), $updateData);
            
            // Reload user data
            $this->db->query("SELECT * FROM users WHERE id = ?", [$this->id()]);
            $this->user = $this->db->first();
        }
        
        return true;
    }
    
    public function changePassword($currentPassword, $newPassword) {
        if (!$this->check()) {
            return false;
        }
        
        if (!password_verify($currentPassword, $this->user['password_hash'])) {
            return false;
        }
        
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        
        $this->db->update('users', $this->id(), [
            'password_hash' => $newHash,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
        // Update user object
        $this->user['password_hash'] = $newHash;
        
        return true;
    }
    
    public function hasPermission($permission) {
        if (!$this->check()) {
            return false;
        }
        
        // Simple permission system
        $permissions = [
            'admin' => $this->user['is_admin'],
            'create_entry' => true,
            'edit_entry' => true,
            'delete_entry' => true,
            'upload_images' => true,
            'export_data' => true,
            'manage_backups' => $this->user['is_admin'],
            'manage_users' => $this->user['is_admin'],
        ];
        
        return $permissions[$permission] ?? false;
    }
}