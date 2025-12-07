<?php
namespace App\Core;

class Session {
    private static $instance;
    private $started = false;
    
    private function __construct() {
        $this->start();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function start() {
        if (!$this->started && session_status() === PHP_SESSION_NONE) {
            session_name('DIARY_SESSION');
            session_set_cookie_params([
                'lifetime' => 86400,
                'path' => '/',
                'domain' => $_SERVER['HTTP_HOST'] ?? '',
                'secure' => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Strict'
            ]);
            
            session_start();
            $this->started = true;
            
            // Regenerate session ID periodically for security
            if (!isset($_SESSION['created'])) {
                $_SESSION['created'] = time();
            } elseif (time() - $_SESSION['created'] > 1800) {
                session_regenerate_id(true);
                $_SESSION['created'] = time();
            }
        }
    }
    
    public function set($key, $value) {
        $_SESSION[$key] = $value;
    }
    
    public function get($key, $default = null) {
        return $_SESSION[$key] ?? $default;
    }
    
    public function has($key) {
        return isset($_SESSION[$key]);
    }
    
    public function remove($key) {
        if (isset($_SESSION[$key])) {
            unset($_SESSION[$key]);
        }
    }
    
    public function flash($key, $value = null) {
        if ($value === null) {
            $flash = $_SESSION['_flash'][$key] ?? null;
            $this->removeFlash($key);
            return $flash;
        }
        
        if (!isset($_SESSION['_flash'])) {
            $_SESSION['_flash'] = [];
        }
        
        $_SESSION['_flash'][$key] = $value;
    }
    
    public function setFlash($type, $message) {
        if (!isset($_SESSION['flash_messages'])) {
            $_SESSION['flash_messages'] = [];
        }
        
        if (!isset($_SESSION['flash_messages'][$type])) {
            $_SESSION['flash_messages'][$type] = [];
        }
        
        $_SESSION['flash_messages'][$type][] = $message;
    }
    
    public function getFlash($type) {
        $messages = $_SESSION['flash_messages'][$type] ?? [];
        $this->clearFlash($type);
        return $messages;
    }
    
    public function hasFlash($type) {
        return !empty($_SESSION['flash_messages'][$type]);
    }
    
    private function clearFlash($type) {
        unset($_SESSION['flash_messages'][$type]);
    }
    
    private function removeFlash($key) {
        unset($_SESSION['_flash'][$key]);
    }
    
    public function csrfToken() {
        if (!$this->has('csrf_token')) {
            $this->set('csrf_token', bin2hex(random_bytes(32)));
        }
        return $this->get('csrf_token');
    }
    
    public function validateCsrfToken($token) {
        $storedToken = $this->get('csrf_token');
        return $storedToken && hash_equals($storedToken, $token);
    }
    
    public function destroy() {
        $_SESSION = [];
        
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        $this->started = false;
    }
    
    public function regenerate() {
        session_regenerate_id(true);
    }
    
    public function getId() {
        return session_id();
    }
}