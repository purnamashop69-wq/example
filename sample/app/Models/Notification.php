<?php
namespace App\Models;

class Notification {
    private $db;
    
    public function __construct() {
        $this->db = \App\Core\Database::getInstance();
    }
    
    public function create($userId, $type, $title, $message, $data = null) {
        $notificationId = $this->db->insert('notifications', [
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data ? json_encode($data) : null,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        return $notificationId;
    }
    
    public function getUnread($userId, $limit = 20) {
        $this->db->query("
            SELECT * FROM notifications 
            WHERE user_id = ? AND is_read = 0
            ORDER BY created_at DESC
            LIMIT ?
        ", [$userId, $limit]);
        
        return $this->db->results();
    }
    
    public function getAll($userId, $page = 1, $perPage = 20) {
        $offset = ($page - 1) * $perPage;
        
        $this->db->query("
            SELECT SQL_CALC_FOUND_ROWS * 
            FROM notifications 
            WHERE user_id = ? 
            ORDER BY created_at DESC
            LIMIT ? OFFSET ?
        ", [$userId, $perPage, $offset]);
        
        $notifications = $this->db->results();
        
        $this->db->query("SELECT FOUND_ROWS() as total");
        $total = $this->db->first()['total'];
        
        return [
            'notifications' => $notifications,
            'total' => $total,
            'pages' => ceil($total / $perPage),
            'current_page' => $page,
        ];
    }
    
    public function markAsRead($id, $userId = null) {
        $sql = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ?";
        $params = [$id];
        
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $params[] = $userId;
        }
        
        $this->db->query($sql, $params);
        return $this->db->rowCount() > 0;
    }
    
    public function markAllAsRead($userId) {
        $this->db->query("
            UPDATE notifications 
            SET is_read = 1, read_at = NOW() 
            WHERE user_id = ? AND is_read = 0
        ", [$userId]);
        
        return $this->db->rowCount();
    }
    
    public function delete($id, $userId = null) {
        $sql = "DELETE FROM notifications WHERE id = ?";
        $params = [$id];
        
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $params[] = $userId;
        }
        
        $this->db->query($sql, $params);
        return $this->db->rowCount() > 0;
    }
    
    public function deleteOld($days = 30) {
        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $this->db->query("
            DELETE FROM notifications 
            WHERE created_at < ? AND is_read = 1
        ", [$date]);
        
        return $this->db->rowCount();
    }
    
    public function getUnreadCount($userId) {
        $this->db->query("
            SELECT COUNT(*) as count 
            FROM notifications 
            WHERE user_id = ? AND is_read = 0
        ", [$userId]);
        
        $result = $this->db->first();
        return $result['count'] ?? 0;
    }
    
    public function createDailyReminder($userId) {
        $user = (new \App\Models\User())->find($userId);
        
        if (!$user) {
            return false;
        }
        
        // Check if user has written today
        $this->db->query("
            SELECT COUNT(*) as count 
            FROM diary_entries 
            WHERE user_id = ? AND DATE(created_at) = CURDATE()
        ", [$userId]);
        
        $result = $this->db->first();
        
        if ($result['count'] == 0) {
            // Create reminder notification
            return $this->create(
                $userId,
                'reminder',
                'Daily Reminder',
                'Remember to write your daily diary entry!',
                ['type' => 'daily_reminder']
            );
        }
        
        return false;
    }
    
    public function createAchievementNotification($userId, $achievementName) {
        return $this->create(
            $userId,
            'achievement',
            'Achievement Unlocked!',
            "You've unlocked the '{$achievementName}' achievement!",
            ['type' => 'achievement', 'name' => $achievementName]
        );
    }
    
    public function createBackupNotification($userId, $backupInfo) {
        return $this->create(
            $userId,
            'backup',
            'Backup Created',
            "A new backup has been created successfully.",
            ['type' => 'backup', 'info' => $backupInfo]
        );
    }
}