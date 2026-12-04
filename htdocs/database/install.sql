-- ============================================================================
-- ONLINE GALLERY (v1.0.0) — MySQL Database Schema (PHP 8.x / MySQL / MariaDB)
-- Free to use (MIT License)
-- Credits: memorables, AK33Studios & BB's Editz (https://www.youtube.com/@bbseditz)
--
-- Testing Notice:
-- All security systems are working, but this v1 release is for testing only
-- (not for official use). Use at your own risk — images can be leaked.
--
-- Manual Installation:
-- 1. Select your existing MySQL database in phpMyAdmin.
-- 2. Import this file (install.sql).
-- 3. Do NOT run CREATE DATABASE on InfinityFree shared hosting.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `recovery_email` VARCHAR(190) DEFAULT NULL,
  `role` VARCHAR(20) NOT NULL DEFAULT 'admin',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` MEDIUMTEXT DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(80) NOT NULL DEFAULT '',
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `topics` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_topics_slug` (`slug`),
  UNIQUE KEY `uq_topics_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `albums` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `cover_photo_id` BIGINT UNSIGNED DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_albums_slug` (`slug`),
  KEY `idx_albums_sort` (`sort_order`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `photos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(32) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `display_title` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(120) NOT NULL,
  `thumbnail_filename` VARCHAR(120) NOT NULL,
  `preview_filename` VARCHAR(120) DEFAULT NULL,
  `mime_type` VARCHAR(60) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `width` INT UNSIGNED NOT NULL DEFAULT 0,
  `height` INT UNSIGNED NOT NULL DEFAULT 0,
  `sha256_hash` CHAR(64) NOT NULL,
  `topic_id` INT UNSIGNED DEFAULT NULL,
  `is_favorite` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT DEFAULT NULL,
  `taken_at` DATETIME DEFAULT NULL,
  `exif_json` MEDIUMTEXT DEFAULT NULL,
  `camera_make` VARCHAR(120) DEFAULT NULL,
  `camera_model` VARCHAR(120) DEFAULT NULL,
  `gps_lat` DECIMAL(10,7) DEFAULT NULL,
  `gps_lng` DECIMAL(10,7) DEFAULT NULL,
  `location_country` VARCHAR(100) DEFAULT NULL,
  `location_state` VARCHAR(100) DEFAULT NULL,
  `location_city` VARCHAR(100) DEFAULT NULL,
  `location_label` VARCHAR(190) DEFAULT NULL,
  `ai_caption` TEXT DEFAULT NULL,
  `ai_categories_json` TEXT DEFAULT NULL,
  `ai_objects_json` TEXT DEFAULT NULL,
  `ai_analyzed_at` DATETIME DEFAULT NULL,
  `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_viewed_at` DATETIME DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `deleted_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photos_uuid` (`uuid`),
  KEY `idx_photos_user` (`user_id`),
  KEY `idx_photos_hash` (`sha256_hash`),
  KEY `idx_photos_topic` (`topic_id`),
  KEY `idx_photos_deleted_created` (`is_deleted`, `created_at`),
  KEY `idx_photos_favorite` (`is_favorite`, `is_deleted`),
  KEY `idx_photos_location` (`location_country`, `location_city`),
  CONSTRAINT `fk_photos_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_photos_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `album_photos` (
  `album_id` INT UNSIGNED NOT NULL,
  `photo_id` BIGINT UNSIGNED NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`album_id`, `photo_id`),
  KEY `idx_album_photos_photo` (`photo_id`),
  CONSTRAINT `fk_ap_album` FOREIGN KEY (`album_id`) REFERENCES `albums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ap_photo` FOREIGN KEY (`photo_id`) REFERENCES `photos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tags` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tags_slug` (`slug`),
  UNIQUE KEY `uq_tags_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `photo_tags` (
  `photo_id` BIGINT UNSIGNED NOT NULL,
  `tag_id` INT UNSIGNED NOT NULL,
  `is_ai_suggested` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`photo_id`, `tag_id`),
  KEY `idx_pt_tag` (`tag_id`),
  CONSTRAINT `fk_pt_photo` FOREIGN KEY (`photo_id`) REFERENCES `photos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pt_tag` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collections` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collections_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collection_photos` (
  `collection_id` INT UNSIGNED NOT NULL,
  `photo_id` BIGINT UNSIGNED NOT NULL,
  `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`collection_id`, `photo_id`),
  CONSTRAINT `fk_cp_collection` FOREIGN KEY (`collection_id`) REFERENCES `collections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_photo` FOREIGN KEY (`photo_id`) REFERENCES `photos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `share_links` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token` VARCHAR(64) NOT NULL,
  `resource_type` ENUM('photo', 'album') NOT NULL,
  `photo_id` BIGINT UNSIGNED DEFAULT NULL,
  `album_id` INT UNSIGNED DEFAULT NULL,
  `label` VARCHAR(160) DEFAULT NULL,
  `password_hash` VARCHAR(255) DEFAULT NULL,
  `allow_download` TINYINT(1) NOT NULL DEFAULT 1,
  `viewer_only` TINYINT(1) NOT NULL DEFAULT 0,
  `expose_gps` TINYINT(1) NOT NULL DEFAULT 0,
  `max_visits` INT UNSIGNED DEFAULT NULL,
  `visit_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME DEFAULT NULL,
  `is_revoked` TINYINT(1) NOT NULL DEFAULT 0,
  `revoked_at` DATETIME DEFAULT NULL,
  `last_accessed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_share_token` (`token`),
  KEY `idx_share_photo` (`photo_id`),
  KEY `idx_share_album` (`album_id`),
  KEY `idx_share_status` (`is_revoked`, `expires_at`),
  CONSTRAINT `fk_share_photo` FOREIGN KEY (`photo_id`) REFERENCES `photos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_share_album` FOREIGN KEY (`album_id`) REFERENCES `albums` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` VARCHAR(60) NOT NULL,
  `actor` VARCHAR(80) NOT NULL DEFAULT 'system',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `target_type` VARCHAR(40) DEFAULT NULL,
  `target_id` VARCHAR(64) DEFAULT NULL,
  `details_json` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_event` (`event_type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default Topics
INSERT IGNORE INTO `topics` (`name`, `slug`, `sort_order`, `is_default`) VALUES
('Personal', 'personal', 1, 1),
('Family', 'family', 2, 1),
('Friends', 'friends', 3, 1),
('Travel', 'travel', 4, 1),
('Events', 'events', 5, 1),
('Nature', 'nature', 6, 1),
('Work', 'work', 7, 1),
('Screenshots', 'screenshots', 8, 1),
('Other', 'other', 9, 1);

-- Default Settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'ONLINE GALLERY'),
('site_tagline', 'Your memories. Your space. Your privacy.'),
('owner_name', ''),
('site_description', 'Private personal photo gallery'),
('site_logo', ''),
('theme_mode', 'dark'),
('max_upload_mb', '8'),
('allowed_formats', 'jpg,jpeg,png,webp,gif'),
('storage_quota_mb', '4500'),
('ai_enabled', '0'),
('ai_provider', 'none'),
('ai_api_key', ''),
('ai_model', ''),
('ai_endpoint', ''),
('session_timeout_minutes', '120');

SET FOREIGN_KEY_CHECKS = 1;
