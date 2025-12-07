<?php
namespace App\Models;

class Image {
    private $db;
    
    public function __construct() {
        $this->db = \App\Core\Database::getInstance();
    }
    
    public function upload($file, $userId, $entryId = null) {
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid() . '_' . time() . '.' . $extension;
        $originalName = $file['name'];
        
        // Upload path
        $uploadDir = ROOT_PATH . '/storage/uploads/images/';
        $thumbDir = ROOT_PATH . '/storage/uploads/thumbs/';
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        if (!is_dir($thumbDir)) {
            mkdir($thumbDir, 0755, true);
        }
        
        $uploadPath = $uploadDir . $filename;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new \Exception('Failed to upload image');
        }
        
        // Get image info
        $imageInfo = getimagesize($uploadPath);
        $width = $imageInfo[0] ?? 0;
        $height = $imageInfo[1] ?? 0;
        $mimeType = $imageInfo['mime'] ?? '';
        $size = filesize($uploadPath);
        
        // Create thumbnail
        $this->createThumbnail($uploadPath, $thumbDir . $filename, 300, 300);
        
        // Save to database
        $imageId = $this->db->insert('entry_images', [
            'entry_id' => $entryId,
            'user_id' => $userId,
            'filename' => $filename,
            'original_name' => $originalName,
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'mime_type' => $mimeType,
            'uploaded_at' => date('Y-m-d H:i:s')
        ]);
        
        return [
            'id' => $imageId,
            'filename' => $filename,
            'original_name' => $originalName,
            'path' => '/storage/uploads/images/' . $filename,
            'thumb_path' => '/storage/uploads/thumbs/' . $filename,
            'size' => $this->formatBytes($size),
            'dimensions' => $width . 'x' . $height
        ];
    }
    
    public function uploadMultiple($files, $userId, $entryId = null) {
        $results = [];
        
        foreach ($files as $file) {
            if ($file['error'] === UPLOAD_ERR_OK) {
                try {
                    $result = $this->upload($file, $userId, $entryId);
                    $results[] = $result;
                } catch (\Exception $e) {
                    // Log error but continue with other files
                    error_log('Image upload failed: ' . $e->getMessage());
                }
            }
        }
        
        return $results;
    }
    
    public function createThumbnail($sourcePath, $destPath, $maxWidth, $maxHeight) {
        list($origWidth, $origHeight, $type) = getimagesize($sourcePath);
        
        // Calculate new dimensions
        $ratio = $origWidth / $origHeight;
        
        if ($maxWidth / $maxHeight > $ratio) {
            $newWidth = $maxHeight * $ratio;
            $newHeight = $maxHeight;
        } else {
            $newWidth = $maxWidth;
            $newHeight = $maxWidth / $ratio;
        }
        
        // Create image resource based on type
        switch ($type) {
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($sourcePath);
                break;
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($sourcePath);
                break;
            case IMAGETYPE_GIF:
                $source = imagecreatefromgif($sourcePath);
                break;
            case IMAGETYPE_WEBP:
                $source = imagecreatefromwebp($sourcePath);
                break;
            default:
                return false;
        }
        
        // Create thumbnail
        $thumb = imagecreatetruecolor($newWidth, $newHeight);
        
        // Preserve transparency for PNG and GIF
        if ($type == IMAGETYPE_PNG || $type == IMAGETYPE_GIF) {
            imagecolortransparent($thumb, imagecolorallocatealpha($thumb, 0, 0, 0, 127));
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
        }
        
        // Resize image
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
        
        // Save thumbnail
        switch ($type) {
            case IMAGETYPE_JPEG:
                imagejpeg($thumb, $destPath, 85);
                break;
            case IMAGETYPE_PNG:
                imagepng($thumb, $destPath, 8);
                break;
            case IMAGETYPE_GIF:
                imagegif($thumb, $destPath);
                break;
            case IMAGETYPE_WEBP:
                imagewebp($thumb, $destPath, 85);
                break;
        }
        
        // Free memory
        imagedestroy($source);
        imagedestroy($thumb);
        
        return true;
    }
    
    public function getByEntry($entryId) {
        $this->db->query("
            SELECT * FROM entry_images 
            WHERE entry_id = ? 
            ORDER BY sort_order, uploaded_at
        ", [$entryId]);
        
        return $this->db->results();
    }
    
    public function getByUser($userId, $page = 1, $perPage = 30) {
        $offset = ($page - 1) * $perPage;
        
        $this->db->query("
            SELECT SQL_CALC_FOUND_ROWS 
                ei.*,
                de.title as entry_title,
                de.created_at as entry_date
            FROM entry_images ei
            LEFT JOIN diary_entries de ON ei.entry_id = de.id
            WHERE ei.user_id = ? AND de.deleted_at IS NULL
            ORDER BY ei.uploaded_at DESC
            LIMIT ? OFFSET ?
        ", [$userId, $perPage, $offset]);
        
        $images = $this->db->results();
        
        $this->db->query("SELECT FOUND_ROWS() as total");
        $total = $this->db->first()['total'];
        
        return [
            'images' => $images,
            'total' => $total,
            'pages' => ceil($total / $perPage),
            'current_page' => $page,
        ];
    }
    
    public function find($id) {
        $this->db->query("
            SELECT ei.*,
                   de.title as entry_title,
                   u.username as user_username
            FROM entry_images ei
            LEFT JOIN diary_entries de ON ei.entry_id = de.id
            LEFT JOIN users u ON ei.user_id = u.id
            WHERE ei.id = ?
        ", [$id]);
        
        return $this->db->first();
    }
    
    public function update($id, $data) {
        $updateData = [];
        
        if (isset($data['caption'])) {
            $updateData['caption'] = $data['caption'];
        }
        
        if (isset($data['alt_text'])) {
            $updateData['alt_text'] = $data['alt_text'];
        }
        
        if (isset($data['sort_order'])) {
            $updateData['sort_order'] = $data['sort_order'];
        }
        
        if (!empty($updateData)) {
            return $this->db->update('entry_images', $id, $updateData);
        }
        
        return false;
    }
    
    public function delete($id) {
        // Get image info
        $image = $this->find($id);
        
        if (!$image) {
            return false;
        }
        
        // Delete files
        $imagePath = ROOT_PATH . '/storage/uploads/images/' . $image['filename'];
        $thumbPath = ROOT_PATH . '/storage/uploads/thumbs/' . $image['filename'];
        
        if (file_exists($imagePath)) {
            unlink($imagePath);
        }
        
        if (file_exists($thumbPath)) {
            unlink($thumbPath);
        }
        
        // Delete from database
        return $this->db->delete('entry_images', $id);
    }
    
    public function deleteByEntry($entryId) {
        $images = $this->getByEntry($entryId);
        
        foreach ($images as $image) {
            $this->delete($image['id']);
        }
        
        return true;
    }
    
    public function getTotalSize($userId) {
        $this->db->query("
            SELECT SUM(size) as total_size 
            FROM entry_images 
            WHERE user_id = ?
        ", [$userId]);
        
        $result = $this->db->first();
        return $result['total_size'] ?? 0;
    }
    
    private function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}