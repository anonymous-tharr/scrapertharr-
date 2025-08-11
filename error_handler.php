<?php
/**
 * Advanced Error and Exception Handler
 *
 * This script provides functions for structured logging of errors and exceptions
 * into the database. It is designed to replace the basic file-based logging.
 */

/**
 * Logs an error to the database.
 * This function should be called after db_config.php is included.
 *
 * @param string $level The severity level of the error (e.g., 'INFO', 'WARNING', 'ERROR', 'CRITICAL').
 * @param string $message The main error message.
 * @param int|null $site_id The ID of the site related to the error, if applicable.
 * @param array|null $context Additional context data to be stored as JSON.
 * @return void
 */
function log_error_db($level, $message, $site_id = null, $context = null) {
    global $conn;

    // Check if the database connection is available
    if (!isset($conn) || !$conn instanceof mysqli || $conn->connect_error) {
        // Fallback to file logging if database connection is not available.
        $fallback_message = sprintf(
            "[%s] DB_UNAVAILABLE: Level: %s | Message: %s | Context: %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $message,
            json_encode($context)
        );
        file_put_contents('error.txt', $fallback_message, FILE_APPEND);
        return;
    }

    try {
        $sql = "INSERT INTO error_logs (site_id, level, message, context) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Failed to prepare statement for error logging.");
        }

        $context_json = $context ? json_encode($context, JSON_PRETTY_PRINT) : null;
        $stmt->bind_param("isss", $site_id, $level, $message, $context_json);

        if (!$stmt->execute()) {
            throw new Exception("Failed to execute error log statement: " . $stmt->error);
        }

        $stmt->close();
    } catch (Exception $e) {
        // Fallback to file logging if database logging itself fails.
        $fallback_message = sprintf(
            "[%s] DB_LOG_FAILURE: %s | Original Level: %s | Original Message: %s\n",
            date('Y-m-d H:i:s'),
            $e->getMessage(),
            $level,
            $message
        );
        file_put_contents('error.txt', $fallback_message, FILE_APPEND);
    }
}

/**
 * Custom exception handler.
 * Catches all uncaught exceptions and logs them using our custom logger.
 *
 * @param Throwable $exception The exception that was thrown.
 */
function custom_exception_handler($exception) {
    $context = [
        'type' => get_class($exception),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ];
    log_error_db('EXCEPTION', $exception->getMessage(), null, $context);

    // For a web request, you might show a generic error page.
    // For a CLI script like the crawler, we should output the error.
    if (php_sapi_name() === 'cli') {
        echo "================================================\n";
        echo "An uncaught exception occurred.\n";
        echo "Error: " . $exception->getMessage() . "\n";
        echo "File: " . $exception->getFile() . " on line " . $exception->getLine() . "\n";
        echo "Details have been logged to the database.\n";
        echo "================================================\n";
    } else {
        // Keep the JSON response for API calls
        if (!headers_sent()) {
            header('Content-Type: application/json');
            http_response_code(500);
        }
        echo json_encode([
            'success' => false,
            'message' => 'A critical error occurred. Please check the logs.'
        ]);
    }
}

// Set the custom exception handler.
// Any script including this file will now use this handler.
set_exception_handler('custom_exception_handler');
?>