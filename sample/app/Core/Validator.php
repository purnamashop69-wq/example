<?php
namespace App\Core;

class Validator {
    private $errors = [];
    private $data = [];
    private $rules = [];
    
    public function validate(array $data, array $rules) {
        $this->data = $data;
        $this->rules = $rules;
        $this->errors = [];
        
        foreach ($rules as $field => $ruleString) {
            $rulesArray = explode('|', $ruleString);
            
            foreach ($rulesArray as $rule) {
                $this->applyRule($field, $rule);
            }
        }
        
        return empty($this->errors);
    }
    
    public function errors() {
        return $this->errors;
    }
    
    public function firstError($field = null) {
        if ($field !== null) {
            return $this->errors[$field][0] ?? null;
        }
        
        foreach ($this->errors as $fieldErrors) {
            if (!empty($fieldErrors)) {
                return $fieldErrors[0];
            }
        }
        
        return null;
    }
    
    private function applyRule($field, $rule) {
        $value = $this->getValue($field);
        
        if (strpos($rule, ':') !== false) {
            list($ruleName, $param) = explode(':', $rule, 2);
        } else {
            $ruleName = $rule;
            $param = null;
        }
        
        $method = 'validate' . ucfirst($ruleName);
        
        if (method_exists($this, $method)) {
            if (!$this->$method($field, $value, $param)) {
                $this->addError($field, $ruleName, $param);
            }
        }
    }
    
    private function getValue($field) {
        $keys = explode('.', $field);
        $value = $this->data;
        
        foreach ($keys as $key) {
            if (is_array($value) && array_key_exists($key, $value)) {
                $value = $value[$key];
            } else {
                return null;
            }
        }
        
        return $value;
    }
    
    private function addError($field, $rule, $param = null) {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = [];
        }
        
        $message = $this->getErrorMessage($field, $rule, $param);
        $this->errors[$field][] = $message;
    }
    
    private function getErrorMessage($field, $rule, $param) {
        $messages = [
            'required' => "The {$field} field is required.",
            'email' => "The {$field} must be a valid email address.",
            'min' => "The {$field} must be at least {$param} characters.",
            'max' => "The {$field} may not be greater than {$param} characters.",
            'numeric' => "The {$field} must be a number.",
            'integer' => "The {$field} must be an integer.",
            'string' => "The {$field} must be a string.",
            'date' => "The {$field} must be a valid date.",
            'url' => "The {$field} must be a valid URL.",
            'unique' => "The {$field} has already been taken.",
            'confirmed' => "The {$field} confirmation does not match.",
            'regex' => "The {$field} format is invalid.",
            'image' => "The {$field} must be an image.",
            'mimes' => "The {$field} must be a file of type: {$param}.",
            'max_file' => "The {$field} may not be greater than {$param} kilobytes.",
        ];
        
        return $messages[$rule] ?? "The {$field} field is invalid.";
    }
    
    // Validation Rules
    private function validateRequired($field, $value) {
        if (is_array($value)) {
            return !empty($value);
        }
        
        return $value !== null && $value !== '' && $value !== [];
    }
    
    private function validateEmail($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    private function validateMin($field, $value, $param) {
        if (is_string($value)) {
            return mb_strlen($value) >= (int) $param;
        } elseif (is_numeric($value)) {
            return $value >= (int) $param;
        } elseif (is_array($value)) {
            return count($value) >= (int) $param;
        }
        
        return false;
    }
    
    private function validateMax($field, $value, $param) {
        if (is_string($value)) {
            return mb_strlen($value) <= (int) $param;
        } elseif (is_numeric($value)) {
            return $value <= (int) $param;
        } elseif (is_array($value)) {
            return count($value) <= (int) $param;
        }
        
        return false;
    }
    
    private function validateNumeric($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return is_numeric($value);
    }
    
    private function validateInteger($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }
    
    private function validateString($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return is_string($value);
    }
    
    private function validateDate($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return strtotime($value) !== false;
    }
    
    private function validateUrl($field, $value) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }
    
    private function validateConfirmed($field, $value, $param = null) {
        $confirmationField = $field . '_confirmation';
        $confirmationValue = $this->getValue($confirmationField);
        
        return $value === $confirmationValue;
    }
    
    private function validateRegex($field, $value, $pattern) {
        if (!$this->validateRequired($field, $value) && $value === '') {
            return true;
        }
        
        return preg_match($pattern, $value) === 1;
    }
    
    private function validateImage($field, $value) {
        if (!$this->validateRequired($field, $value)) {
            return true;
        }
        
        if (!isset($value['tmp_name'])) {
            return false;
        }
        
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $value['tmp_name']);
        finfo_close($finfo);
        
        return in_array($mimeType, $allowedTypes);
    }
    
    private function validateMimes($field, $value, $types) {
        if (!$this->validateRequired($field, $value)) {
            return true;
        }
        
        if (!isset($value['tmp_name'])) {
            return false;
        }
        
        $allowedTypes = explode(',', $types);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $value['tmp_name']);
        finfo_close($finfo);
        
        $extension = pathinfo($value['name'], PATHINFO_EXTENSION);
        
        return in_array($mimeType, $allowedTypes) || in_array($extension, $allowedTypes);
    }
    
    private function validateMaxFile($field, $value, $size) {
        if (!$this->validateRequired($field, $value)) {
            return true;
        }
        
        if (!isset($value['size'])) {
            return false;
        }
        
        $maxSize = (int) $size * 1024; // Convert KB to bytes
        return $value['size'] <= $maxSize;
    }
}