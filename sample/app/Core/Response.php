<?php
namespace App\Core;

class Response {
    private $statusCode = 200;
    private $headers = [];
    private $body;
    
    public function __construct($body = '', $statusCode = 200) {
        $this->body = $body;
        $this->statusCode = $statusCode;
    }
    
    public function setStatusCode($code) {
        $this->statusCode = $code;
        return $this;
    }
    
    public function setHeader($name, $value) {
        $this->headers[$name] = $value;
        return $this;
    }
    
    public function setContentType($type) {
        $this->setHeader('Content-Type', $type);
        return $this;
    }
    
    public function json($data, $statusCode = 200) {
        $this->setStatusCode($statusCode);
        $this->setContentType('application/json');
        $this->body = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $this->send();
    }
    
    public function redirect($url, $statusCode = 302) {
        $this->setStatusCode($statusCode);
        $this->setHeader('Location', $url);
        $this->send();
    }
    
    public function view($template, $data = []) {
        $view = new View();
        $this->body = $view->render($template, $data);
        $this->setContentType('text/html');
        $this->send();
    }
    
    public function download($filepath, $filename = null) {
        if (!file_exists($filepath)) {
            $this->setStatusCode(404);
            $this->body = 'File not found';
            return $this;
        }
        
        if ($filename === null) {
            $filename = basename($filepath);
        }
        
        $this->setHeader('Content-Description', 'File Transfer');
        $this->setHeader('Content-Type', 'application/octet-stream');
        $this->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->setHeader('Expires', '0');
        $this->setHeader('Cache-Control', 'must-revalidate');
        $this->setHeader('Pragma', 'public');
        $this->setHeader('Content-Length', filesize($filepath));
        
        readfile($filepath);
        exit;
    }
    
    public function send() {
        http_response_code($this->statusCode);
        
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        
        echo $this->body;
        exit;
    }
    
    public function withCookie($name, $value, $expire = 0, $path = '/', $domain = '', $secure = false, $httponly = true) {
        setcookie($name, $value, $expire, $path, $domain, $secure, $httponly);
        return $this;
    }
    
    public function withSession($key, $value) {
        $_SESSION[$key] = $value;
        return $this;
    }
    
    public function withFlash($type, $message) {
        if (!isset($_SESSION['flash'])) {
            $_SESSION['flash'] = [];
        }
        
        if (!isset($_SESSION['flash'][$type])) {
            $_SESSION['flash'][$type] = [];
        }
        
        $_SESSION['flash'][$type][] = $message;
        return $this;
    }
}