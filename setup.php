<?php
// This script is for one-time use to update the database schema.
// It should be deleted after successful execution.

require_once 'db_config.php';

echo "Attempting to update database schema...\n";

// Get the SQL from the update file
$sql = file_get_contents('update_database.sql');
if ($sql === false) {
    die("Error: Could not read update_database.sql file.\n");
}

// Execute the multi-query
if ($conn->multi_query($sql)) {
    do {
        // Store first result set
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->next_result());
    echo "Database schema updated successfully.\n";
} else {
    echo "Error updating schema: " . $conn->error . "\n";
}

// Close the connection
$conn->close();

echo "Install script finished.\n";
?>
