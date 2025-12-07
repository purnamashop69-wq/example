<?php
namespace App\Core;

class View {
    private $basePath;
    private $layout = 'main';
    private $data = [];
    private $sections = [];
    private $currentSection;
    
    public function __construct() {
        $this->basePath = ROOT_PATH . '/app/Views/';
    }
    
    public function setLayout($layout) {
        $this->layout = $layout;
        return $this;
    }
    
    public function render($template, $data = []) {
        $this->data = array_merge($this->data, $data);
        
        extract($this->data);
        
        $templatePath = $this->basePath . str_replace('.', '/', $template) . '.php';
        
        if (!file_exists($templatePath)) {
            throw new \Exception("View template not found: {$templatePath}");
        }
        
        ob_start();
        
        include $templatePath;
        
        $content = ob_get_clean();
        
        if ($this->layout) {
            $layoutPath = $this->basePath . 'layouts/' . $this->layout . '.php';
            
            if (!file_exists($layoutPath)) {
                throw new \Exception("Layout not found: {$layoutPath}");
            }
            
            ob_start();
            include $layoutPath;
            $content = ob_get_clean();
        }
        
        return $content;
    }
    
    public function section($name) {
        $this->currentSection = $name;
        ob_start();
    }
    
    public function endSection() {
        if ($this->currentSection) {
            $this->sections[$this->currentSection] = ob_get_clean();
            $this->currentSection = null;
        }
    }
    
    public function yield($sectionName) {
        echo $this->sections[$sectionName] ?? '';
    }
    
    public function extend($layout) {
        $this->layout = $layout;
    }
    
    public function include($template, $data = []) {
        $templatePath = $this->basePath . str_replace('.', '/', $template) . '.php';
        
        if (!file_exists($templatePath)) {
            throw new \Exception("Partial view not found: {$templatePath}");
        }
        
        extract(array_merge($this->data, $data));
        include $templatePath;
    }
    
    public function escape($string) {
        return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    }
    
    public function e($string) {
        return $this->escape($string);
    }
    
    public function old($key, $default = '') {
        return $_SESSION['old'][$key] ?? $default;
    }
    
    public function csrfField() {
        $token = Session::getInstance()->csrfToken();
        return '<input type="hidden" name="csrf_token" value="' . $this->escape($token) . '">';
    }
    
    public function method($method) {
        return '<input type="hidden" name="_method" value="' . $this->escape(strtoupper($method)) . '">';
    }
    
    public function asset($path) {
        $baseUrl = rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/');
        return $baseUrl . '/' . ltrim($path, '/');
    }
    
    public function url($path) {
        $baseUrl = rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/');
        return $baseUrl . '/' . ltrim($path, '/');
    }
    
    public function flashMessages() {
        $session = Session::getInstance();
        $html = '';
        
        foreach (['success', 'error', 'warning', 'info'] as $type) {
            if ($session->hasFlash($type)) {
                $messages = $session->getFlash($type);
                foreach ($messages as $message) {
                    $html .= $this->flashMessageHtml($type, $message);
                }
            }
        }
        
        return $html;
    }
    
    private function flashMessageHtml($type, $message) {
        $icons = [
            'success' => 'check-circle',
            'error' => 'exclamation-circle',
            'warning' => 'exclamation-triangle',
            'info' => 'info-circle'
        ];
        
        $icon = $icons[$type] ?? 'info-circle';
        
        return '
        <div class="alert alert-' . $this->escape($type) . '">
            <div class="alert-content">
                <i class="fas fa-' . $icon . '"></i>
                <span>' . $this->escape($message) . '</span>
            </div>
            <button class="alert-close" onclick="this.parentElement.remove()">
                <i class="fas fa-times"></i>
            </button>
        </div>';
    }
}