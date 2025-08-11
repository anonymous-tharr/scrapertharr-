-- This script updates the database schema for Web Perantara.
-- It adds a 'content' table for storing scraped items and
-- an 'error_logs' table for structured logging.

-- Drop tables if they exist for a clean slate during development.
-- In a production environment, you might use ALTER TABLE instead.
DROP TABLE IF EXISTS `error_logs`;
DROP TABLE IF EXISTS `content`;

-- Create content table to store scraped data
CREATE TABLE IF NOT EXISTS `content` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `site_id` INT(11) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `url` VARCHAR(512) NOT NULL,
  `thumbnail_url` VARCHAR(512) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `content_type` VARCHAR(50) NOT NULL,
  `content_data` JSON DEFAULT NULL,
  `published_at` DATETIME DEFAULT NULL,
  `scraped_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `url` (`url`),
  KEY `site_id` (`site_id`),
  KEY `content_type` (`content_type`),
  CONSTRAINT `content_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create error_logs table for better error handling
CREATE TABLE IF NOT EXISTS `error_logs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `site_id` INT(11) DEFAULT NULL,
  `level` VARCHAR(20) NOT NULL,
  `message` TEXT NOT NULL,
  `context` JSON DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `site_id` (`site_id`),
  KEY `level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Note: The foreign key constraint on error_logs.site_id is removed
-- to allow for logging system-wide errors that aren't tied to a specific site.
