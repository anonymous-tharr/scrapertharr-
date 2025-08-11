<?php
// Custom error handler function
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    $error_message = "[" . date('Y-m-d H:i:s') . "] Error: [$errno] $errstr in $errfile on line $errline\n";
    
    // Log error to file
    file_put_contents('error.txt', $error_message, FILE_APPEND);
    
    // Don't execute PHP internal error handler
    return true;
}

// Set custom error handler
set_error_handler("customErrorHandler");

// Exception handler
function customExceptionHandler($exception) {
    $error_message = "[" . date('Y-m-d H:i:s') . "] Exception: " . $exception->getMessage() . " in " . $exception->getFile() . " on line " . $exception->getLine() . "\n";
    
    // Log error to file
    file_put_contents('error.txt', $error_message, FILE_APPEND);
    
    // Display user-friendly error message
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan. Silakan coba lagi nanti.']);
}

// Set custom exception handler
set_exception_handler("customExceptionHandler");
?>