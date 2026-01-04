<?php
require_once 'includes/functions.php';

// Log the logout if user was logged in
if (isset($_SESSION['user_id'])) {
    log_audit($_SESSION['user_id'], 'LOGOUT', "User logged out from IP: " . $_SERVER['REMOTE_ADDR']);
    
    // Clear session from database
    if (isset($_SESSION['session_token'])) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                UPDATE user_sessions 
                SET expires_at = NOW() 
                WHERE session_token = ? AND user_id = ?
            ");
            $stmt->execute([$_SESSION['session_token'], $_SESSION['user_id']]);
        } catch (Exception $e) {
            error_log("Failed to clear session from database: " . $e->getMessage());
        }
    }
}

// Destroy all session data
$_SESSION = array();

// Delete session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to login page
$_SESSION['success'] = "You have been logged out successfully.";
header("Location: login.php");
exit();
?>