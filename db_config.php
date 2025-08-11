<?php
/**
 * Database Configuration and Connection
 *
 * This script establishes a connection to the MySQL database.
 * The credentials provided are placeholders and should be replaced
 * with the actual credentials from your hosting provider (e.g., InfinityFree).
 *
 * It also includes basic error handling for the connection process.
 */

// Ensure the MySQLi extension is available
if (!function_exists('mysqli_connect')) {
    die("Fatal Error: The MySQLi extension is not installed or enabled.");
}

// --- DATABASE CREDENTIALS ---
// Replace the values below with your actual database details from InfinityFree.
$db_host = 'sql301.infinityfree.com'; // e.g., 'sqlXXX.infinityfree.com'
$db_user = 'if0_39678704';          // e.g., 'if0_12345678'
$db_pass = 'YSmmTG5Cb3';          // Your database password
$db_name = 'if0_39678704_database'; // Your database name, e.g., 'if0_12345678_mydb'

// --- ESTABLISH CONNECTION ---
try {
    // Create a new mysqli connection object.
    // The '@' symbol suppresses the default PHP warning, allowing our custom error handling.
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

    // Check for a connection error.
    if ($conn->connect_error) {
        // If the connection fails, throw a new Exception.
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    // Set the character set to utf8mb4 for full Unicode support.
    if (!$conn->set_charset("utf8mb4")) {
        // If setting the charset fails, throw an Exception.
        throw new Exception("Error loading character set utf8mb4: " . $conn->error);
    }

} catch (Exception $e) {
    // In a production environment, you would log this error to a file or a logging service.
    // For now, we are logging to a local error.txt file.
    // The 'error_handler.php' will later be updated to handle this more robustly.
    $error_message = "[" . date('Y-m-d H:i:s') . "] Database Connection Error: " . $e->getMessage() . "\n";
    file_put_contents('error.txt', $error_message, FILE_APPEND);

    // Display a user-friendly message and terminate the script.
    // It's critical to stop execution if the database is unavailable.
    die("A critical error occurred while connecting to the database. Please check the server configuration or try again later.");
}

// The $conn object is now available for use in other scripts that include this file.
?>