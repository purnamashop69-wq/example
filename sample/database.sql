-- ============================================
-- DIARY APP v2.0 - DATABASE STRUCTURE
-- ============================================

-- Create database
CREATE DATABASE IF NOT EXISTS `diary_app`
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `diary_app`;

-- Table: users
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) UNIQUE NOT NULL,
    `email` VARCHAR(100) UNIQUE NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100),
    `bio` TEXT,
    `profile_image` VARCHAR(255),
    `cover_image` VARCHAR(255),
    `theme` ENUM('light', 'dark') DEFAULT 'light',
    `language` ENUM('id', 'en', 'es', 'fr') DEFAULT 'id',
    `timezone` VARCHAR(50) DEFAULT 'UTC',
    `email_verified` BOOLEAN DEFAULT FALSE,
    `two_factor_enabled` BOOLEAN DEFAULT FALSE,
    `two_factor_secret` VARCHAR(255),
    `email_verification_token` VARCHAR(100),
    `password_reset_token` VARCHAR(100),
    `password_reset_expires` DATETIME,
    `last_login` DATETIME,
    `login_count` INT DEFAULT 0,
    `is_active` BOOLEAN DEFAULT TRUE,
    `is_admin` BOOLEAN DEFAULT FALSE,
    `storage_used` BIGINT DEFAULT 0,
    `settings` JSON,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_username` (`username`),
    INDEX `idx_email` (`email`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB;

-- Table: diary_entries
CREATE TABLE IF NOT EXISTS `diary_entries` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `excerpt` VARCHAR(500),
    `mood` ENUM('happy', 'sad', 'angry', 'excited', 'calm', 'tired', 'neutral', 'anxious', 'grateful', 'inspired') DEFAULT 'neutral',
    `weather` VARCHAR(50),
    `location` VARCHAR(100),
    `location_lat` DECIMAL(10, 8),
    `location_lng` DECIMAL(11, 8),
    `is_private` BOOLEAN DEFAULT FALSE,
    `is_pinned` BOOLEAN DEFAULT FALSE,
    `is_favorite` BOOLEAN DEFAULT FALSE,
    `word_count` INT DEFAULT 0,
    `read_time` INT DEFAULT 0, -- in minutes
    `audio_path` VARCHAR(255),
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME,
    `deleted_at` DATETIME,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_mood` (`mood`),
    INDEX `idx_is_private` (`is_private`),
    INDEX `idx_is_pinned` (`is_pinned`),
    FULLTEXT `idx_search` (`title`, `content`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: entry_images
CREATE TABLE IF NOT EXISTS `entry_images` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entry_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255),
    `caption` VARCHAR(200),
    `alt_text` VARCHAR(200),
    `width` INT,
    `height` INT,
    `size` BIGINT,
    `mime_type` VARCHAR(50),
    `sort_order` INT DEFAULT 0,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_entry_id` (`entry_id`),
    INDEX `idx_user_id` (`user_id`),
    FOREIGN KEY (`entry_id`) REFERENCES `diary_entries`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: tags
CREATE TABLE IF NOT EXISTS `tags` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) UNIQUE NOT NULL,
    `slug` VARCHAR(50) UNIQUE NOT NULL,
    `color` CHAR(7) DEFAULT '#6c757d',
    `icon` VARCHAR(50),
    `description` VARCHAR(200),
    `usage_count` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_name` (`name`),
    INDEX `idx_slug` (`slug`)
) ENGINE=InnoDB;

-- Table: entry_tags
CREATE TABLE IF NOT EXISTS `entry_tags` (
    `entry_id` INT UNSIGNED NOT NULL,
    `tag_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    PRIMARY KEY (`entry_id`, `tag_id`),
    INDEX `idx_tag_id` (`tag_id`),
    FOREIGN KEY (`entry_id`) REFERENCES `diary_entries`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`tag_id`) REFERENCES `tags`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: drafts
CREATE TABLE IF NOT EXISTS `drafts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200),
    `content` TEXT,
    `auto_saved` BOOLEAN DEFAULT TRUE,
    `saved_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_user_id` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: statistics
