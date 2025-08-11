<?php
require_once 'error_handler.php';

// Database configuration
$db_host = 'sql301.infinityfree.com';
$db_user = 'if0_39678704'; // Ganti dengan username MySQL Anda
$db_pass = 'YSmmTG5Cb3'; // Ganti dengan password MySQL Anda
$db_name = 'if0_39678704_database'; // Ganti dengan nama database Anda

// Create connection
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    
    // Check connection
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // Set charset to utf8mb4
    if (!$conn->set_charset("utf8mb4")) {
        throw new Exception("Error loading character set utf8mb4: " . $conn->error);
    }
    
} catch (Exception $e) {
    // Log error
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Database Error: " . $e->getMessage() . "\n", FILE_APPEND);
    
    // Display user-friendly error message
    die("Database connection failed. Please try again later.");
}
?>