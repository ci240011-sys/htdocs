<?php
require_once 'includes/functions.php';

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username']);
    $email = sanitize_input($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = "Username must be between 3 and 50 characters";
    }
    
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores";
    }
    
    if (!validate_email($email)) {
        $errors[] = "Invalid email address";
    }
    
    // Password validation
    if (strlen($password) < 12) {
        $errors[] = "Password must be at least 12 characters";
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    }
    
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    }
    
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must contain at least one number";
    }
    
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = "Password must contain at least one special character";
    }
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match";
    }
    
    if (empty($errors)) {
        try {
            // Check if username or email already exists
            if (user_exists($username, $email)) {
                $errors[] = "Username or email already exists";
            } else {
                // Create user
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash) 
                    VALUES (?, ?, ?)
                ");
                
                $stmt->execute([$username, $email, $password_hash]);
                $user_id = $pdo->lastInsertId();
                
                // Log the registration
                log_audit($user_id, 'REGISTER', "User registered: $username ($email)");
                
                // Send welcome email (in test mode, just logs)
                require_once 'includes/email.php';
                send_welcome_email($email, $username);
                
                $_SESSION['success'] = "Registration successful! You can now login.";
                header("Location: login.php");
                exit();
            }
        } catch (Exception $e) {
            error_log("Registration error: " . $e->getMessage());
            $errors[] = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <div class="auth-container">
            <div class="auth-header">
                <h1>Create Account</h1>
                <p>Join Secure File Storage to protect your files</p>
            </div>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <h4>Registration Errors:</h4>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" required 
                           minlength="3" maxlength="50"
                           pattern="[a-zA-Z0-9_]+"
                           title="Only letters, numbers, and underscores allowed"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                           class="form-control">
                    <small class="form-text">3-50 characters, letters, numbers, and underscores only</small>
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           class="form-control">
                    <small class="form-text">We'll use this for OTP verification</small>
                </div>
                
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required 
                           minlength="12"
                           pattern="^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{12,}$"
                           title="At least 12 characters with uppercase, lowercase, number, and special character"
                           class="form-control">
                    <small class="form-text">Minimum 12 characters with uppercase, lowercase, number, and special character</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required 
                           minlength="12"
                           class="form-control">
                </div>
                
                <div class="form-group">
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <div class="strength-text" id="strengthText">Password strength</div>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Create Account</button>
                
                <div class="auth-footer">
                    <p>Already have an account? <a href="login.php">Login here</a></p>
                    <p><a href="index.php">← Back to Home</a></p>
                </div>
            </form>
        </div>
    </div>
    
    <script>
    // Password strength indicator
    const passwordInput = document.getElementById('password');
    const strengthFill = document.getElementById('strengthFill');
    const strengthText = document.getElementById('strengthText');
    
    passwordInput.addEventListener('input', function() {
        const password = this.value;
        let strength = 0;
        
        // Length check
        if (password.length >= 12) strength += 25;
        
        // Character type checks
        if (/[a-z]/.test(password)) strength += 25;
        if (/[A-Z]/.test(password)) strength += 25;
        if (/[0-9]/.test(password)) strength += 12.5;
        if (/[^A-Za-z0-9]/.test(password)) strength += 12.5;
        
        // Cap at 100
        strength = Math.min(strength, 100);
        
        // Update display
        strengthFill.style.width = strength + '%';
        
        // Update text and color
        if (strength < 25) {
            strengthFill.style.backgroundColor = '#dc3545';
            strengthText.textContent = 'Very Weak';
        } else if (strength < 50) {
            strengthFill.style.backgroundColor = '#fd7e14';
            strengthText.textContent = 'Weak';
        } else if (strength < 75) {
            strengthFill.style.backgroundColor = '#ffc107';
            strengthText.textContent = 'Fair';
        } else if (strength < 90) {
            strengthFill.style.backgroundColor = '#28a745';
            strengthText.textContent = 'Good';
        } else {
            strengthFill.style.backgroundColor = '#20c997';
            strengthText.textContent = 'Strong';
        }
    });
    
    // Confirm password validation
    const confirmInput = document.getElementById('confirm_password');
    confirmInput.addEventListener('input', function() {
        const password = passwordInput.value;
        const confirm = this.value;
        
        if (confirm && password !== confirm) {
            this.style.borderColor = '#dc3545';
        } else {
            this.style.borderColor = '#28a745';
        }
    });
    </script>
</body>
</html>