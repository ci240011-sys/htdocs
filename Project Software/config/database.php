<?php
// Database configuration
$db_host = 'localhost';
$db_name = 'secure_file_app';
$db_user = 'root'; // Change this in production
$db_pass = ''; // Change this in production

try {
    // Create connection
    $pdo = new PDO(
        "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode = 'STRICT_ALL_TABLES'"
        ]
    );
} catch (PDOException $e) {
    // Log error securely
    error_log("Database connection failed: " . $e->getMessage());
    
    // Create directories if they don't exist
    if (!is_dir('logs')) {
        mkdir('logs', 0755, true);
    }
    
    // Log to file
    file_put_contents('logs/db_error.log', 
        date('Y-m-d H:i:s') . " - Database Error: " . $e->getMessage() . "\n", 
        FILE_APPEND
    );
    
    // User-friendly error message
    die("Database connection error. Please try again later.");
}
?>