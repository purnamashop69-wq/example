<?php
namespace App\Models;

class Backup {
    private $db;
    
    public function __construct() {
        $this->db = \App\Core\Database::getInstance();
    }
    
    public function create($userId, $type = 'auto', $data = []) {
        $backupDir = ROOT_PATH . '/storage/backups/';
        
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        // Generate backup filename
        $timestamp = date('Y-m-d_H-i-s');
        $filename = "backup_{$userId}_{$timestamp}.zip";
        $filepath = $backupDir . $filename;
        
        // Create ZIP archive
        $zip = new \ZipArchive();
        
        if ($zip->open($filepath, \ZipArchive::CREATE) !== true) {
            throw new \Exception('Cannot create backup file');
        }
        
        // Add database dump
        $dbDump = $this->createDatabaseDump($userId);
        $zip->addFromString('database.json', json_encode($dbDump, JSON_PRETTY_PRINT));
        
        // Add user data
        $userData = $this->getUserData($userId);
        $zip->addFromString('user_data.json', json_encode($userData, JSON_PRETTY_PRINT));
        
        // Add entries
        $entries = $this->getEntries($userId);
        $zip->addFromString('entries.json', json_encode($entries, JSON_PRETTY_PRINT));
        
        // Add images info (not the actual images to save space)
        $images = $this->getImagesInfo($userId);
        $zip->addFromString('images.json', json_encode($images, JSON_PRETTY_PRINT));
        
        $zip->close();
        
        // Save backup record
        $backupId = $this->db->insert('backups', [
            'user_id' => $userId,
            'filename' => $filename,
            'type' => $type,
            'size' => filesize($filepath),
            'entry_count' => count($entries),
            'image_count' => count($images),
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days'))
        ]);
        
        return [
            'id' => $backupId,
            'filename' => $filename,
            'path' => $filepath,
            'size' => filesize($filepath),
            'entry_count' => count($entries),
            'image_count' => count($images),
            'created_at' => date('Y-m-d H:i:s')
        ];
    }
    