CREATE TABLE IF NOT EXISTS `statistics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `year` YEAR NOT NULL,
    `month` TINYINT NOT NULL,
    `day` TINYINT,
    `entries_count` INT DEFAULT 0,
    `words_count` INT DEFAULT 0,
    `images_count` INT DEFAULT 0,
    `mood_data` JSON,
    `streak_current` INT DEFAULT 0,
    `streak_longest` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `idx_user_date` (`user_id`, `year`, `month`, `day`),
    INDEX `idx_user_id` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: backups
CREATE TABLE IF NOT EXISTS `backups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `type` ENUM('full', 'partial', 'auto') DEFAULT 'auto',
    `size` BIGINT,
    `entry_count` INT DEFAULT 0,
    `image_count` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_created_at` (`created_at`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: notifications
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `type` ENUM('reminder', 'system', 'achievement', 'backup') DEFAULT 'system',
    `title` VARCHAR(100) NOT NULL,
    `message` TEXT NOT NULL,
    `data` JSON,
    `is_read` BOOLEAN DEFAULT FALSE,
    `read_at` DATETIME,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_is_read` (`is_read`),
    INDEX `idx_created_at` (`created_at`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: achievements
CREATE TABLE IF NOT EXISTS `achievements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) UNIQUE NOT NULL,
    `description` VARCHAR(200),
    `icon` VARCHAR(50),
    `criteria` JSON,
    `points` INT DEFAULT 10,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Table: user_achievements
CREATE TABLE IF NOT EXISTS `user_achievements` (
    `user_id` INT UNSIGNED NOT NULL,
    `achievement_id` INT UNSIGNED NOT NULL,
    `unlocked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `progress` INT DEFAULT 0,
    
    PRIMARY KEY (`user_id`, `achievement_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`achievement_id`) REFERENCES `achievements`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: api_keys
CREATE TABLE IF NOT EXISTS `api_keys` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `key` VARCHAR(64) UNIQUE NOT NULL,
    `secret` VARCHAR(64) NOT NULL,
    `scopes` JSON,
    `last_used` DATETIME,
    `expires_at` DATETIME,
    `is_active` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_key` (`key`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table: sessions
CREATE TABLE IF NOT EXISTS `sessions` (
    `id` VARCHAR(128) PRIMARY KEY,
    `user_id` INT UNSIGNED,
    `ip_address` VARCHAR(45),
    `user_agent` TEXT,
    `payload` TEXT,
    `last_activity` INT,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_last_activity` (`last_activity`)
) ENGINE=InnoDB;

-- Table: migrations
CREATE TABLE IF NOT EXISTS `migrations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `migration` VARCHAR(255) NOT NULL,
    `batch` INT NOT NULL,
    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Insert default admin user (password: admin123)
INSERT INTO `users` (`username`, `email`, `password_hash`, `full_name`, `is_admin`) 
VALUES (
    'admin',
    'admin@diary.app',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- bcrypt('admin123')
    'Administrator',
    TRUE
);

-- Insert sample tags
INSERT INTO `tags` (`name`, `slug`, `color`, `icon`) VALUES
('Personal', 'personal', '#3b82f6', 'fas fa-user'),
('Work', 'work', '#10b981', 'fas fa-briefcase'),
('Travel', 'travel', '#f59e0b', 'fas fa-plane'),
('Health', 'health', '#ef4444', 'fas fa-heart'),
('Food', 'food', '#8b5cf6', 'fas fa-utensils'),
('Family', 'family', '#ec4899', 'fas fa-home'),
('Friends', 'friends', '#06b6d4', 'fas fa-users'),
('Learning', 'learning', '#84cc16', 'fas fa-graduation-cap'),
('Goals', 'goals', '#f97316', 'fas fa-bullseye'),
('Reflection', 'reflection', '#6366f1', 'fas fa-brain');

-- Insert achievements
INSERT INTO `achievements` (`name`, `description`, `icon`, `criteria`, `points`) VALUES
('First Entry', 'Write your first diary entry', 'fas fa-star', '{"type": "entries", "count": 1}', 10),
('Weekly Writer', 'Write 7 entries in a week', 'fas fa-calendar-week', '{"type": "entries", "period": "week", "count": 7}', 50),
('Monthly Master', 'Write 30 entries in a month', 'fas fa-calendar-alt', '{"type": "entries", "period": "month", "count": 30}', 100),
('Word Smith', 'Write 10,000 words total', 'fas fa-keyboard', '{"type": "words", "total": 10000}', 75),
('Memory Keeper', 'Upload 100 images', 'fas fa-images', '{"type": "images", "total": 100}', 80),
('Consistency King', '30 day writing streak', 'fas fa-fire', '{"type": "streak", "days": 30}', 150),
('Mood Tracker', 'Log entries with 5 different moods', 'fas fa-smile', '{"type": "moods", "count": 5}', 30),
('Private Thoughts', 'Write 50 private entries', 'fas fa-lock', '{"type": "private_entries", "count": 50}', 60),
('Early Bird', 'Write 10 entries before 8 AM', 'fas fa-sun', '{"type": "morning_entries", "count": 10}', 40),
('Night Owl', 'Write 10 entries after 10 PM', 'fas fa-moon', '{"type": "night_entries", "count": 10}', 40);

-- Create triggers
DELIMITER $$

CREATE TRIGGER update_user_storage 
AFTER INSERT ON entry_images
FOR EACH ROW
BEGIN
    UPDATE users 
    SET storage_used = storage_used + NEW.size 
    WHERE id = NEW.user_id;
END$$

CREATE TRIGGER update_entry_word_count 
BEFORE INSERT ON diary_entries
FOR EACH ROW
BEGIN
    SET NEW.word_count = CHAR_LENGTH(NEW.content) - CHAR_LENGTH(REPLACE(NEW.content, ' ', '')) + 1;
    SET NEW.read_time = CEILING(NEW.word_count / 200); -- Assuming 200 wpm reading speed
END$$

CREATE TRIGGER update_entry_word_count_update 
BEFORE UPDATE ON diary_entries
FOR EACH ROW
BEGIN
    SET NEW.word_count = CHAR_LENGTH(NEW.content) - CHAR_LENGTH(REPLACE(NEW.content, ' ', '')) + 1;
    SET NEW.read_time = CEILING(NEW.word_count / 200);
END$$

CREATE TRIGGER update_tag_usage_count
AFTER INSERT ON entry_tags
FOR EACH ROW
BEGIN
    UPDATE tags SET usage_count = usage_count + 1 WHERE id = NEW.tag_id;
END$$

CREATE TRIGGER decrement_tag_usage_count
AFTER DELETE ON entry_tags
FOR EACH ROW
BEGIN
    UPDATE tags SET usage_count = usage_count - 1 WHERE id = OLD.tag_id;
END$$

DELIMITER ;

-- Create views
CREATE VIEW user_statistics_view AS
SELECT 
    u.id as user_id,
    u.username,
    COUNT(de.id) as total_entries,
    SUM(de.word_count) as total_words,
    AVG(CASE de.mood 
        WHEN 'happy' THEN 5
        WHEN 'excited' THEN 4
        WHEN 'calm' THEN 3
        WHEN 'neutral' THEN 2
        WHEN 'tired' THEN 1
        WHEN 'sad' THEN 0
        WHEN 'angry' THEN -1
        ELSE 2
    END) as avg_mood_score,
    MAX(de.created_at) as last_entry_date,
    DATEDIFF(CURDATE(), MAX(de.created_at)) as days_since_last_entry
FROM users u
LEFT JOIN diary_entries de ON u.id = de.user_id AND de.deleted_at IS NULL
GROUP BY u.id;

CREATE VIEW popular_tags_view AS
SELECT 
    t.*,
    COUNT(et.entry_id) as usage_count_last_month
FROM tags t
LEFT JOIN entry_tags et ON t.id = et.tag_id
LEFT JOIN diary_entries de ON et.entry_id = de.id 
    AND de.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY t.id
ORDER BY usage_count_last_month DESC;