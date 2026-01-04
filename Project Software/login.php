<?php
require_once 'includes/functions.php';
require_once 'includes/email.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username']);
    $password = $_POST['password'];
    
    // Check for brute force
    if (check_brute_force($_SERVER['REMOTE_ADDR'], $username)) {
        $errors[] = "Too many failed attempts. Please try again in 15 minutes.";
    } else {
        try {
            // Get user
            $stmt = $pdo->prepare("
                SELECT id, username, email, password_hash, is_active, login_attempts 
                FROM users 
                WHERE username = ? OR email = ?
            ");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();
            
            if ($user && $user['is_active'] && password_verify($password, $user['password_hash'])) {
                // Reset login attempts
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET login_attempts = 0, last_login = NOW() 
                    WHERE id = ?
                ");
                $stmt->execute([$user['id']]);
                
                // Generate session token
                $session_token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + SESSION_TIMEOUT);
                
                // Store session
                $stmt = $pdo->prepare("
                    INSERT INTO user_sessions 
                    (user_id, session_token, ip_address, user_agent, expires_at) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $user['id'],
                    $session_token,
                    $_SERVER['REMOTE_ADDR'],
                    $_SERVER['HTTP_USER_AGENT'] ?? '',
                    $expires
                ]);
                
                // Store in session (not yet authenticated - needs MFA)
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['temp_token'] = $session_token;
                $_SESSION['username'] = $user['username'];
                $_SESSION['user_email'] = $user['email'];
                
                log_audit($user['id'], 'LOGIN_ATTEMPT', "User logged in, MFA required from IP: " . $_SERVER['REMOTE_ADDR']);
                
                // Generate OTP
                $otp = generate_otp($user['id']);
                
                if ($otp) {
                    // Send OTP (in test mode, just logs and displays)
                    send_otp_email($user['email'], $user['username'], $otp);
                    
                    // Display OTP on screen in test mode
                    if (defined('DISPLAY_OTP_ON_SCREEN') && DISPLAY_OTP_ON_SCREEN) {
                        $_SESSION['otp_display'] = display_otp_test_overlay($otp, $user['username'], $user['email']);
                    }
                    
                    header("Location: verify_otp.php");
                    exit();
                } else {
                    $errors[] = "Failed to generate OTP. Please try again.";
                }
            } else {
                // Invalid credentials
                record_failed_login($_SERVER['REMOTE_ADDR'], $username);
                
                if ($user && !$user['is_active']) {
                    $errors[] = "Account is disabled. Please contact administrator.";
                } else {
                    $errors[] = "Invalid username or password";
                    
                    // Increment login attempts
                    if ($user) {
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET login_attempts = login_attempts + 1 
                            WHERE id = ?
                        ");
                        $stmt->execute([$user['id']]);
                    }
                }
                
                log_audit($user['id'] ?? 0, 'LOGIN_FAILED', "Failed login attempt for: $username from IP: " . $_SERVER['REMOTE_ADDR']);
            }
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            $errors[] = "Login failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .test-accounts-info {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
        }
        .test-accounts-info h3 {
            margin-top: 0;
            color: white;
        }
        .test-accounts-info ul {
            margin: 10px 0;
            padding-left: 20px;
        }
        .test-accounts-info li {
            margin: 5px 0;
            font-family: monospace;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="auth-container">
            <div class="auth-header">
                <h1>🔐 Secure Login</h1>
                <p>Two-factor authentication required</p>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <p><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    <p><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <h4>Login Error:</h4>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if (defined('TEST_MODE') && TEST_MODE): ?>
            <div class="test-accounts-info">
                <h3>🛠️ Test Mode Active</h3>
                <p>Use these test accounts:</p>
                <ul>
                    <li><strong>Username:</strong> testuser | <strong>Password:</strong> Password123!@#</li>
                    <li><strong>Username:</strong> admin | <strong>Password:</strong> Password123!@#</li>
                    <li><strong>Username:</strong> user1 | <strong>Password:</strong> Password123!@#</li>
                </ul>
                <p style="font-size: 14px; opacity: 0.9;">OTP will be displayed on screen after login.</p>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="username">Username or Email *</label>
                    <input type="text" id="username" name="username" required
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                           class="form-control" autofocus>
                </div>
                
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required
                           class="form-control">
                    <small class="form-text">
                        <a href="#" onclick="alert('Please contact administrator for password reset.'); return false;">
                            Forgot password?
                        </a>
                    </small>
                </div>
                
                <div class="form-group">
                    <div class="form-check">
                        <input type="checkbox" id="remember" name="remember" class="form-check-input">
                        <label for="remember" class="form-check-label">Remember this device</label>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Login with OTP</button>
                
                <div class="auth-footer">
                    <p>Don't have an account? <a href="register.php">Register here</a></p>
                    <p><a href="index.php">← Back to Home</a></p>
                </div>
            </form>
        </div>
    </div>
</body>
</html>