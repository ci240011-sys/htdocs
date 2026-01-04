<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Sanitize user input
 */
function sanitize_input($data) {
    if (is_array($data)) {
        return array_map('sanitize_input', $data);
    }
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email format
 */
function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Generate secure random string
 */
function generate_random_string($length = 32) {
    try {
        return bin2hex(random_bytes($length / 2));
    } catch (Exception $e) {
        // Fallback for older PHP versions
        $bytes = openssl_random_pseudo_bytes($length / 2);
        return bin2hex($bytes);
    }
}

/**
 * Log audit trail
 */
function log_audit($user_id, $action, $details = '') {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs 
            (user_id, action, details, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $user_id,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        
        // Also log to file for redundancy
        $log_dir = __DIR__ . '/../logs/';
        
        // Create logs directory if it doesn't exist
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
            file_put_contents($log_dir . '.htaccess', "Order Deny,Allow\nDeny from all");
            file_put_contents($log_dir . 'index.php', '<?php header("HTTP/1.0 403 Forbidden"); exit(); ?>');
        }
        
        $log_file = $log_dir . 'audit.log';
        $log_entry = sprintf(
            "[%s] User ID: %d, Action: %s, IP: %s, Details: %s\n",
            date('Y-m-d H:i:s'),
            $user_id ?? 0,
            $action,
            $_SERVER['REMOTE_ADDR'],
            $details
        );
        
        file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
        
    } catch (Exception $e) {
        // Silent fail - don't break the application if logging fails
        error_log("Audit log failed: " . $e->getMessage());
    }
}

/**
 * Check for brute force attempts
 */
function check_brute_force($ip_address, $username) {
    global $pdo;
    
    $window_start = date('Y-m-d H:i:s', strtotime('-15 minutes'));
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as attempts 
        FROM failed_logins 
        WHERE ip_address = ? 
        AND username = ? 
        AND attempt_time > ?
    ");
    
    $stmt->execute([$ip_address, $username, $window_start]);
    $result = $stmt->fetch();
    
    return $result['attempts'] >= MAX_LOGIN_ATTEMPTS;
}

/**
 * Record failed login attempt
 */
function record_failed_login($ip_address, $username) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO failed_logins (ip_address, username) 
            VALUES (?, ?)
        ");
        $stmt->execute([$ip_address, $username]);
    } catch (Exception $e) {
        error_log("Failed to record login attempt: " . $e->getMessage());
    }
}

/**
 * Generate and store OTP
 */
