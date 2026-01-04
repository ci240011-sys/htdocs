<?php
require_once 'includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>🔐 Secure File Storage</h1>
            <p class="subtitle">Military-grade encryption for your files with multi-factor authentication</p>
        </header>
        
        <main class="main-content">
            <div class="hero-section">
                <h2>Protect Your Files with AES-256 Encryption</h2>
                <p>Upload, encrypt, and securely store your files with end-to-end encryption and two-factor authentication.</p>
                
                <div class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon">🔒</div>
                        <h3>AES-256-GCM Encryption</h3>
                        <p>Military-grade encryption for maximum security</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">📧</div>
                        <h3>Two-Factor Authentication</h3>
                        <p>OTP-based MFA for added account security</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">📁</div>
                        <h3>Secure File Storage</h3>
                        <p>Encrypted file storage with access control</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">📊</div>
                        <h3>Audit Logging</h3>
                        <p>Comprehensive audit trail of all activities</p>
                    </div>
                </div>
                
                <div class="cta-buttons">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <a href="dashboard.php" class="btn btn-primary">Go to Dashboard</a>
                        <a href="logout.php" class="btn btn-secondary">Logout</a>
                    <?php else: ?>
                        <a href="register.php" class="btn btn-primary">Get Started - Register</a>
                        <a href="login.php" class="btn btn-secondary">Login to Account</a>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (defined('TEST_MODE') && TEST_MODE): ?>
            <div class="test-mode-banner">
                <strong>🛠️ TEST MODE ACTIVE</strong>
                <p>OTP codes are displayed on screen. Test accounts are pre-configured.</p>
                <div class="test-accounts">
                    <h4>Test Accounts:</h4>
                    <ul>
                        <li><strong>Username:</strong> testuser | <strong>Password:</strong> Password123!@#</li>
                        <li><strong>Username:</strong> admin | <strong>Password:</strong> Password123!@#</li>
                        <li><strong>Username:</strong> user1 | <strong>Password:</strong> Password123!@#</li>
                    </ul>
                </div>
            </div>
            <?php endif; ?>
        </main>
        
        <footer class="footer">
            <p>Secure File Storage &copy; <?php echo date('Y'); ?> | All rights reserved</p>
            <p class="footer-links">
                <a href="login.php">Login</a> | 
                <a href="register.php">Register</a> | 
                <a href="dashboard.php">Dashboard</a>
            </p>
        </footer>
    </div>
</body>
</html>