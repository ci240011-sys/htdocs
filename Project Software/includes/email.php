<?php
/**
 * Email functions for OTP (Test Mode Only)
 */

/**
 * Send OTP email to user (Test Mode - logs instead of sending)
 */
function send_otp_email($to_email, $username, $otp) {
    // In test mode, we log instead of sending email
    if (defined('TEST_MODE') && TEST_MODE) {
        // Log the OTP
        $log_entry = sprintf(
            "[%s] TEST MODE - OTP for %s <%s>: %s\n",
            date('Y-m-d H:i:s'),
            $username,
            $to_email,
            $otp
        );
        
        // Log to file
        $log_dir = __DIR__ . '/../logs/';
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
        
        file_put_contents($log_dir . 'otp_test.log', $log_entry, FILE_APPEND | LOCK_EX);
        
        // Also log to error log
        error_log("OTP for $username ($to_email): $otp");
        
        // Display on screen if enabled
        if (defined('DISPLAY_OTP_ON_SCREEN') && DISPLAY_OTP_ON_SCREEN) {
            // The OTP will be displayed by the calling function
            return true;
        }
        
        return true;
    }
    
    // Production code would go here
    // For now, we'll assume email is successful in test mode
    return true;
}

/**
 * Send welcome email (placeholder)
 */
function send_welcome_email($to_email, $username) {
    // Log in test mode
    if (defined('TEST_MODE') && TEST_MODE) {
        error_log("Welcome email would be sent to: $to_email (User: $username)");
        return true;
    }
    
    // Production implementation would go here
    return true;
}

/**
 * Send file uploaded notification (placeholder)
 */
function send_file_upload_notification($to_email, $username, $filename) {
    // Log in test mode
    if (defined('TEST_MODE') && TEST_MODE) {
        error_log("File upload notification for $username: $filename");
        return true;
    }
    
    // Production implementation would go here
    return true;
}
?>