    private function createDatabaseDump($userId) {
        // Get database schema
        $this->db->query("SHOW TABLES");
        $tables = $this->db->results();
        
        $dump = [
            'version' => '2.0',
            'timestamp' => date('Y-m-d H:i:s'),
            'user_id' => $userId,
            'tables' => []
        ];
        
        foreach ($tables as $table) {
            $tableName = array_values($table)[0];
            
            // Skip system tables
            if (strpos($tableName, 'migrations') === 0) {
                continue;
            }
            
            // Get table structure
            $this->db->query("SHOW CREATE TABLE `{$tableName}`");
            $createTable = $this->db->first();
            
            // Get table data (for user-specific tables)
            $data = [];
            if (in_array($tableName, ['users', 'diary_entries', 'entry_images', 'drafts', 'statistics', 'backups', 'notifications', 'user_achievements'])) {
                $this->db->query("SELECT * FROM `{$tableName}` WHERE user_id = ?", [$userId]);
                $data = $this->db->results();
            } elseif ($tableName === 'entry_tags') {
                // Get tags for user's entries
                $this->db->query("
                    SELECT et.* 
                    FROM entry_tags et
                    JOIN diary_entries de ON et.entry_id = de.id
                    WHERE de.user_id = ?
                ", [$userId]);
                $data = $this->db->results();
            } elseif ($tableName === 'tags') {
                // Get all tags (global)
                $this->db->query("SELECT * FROM tags");
                $data = $this->db->results();
            }
            
            $dump['tables'][$tableName] = [
                'structure' => $createTable['Create Table'] ?? '',
                'data' => $data
            ];
        }
        
        return $dump;
    }
    
    private function getUserData($userId) {
        $this->db->query("SELECT * FROM users WHERE id = ?", [$userId]);
        $user = $this->db->first();
        
        if ($user) {
            unset($user['password_hash']);
            unset($user['two_factor_secret']);
            unset($user['email_verification_token']);
            unset($user['password_reset_token']);
        }
        
        return $user;
    }
    
    private function getEntries($userId) {
        $this->db->query("
            SELECT de.*,
                   GROUP_CONCAT(DISTINCT t.name) as tags
            FROM diary_entries de
            LEFT JOIN entry_tags et ON de.id = et.entry_id
            LEFT JOIN tags t ON et.tag_id = t.id
            WHERE de.user_id = ? AND de.deleted_at IS NULL
            GROUP BY de.id
            ORDER BY de.created_at DESC
        ", [$userId]);
        
        return $this->db->results();
    }
    
    private function getImagesInfo($userId) {
        $this->db->query("
            SELECT 
                id,
                entry_id,
                filename,
                original_name,
                caption,
                alt_text,
                width,
                height,
                size,
                mime_type,
                uploaded_at
            FROM entry_images 
            WHERE user_id = ?
            ORDER BY uploaded_at DESC
        ", [$userId]);
        
        return $this->db->results();
    }
    
    public function getByUser($userId, $page = 1, $perPage = 10) {
        $offset = ($page - 1) * $perPage;
        
        $this->db->query("
            SELECT SQL_CALC_FOUND_ROWS * 
            FROM backups 
            WHERE user_id = ? 
            ORDER BY created_at DESC
            LIMIT ? OFFSET ?
        ", [$userId, $perPage, $offset]);
        
        $backups = $this->db->results();
        
        $this->db->query("SELECT FOUND_ROWS() as total");
        $total = $this->db->first()['total'];
        
        return [
            'backups' => $backups,
            'total' => $total,
            'pages' => ceil($total / $perPage),
            'current_page' => $page,
        ];
    }
    
    public function find($id, $userId = null) {
        $sql = "SELECT * FROM backups WHERE id = ?";
        $params = [$id];
        
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $params[] = $userId;
        }
        
        $this->db->query($sql, $params);
        return $this->db->first();
    }
    
    public function delete($id, $userId = null) {
        $backup = $this->find($id, $userId);
        
        if (!$backup) {
            return false;
        }
        
        // Delete file
        $filepath = ROOT_PATH . '/storage/backups/' . $backup['filename'];
        if (file_exists($filepath)) {
            unlink($filepath);
        }
        
        // Delete from database
        $sql = "DELETE FROM backups WHERE id = ?";
        $params = [$id];
        
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $params[] = $userId;
        }
        
        $this->db->query($sql, $params);
        return $this->db->rowCount() > 0;
    }
    
    public function cleanupOldBackups($days = 30) {
        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $this->db->query("
            SELECT * FROM backups 
            WHERE created_at < ? OR expires_at < NOW()
        ", [$date]);
        
        $oldBackups = $this->db->results();
        
        $deleted = 0;
        foreach ($oldBackups as $backup) {
            if ($this->delete($backup['id'])) {
                $deleted++;
            }
        }
        
        return $deleted;
    }
    
    public function restore($backupId, $userId) {
        $backup = $this->find($backupId, $userId);
        
        if (!$backup) {
            throw new \Exception('Backup not found');
        }
        
        $filepath = ROOT_PATH . '/storage/backups/' . $backup['filename'];
        
        if (!file_exists($filepath)) {
            throw new \Exception('Backup file not found');
        }
        
        // Extract backup
        $zip = new \ZipArchive();
        
        if ($zip->open($filepath) !== true) {
            throw new \Exception('Cannot open backup file');
        }
        
        $tempDir = ROOT_PATH . '/storage/temp/restore_' . time();
        mkdir($tempDir, 0755, true);
        
        $zip->extractTo($tempDir);
        $zip->close();
        
        // Read backup data
        $databaseData = json_decode(file_get_contents($tempDir . '/database.json'), true);
        $userData = json_decode(file_get_contents($tempDir . '/user_data.json'), true);
        
        // Restore process
        $this->db->beginTransaction();
        
        try {
            // Update user data
            if ($userData) {
                $this->db->update('users', $userId, [
                    'full_name' => $userData['full_name'] ?? null,
                    'bio' => $userData['bio'] ?? null,
                    'theme' => $userData['theme'] ?? 'light',
                    'language' => $userData['language'] ?? 'id',
                    'timezone' => $userData['timezone'] ?? 'UTC'
                ]);
            }
            
            // Clean up temp directory
            $this->deleteDirectory($tempDir);
            
            $this->db->commit();
            
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            $this->deleteDirectory($tempDir);
            throw $e;
        }
    }
    
    private function deleteDirectory($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->deleteDirectory($path) : unlink($path);
        }
        
        rmdir($dir);
    }
    
    public function getBackupStats($userId) {
        $this->db->query("
            SELECT 
                COUNT(*) as total_backups,
                SUM(size) as total_size,
                MAX(created_at) as last_backup,
                MIN(created_at) as first_backup
            FROM backups 
            WHERE user_id = ?
        ", [$userId]);
        
        return $this->db->first();
    }
}