<?php
namespace App\Core;

class Request {
    private static $instance;
    private $data;
    
    private function __construct() {
        $this->data = array_merge($_GET, $_POST);
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function get($key, $default = null) {
        return $this->data[$key] ?? $default;
    }
    
    public function all() {
        return $this->data;
    }
    
    public function has($key) {
        return isset($this->data[$key]);
    }
    
    public function input($key, $default = null) {
        return $this->get($key, $default);
    }
    
    public function only($keys) {
        $result = [];
        foreach ((array) $keys as $key) {
            if (isset($this->data[$key])) {
                $result[$key] = $this->data[$key];
            }
        }
        return $result;
    }
    
    public function except($keys) {
        $result = $this->data;
        foreach ((array) $keys as $key) {
            unset($result[$key]);
        }
        return $result;
    }
    
    public function file($key) {
        return $_FILES[$key] ?? null;
    }
    
    public function files($key) {
        $files = [];
        if (isset($_FILES[$key])) {
            foreach ($_FILES[$key] as $param => $values) {
                foreach ($values as $index => $value) {
                    $files[$index][$param] = $value;
                }
            }
        }
        return $files;
    }
    
    public function hasFile($key) {
        return isset($_FILES[$key]) && $_FILES[$key]['error'] !== UPLOAD_ERR_NO_FILE;
    }
    
    public function isPost() {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }
    
    public function isGet() {
        return $_SERVER['REQUEST_METHOD'] === 'GET';
    }
    
    public function isPut() {
        return $_SERVER['REQUEST_METHOD'] === 'PUT' || 
               ($this->isPost() && $this->get('_method') === 'PUT');
    }
    
    public function isDelete() {
        return $_SERVER['REQUEST_METHOD'] === 'DELETE' || 
               ($this->isPost() && $this->get('_method') === 'DELETE');
    }
    
    public function isAjax() {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
    
    public function isSecure() {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
               $_SERVER['SERVER_PORT'] == 443;
    }
    
    public function getPath() {
        $path = $_SERVER['REQUEST_URI'] ?? '/';
        $position = strpos($path, '?');
        
        if ($position !== false) {
            $path = substr($path, 0, $position);
        }
        
        return $path;
    }
    
    public function getMethod() {
        return $_SERVER['REQUEST_METHOD'];
    }
    
    public function getIp() {
        $headers = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($headers as $header) {
            if (isset($_SERVER[$header])) {
                foreach (explode(',', $_SERVER[$header]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }
    
    public function getUserAgent() {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }
    
    public function getReferer() {
        return $_SERVER['HTTP_REFERER'] ?? '';
    }
}