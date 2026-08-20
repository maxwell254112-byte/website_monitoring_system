-- Table structure for cPanel phpMyAdmin import (no CREATE DATABASE, no real user data).
-- After import, open admin/login.php and create the first admin account.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `websites` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `url` VARCHAR(500) NOT NULL,
  `interval_minutes` INT UNSIGNED NOT NULL DEFAULT 5,
  `status` ENUM('UP','DOWN','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
  `last_checked` DATETIME DEFAULT NULL,
  `response_time` INT UNSIGNED DEFAULT NULL,
  `last_http_code` INT DEFAULT NULL,
  `last_error` VARCHAR(255) DEFAULT NULL,
  `is_slow` TINYINT(1) NOT NULL DEFAULT 0,
  `last_status_change` DATETIME DEFAULT NULL,
  `last_notified_status` VARCHAR(10) DEFAULT NULL,
  `last_alert_at` DATETIME DEFAULT NULL,
  `check_source` VARCHAR(20) NOT NULL DEFAULT 'http',
  `external_id` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_websites_status` (`status`),
  KEY `idx_websites_last_checked` (`last_checked`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `website_id` INT UNSIGNED NOT NULL,
  `status` ENUM('UP','DOWN') NOT NULL,
  `response_time` INT UNSIGNED DEFAULT NULL,
  `http_code` INT DEFAULT NULL,
  `is_status_change` TINYINT(1) NOT NULL DEFAULT 0,
  `is_slow` TINYINT(1) NOT NULL DEFAULT 0,
  `checked_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_logs_website_id` (`website_id`),
  KEY `idx_logs_checked_at` (`checked_at`),
  KEY `idx_logs_status` (`status`),
  CONSTRAINT `fk_logs_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alerts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `website_id` INT UNSIGNED DEFAULT NULL,
  `alert_type` ENUM('DOWN','UP','SLOW') NOT NULL,
  `message` TEXT NOT NULL,
  `sent_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alerts_sent_at` (`sent_at`),
  KEY `idx_alerts_website_id` (`website_id`),
  CONSTRAINT `fk_alerts_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('telegram_bot_token', ''),
('telegram_chat_id', ''),
('slow_threshold_ms', '3000'),
('http_timeout', '15'),
('down_remind_minutes', '5'),
('auto_monitor_enabled', '1')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

SET FOREIGN_KEY_CHECKS = 1;