function generate_otp($user_id) {
    global $pdo;
    
    // Generate 6-digit OTP
    $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otp_hash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + OTP_EXPIRY);
    
    try {
        $stmt = $pdo->prepare("
            UPDATE user_sessions 
            SET otp_code = ?, otp_expires = ? 
            WHERE user_id = ? 
            AND session_token = ?
        ");
        
        $stmt->execute([
            $otp_hash,
            $expires,
            $user_id,
            $_SESSION['temp_token']
        ]);
        
        // Store plain OTP in session for testing
        if (defined('TEST_MODE') && TEST_MODE) {
            $_SESSION['test_otp'] = $otp;
            $_SESSION['test_otp_expires'] = $expires;
        }
        
        return $otp;
    } catch (Exception $e) {
        error_log("OTP generation failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Verify OTP
 */
function verify_otp($user_id, $otp) {
    global $pdo;
    
    try {
        // First check if we're in test mode and using test OTP
        if (defined('TEST_MODE') && TEST_MODE && isset($_SESSION['test_otp'])) {
            if ($_SESSION['test_otp'] === $otp && 
                strtotime($_SESSION['test_otp_expires']) > time()) {
                // Test OTP is valid
                $valid = true;
            } else {
                $valid = false;
            }
        } else {
            // Normal verification from database
            $stmt = $pdo->prepare("
                SELECT otp_code, otp_expires 
                FROM user_sessions 
                WHERE user_id = ? 
                AND session_token = ? 
                AND otp_expires > NOW()
            ");
            
            $stmt->execute([$user_id, $_SESSION['temp_token']]);
            $session = $stmt->fetch();
            
            $valid = ($session && password_verify($otp, $session['otp_code']));
        }
        
        if ($valid) {
            // OTP verified, mark session as MFA verified
            $stmt = $pdo->prepare("
                UPDATE user_sessions 
                SET mfa_verified = TRUE, otp_code = NULL 
                WHERE user_id = ? AND session_token = ?
            ");
            $stmt->execute([$user_id, $_SESSION['temp_token']]);
            
            // Clear test OTP from session
            if (isset($_SESSION['test_otp'])) {
                unset($_SESSION['test_otp'], $_SESSION['test_otp_expires']);
            }
            
            return true;
        }
        
        return false;
    } catch (Exception $e) {
        error_log("OTP verification failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if user is authenticated with MFA
 */
function is_authenticated() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['session_token'])) {
        return false;
    }
    
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT us.*, u.username, u.email 
            FROM user_sessions us
            JOIN users u ON us.user_id = u.id
            WHERE us.user_id = ? 
            AND us.session_token = ? 
            AND us.expires_at > NOW()
            AND us.mfa_verified = TRUE
            AND u.is_active = TRUE
        ");
        
        $stmt->execute([$_SESSION['user_id'], $_SESSION['session_token']]);
        $session = $stmt->fetch();
        
        if ($session) {
            // Update last activity
            $_SESSION['last_activity'] = time();
            return $session;
        }
        
        return false;
    } catch (Exception $e) {
        error_log("Session verification failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Require authentication middleware
 */
function require_auth() {
    $session = is_authenticated();
    
    if (!$session) {
        $_SESSION['error'] = "Please login to access this page.";
        header("Location: login.php");
        exit();
    }
    
    // Check session timeout
    if (isset($_SESSION['last_activity']) && 
        (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        session_destroy();
        $_SESSION['error'] = "Session expired. Please login again.";
        header("Location: login.php");
        exit();
    }
    
    // Update last activity
    $_SESSION['last_activity'] = time();
    
    return $session;
}

/**
 * Format bytes to human readable format
 */
function format_bytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    
    $bytes /= pow(1024, $pow);
    
    return round($bytes, $precision) . ' ' . $units[$pow];
}

/**
 * Generate OTP display HTML for testing
 */
function display_otp_test_overlay($otp, $username, $email) {
    if (!defined('DISPLAY_OTP_ON_SCREEN') || !DISPLAY_OTP_ON_SCREEN) {
        return '';
    }
    
    return <<<HTML
    <div id="test-otp-overlay" style="
        position: fixed;
        bottom: 20px;
        right: 20px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 20px;
        border-radius: 10px;
        z-index: 9999;
        max-width: 350px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.3);
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        border: 2px solid white;
        animation: slideIn 0.5s ease-out;
    ">
        <style>
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        </style>
        
        <div style="display: flex; align-items: center; margin-bottom: 15px;">
            <div style="
                background: rgba(255,255,255,0.2);
                width: 40px;
                height: 40px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                margin-right: 10px;
                font-size: 20px;
            ">
                🔐
            </div>
            <div>
                <h4 style="margin: 0 0 5px 0; font-size: 16px;">Test OTP Generated</h4>
                <p style="margin: 0; font-size: 12px; opacity: 0.8;">{$username} &lt;{$email}&gt;</p>
            </div>
        </div>
        
        <div style="
            background: rgba(255,255,255,0.1);
            padding: 20px;
            border-radius: 8px;
            margin: 15px 0;
            text-align: center;
            border: 1px dashed rgba(255,255,255,0.3);
        ">
            <p style="margin: 0 0 10px 0; font-size: 12px; opacity: 0.9; text-transform: uppercase;">
                Enter this One-Time Password:
            </p>
            <p style="
                margin: 0;
                font-size: 42px;
                font-weight: bold;
                letter-spacing: 12px;
                font-family: 'Courier New', monospace;
                text-shadow: 0 2px 4px rgba(0,0,0,0.3);
                color: #ffeb3b;
            ">
                {$otp}
            </p>
            <p style="margin: 15px 0 0 0; font-size: 12px; opacity: 0.8;">
                ⏰ Expires in 5 minutes
            </p>
        </div>
        
        <div style="display: flex; gap: 10px; margin-top: 15px;">
            <button onclick="copyOTPToClipboard('{$otp}')" 
                    style="
                        flex: 1;
                        background: rgba(255,255,255,0.2);
                        border: 1px solid rgba(255,255,255,0.3);
                        color: white;
                        padding: 10px;
                        border-radius: 5px;
                        cursor: pointer;
                        font-size: 14px;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        gap: 5px;
                    ">
                📋 Copy
            </button>
            <button onclick="hideOTPOverlay()" 
                    style="
                        background: rgba(255,59,48,0.3);
                        border: 1px solid rgba(255,59,48,0.5);
                        color: white;
                        padding: 10px 15px;
                        border-radius: 5px;
                        cursor: pointer;
                        font-size: 14px;
                    ">
                ✕
            </button>
        </div>
        
        <p style="margin-top: 15px; font-size: 11px; opacity: 0.6; text-align: center;">
            Test Mode • In production, sent via email
        </p>
    </div>
    
    <script>
    function copyOTPToClipboard(otp) {
        navigator.clipboard.writeText(otp).then(() => {
            alert('OTP copied to clipboard: ' + otp);
        }).catch(err => {
            console.error('Copy failed:', err);
        });
    }
    
    function hideOTPOverlay() {
        const overlay = document.getElementById('test-otp-overlay');
        if (overlay) {
            overlay.style.transform = 'translateX(100%)';
            overlay.style.opacity = '0';
            overlay.style.transition = 'transform 0.3s, opacity 0.3s';
            setTimeout(() => overlay.style.display = 'none', 300);
        }
    }
    
    // Auto-hide after 30 seconds
    setTimeout(hideOTPOverlay, 30000);
    </script>
HTML;
}

/**
 * Get user's uploaded files
 */
function get_user_files($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT id, original_filename, encrypted_filename, file_size, uploaded_at, mime_type
            FROM files 
            WHERE user_id = ? 
            ORDER BY uploaded_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Failed to get user files: " . $e->getMessage());
        return [];
    }
}

/**
 * Get file by ID with ownership check
 */
function get_file_by_id($file_id, $user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM files 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$file_id, $user_id]);
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log("Failed to get file: " . $e->getMessage());
        return false;
    }
}

/**
 * Delete file with ownership check
 */
function delete_file($file_id, $user_id) {
    global $pdo;
    
    try {
        // Get file info first
        $file = get_file_by_id($file_id, $user_id);
        if (!$file) {
            return false;
        }
        
        // Delete from database
        $stmt = $pdo->prepare("DELETE FROM files WHERE id = ? AND user_id = ?");
        $stmt->execute([$file_id, $user_id]);
        
        // Delete physical file
        $file_path = __DIR__ . '/../uploads/' . $file['encrypted_filename'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Failed to delete file: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if user exists
 */
function user_exists($username, $email) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT id FROM users 
            WHERE username = ? OR email = ?
        ");
        $stmt->execute([$username, $email]);
        return $stmt->fetch() !== false;
    } catch (Exception $e) {
        error_log("User check failed: " . $e->getMessage());
        return false;
    }
}
?>