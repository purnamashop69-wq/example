<?php
namespace App\Core;

class Controller {
    protected $request;
    protected $response;
    protected $session;
    protected $view;
    protected $auth;
    protected $validator;
    
    public function __construct() {
        $this->request = Request::getInstance();
        $this->response = new Response();
        $this->session = Session::getInstance();
        $this->view = new View();
        $this->auth = Auth::getInstance();
        $this->validator = new Validator();
    }
    
    protected function view($template, $data = []) {
        return $this->view->render($template, $data);
    }
    
    protected function redirect($url, $statusCode = 302) {
        $this->response->redirect($url, $statusCode);
        exit;
    }
    
    protected function jsonResponse($data, $statusCode = 200) {
        $this->response->json($data, $statusCode);
    }
    
    protected function validate($rules, $data = null) {
        if ($data === null) {
            $data = $this->request->all();
        }
        
        return $this->validator->validate($data, $rules);
    }
    
    protected function isAjax() {
        return $this->request->isAjax();
    }
    
    protected function isPost() {
        return $this->request->isPost();
    }
    
    protected function isGet() {
        return $this->request->isGet();
    }
    
    protected function setFlash($type, $message) {
        $this->session->setFlash($type, $message);
    }
    
    protected function getFlash($type) {
        return $this->session->getFlash($type);
    }
    
    protected function csrfToken() {
        return $this->session->csrfToken();
    }
    
    protected function csrfField() {
        return '<input type="hidden" name="csrf_token" value="' . $this->csrfToken() . '">';
    }
    
    protected function requireAuth() {
        if (!$this->auth->check()) {
            $this->redirect('/login');
        }
    }
    
    protected function requireAdmin() {
        $this->requireAuth();
        
        if (!$this->auth->user()->is_admin) {
            $this->setFlash('error', 'Access denied. Admin privileges required.');
            $this->redirect('/dashboard');
        }
    }
}