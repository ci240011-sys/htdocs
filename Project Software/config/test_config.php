<?php
// Test mode settings
if (defined('TEST_MODE') && TEST_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    // Test credentials
    define('TEST_USERNAME', 'testuser');
    define('TEST_PASSWORD', 'Password123!@#');
    define('TEST_EMAIL', 'test@example.com');
    
    // Development utilities
    function debug_log($message, $data = null) {
        $log = date('Y-m-d H:i:s') . ' - ' . $message;
        if ($data !== null) {
            $log .= ' | ' . (is_array($data) ? json_encode($data) : $data);
        }
        error_log($log);
    }
}
?>