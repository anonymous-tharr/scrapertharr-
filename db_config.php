<?php
require_once 'error_handler.php';

// === DATABASE CONFIGURATION ===
// Securely load database configuration from environment variables.
//
// HOW TO SET UP:
// 1. Create a file named `.env` in the root directory of the project.
// 2. Add the following lines to the `.env` file, replacing the values with your actual database credentials:
//
//    DB_HOST="your_database_host"
//    DB_USER="your_database_username"
//    DB_PASS="your_database_password"
//    DB_NAME="your_database_name"
//
// 3. IMPORTANT: Make sure the .env file is added to your .gitignore file to prevent it from being committed to version control.
//    You can run this command in your terminal: echo ".env" >> .gitignore
//
// 4. For this to work on a web server (like Apache), you might need a library like `vlucas/phpdotenv` to load the .env file,
//    or you would set these as actual environment variables in your server's configuration (e.g., in your Apache .htaccess or vhost config).
//    For simplicity here, we'll assume a library or server-level config is handling it.

$db_host = getenv('DB_HOST') ?: 'sql301.infinityfree.com'; // Fallback for existing setup
$db_user = getenv('DB_USER') ?: 'if0_39678704';
$db_pass = getenv('DB_PASS') ?: 'YSmmTG5Cb3';
$db_name = getenv('DB_NAME') ?: 'if0_39678704_database';

// Create connection
try {
    // Check if credentials are still the default ones, and if so, add a warning.
    if ($db_user === 'if0_39678704' || $db_pass === 'YSmmTG5Cb3') {
        $warning_message = "[" . date('Y-m-d H:i:s') . "] Security Warning: Using default database credentials. Please configure environment variables.\n";
        file_put_contents('error.txt', $warning_message, FILE_APPEND);
    }

    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    
    // Check connection
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // Set charset to utf8mb4
    if (!$conn->set_charset("utf8mb4")) {
        throw new Exception("Error loading character set utf8mb4: " . $conn->error);
    }

    // Auto-migration: Check if content_cache table exists and create it if not.
    // This is a pragmatic approach for this environment. In a typical project, you'd use a dedicated migration tool.
    $check_table_sql = "SHOW TABLES LIKE 'content_cache'";
    $table_result = $conn->query($check_table_sql);
    if ($table_result->num_rows == 0) {
        $create_table_sql = "
            CREATE TABLE `content_cache` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `site_id` int(11) NOT NULL,
              `content_hash` varchar(32) NOT NULL,
              `title` varchar(255) NOT NULL,
              `description` text DEFAULT NULL,
              `thumbnail_url` varchar(2048) DEFAULT NULL,
              `content_url` varchar(2048) NOT NULL,
              `content_date` datetime DEFAULT NULL,
              `views` int(11) DEFAULT 0,
              `duration` varchar(10) DEFAULT NULL,
              `type` varchar(50) NOT NULL,
              `scraped_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `content_hash` (`content_hash`),
              KEY `site_id` (`site_id`),
              KEY `type` (`type`),
              KEY `content_date` (`content_date`),
              CONSTRAINT `content_cache_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        if (!$conn->query($create_table_sql)) {
            throw new Exception("Failed to create content_cache table: " . $conn->error);
        } else {
            file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] 'content_cache' table created successfully.\n", FILE_APPEND);
        }
    }
    
} catch (Exception $e) {
    // Log error
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Database Error: " . $e->getMessage() . "\n", FILE_APPEND);
    
    // Display user-friendly error message
    // In a real API, you might want to return a JSON error here instead of dying.
    die("Database connection failed. Please try again later.");
}
?>