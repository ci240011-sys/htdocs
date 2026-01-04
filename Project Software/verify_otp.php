<?php
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['temp_token'])) {
    header("Location: login.php");
    exit();
}

$errors = [];
$success = '';

// Display OTP from session if exists
if (isset($_SESSION['otp_display'])) {
    echo $_SESSION['otp_display'];
    unset($_SESSION['otp_display']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $otp = sanitize_input($_POST['otp']);
    
    if (strlen($otp) === 6 && ctype_digit($otp)) {
        if (verify_otp($_SESSION['user_id'], $otp)) {
            // OTP verified, set session as authenticated
            $_SESSION['session_token'] = $_SESSION['temp_token'];
            unset($_SESSION['temp_token']);
            $_SESSION['last_activity'] = time();
            
            log_audit($_SESSION['user_id'], 'MFA_VERIFIED', "MFA verification successful");
            
            $_SESSION['success'] = "Login successful! Welcome to Secure File Storage.";
            header("Location: dashboard.php");
            exit();
        } else {
            $errors[] = "Invalid or expired OTP";
            log_audit($_SESSION['user_id'], 'MFA_FAILED', "Failed MFA attempt with OTP: $otp");
        }
    } else {
        $errors[] = "Invalid OTP format. Must be 6 digits.";
    }
}

// Resend OTP
if (isset($_GET['resend'])) {
    $otp = generate_otp($_SESSION['user_id']);
    
    if ($otp) {
        // Send OTP again
        require_once 'includes/email.php';
        send_otp_email($_SESSION['user_email'], $_SESSION['username'], $otp);
        
        // Display OTP on screen in test mode
        if (defined('DISPLAY_OTP_ON_SCREEN') && DISPLAY_OTP_ON_SCREEN) {
            echo display_otp_test_overlay($otp, $_SESSION['username'], $_SESSION['user_email']);
        }
        
        $success = "New OTP has been generated and " . (defined('TEST_MODE') && TEST_MODE ? 'displayed on screen' : 'sent to your email');
    } else {
        $errors[] = "Failed to generate new OTP";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .otp-input-container {
            text-align: center;
            margin: 30px 0;
        }
        .otp-input {
            width: 50px;
            height: 70px;
            margin: 0 5px;
            font-size: 32px;
            text-align: center;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            font-weight: bold;
        }
        .otp-input:focus {
            border-color: #007bff;
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
        }
        .timer {
            font-size: 18px;
            margin: 20px 0;
            color: #666;
        }
        .timer.expiring {
            color: #dc3545;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="auth-container">
            <div class="auth-header">
                <h1>🔑 Two-Factor Authentication</h1>
                <p>Enter the 6-digit code to continue</p>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <p><?php echo $success; ?></p>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <h4>Verification Error:</h4>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <div class="otp-instructions">
                <p>For security, we've sent a One-Time Password to:</p>
                <p class="user-email">
                    <strong><?php echo htmlspecialchars($_SESSION['user_email'] ?? 'your email'); ?></strong>
                </p>
                <p>Please enter the 6-digit code below:</p>
            </div>
            
            <form method="POST" action="" class="auth-form">
                <div class="otp-input-container">
                    <?php for ($i = 1; $i <= 6; $i++): ?>
                        <input type="text" 
                               name="otp[]" 
                               maxlength="1" 
                               class="otp-input" 
                               data-index="<?php echo $i; ?>"
                               oninput="moveToNext(this)"
                               onkeydown="handleBackspace(event, this)">
                    <?php endfor; ?>
                    <input type="hidden" id="otp-combined" name="otp">
                </div>
                
                <div class="timer" id="otpTimer">
                    OTP expires in: <span id="timeRemaining">05:00</span>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block" id="verifyBtn">
                    ✅ Verify & Continue
                </button>
                
                <div class="auth-footer">
                    <p>Didn't receive the code? 
                        <a href="verify_otp.php?resend=true" id="resendLink">
                            Resend OTP
                        </a>
                        <span id="resendTimer" style="display: none;">
                            (Available in <span id="resendTime">60</span>s)
                        </span>
                    </p>
                    <p><a href="logout.php">← Use different account</a></p>
                </div>
            </form>
            
            <?php if (defined('TEST_MODE') && TEST_MODE): ?>
            <div class="test-mode-hint">
                <h4>💡 Testing Hint:</h4>
                <p>In test mode, OTP is displayed on screen. Check the yellow box in the bottom-right corner.</p>
                <?php if (isset($_SESSION['test_otp'])): ?>
                    <p><strong>Current Test OTP:</strong> 
                        <code style="font-size: 20px; letter-spacing: 3px;">
                            <?php echo $_SESSION['test_otp']; ?>
                        </code>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
    // Combine OTP digits into hidden input
    function combineOTP() {
        const inputs = document.querySelectorAll('.otp-input');
        let otp = '';
        inputs.forEach(input => {
            otp += input.value;
        });
        document.getElementById('otp-combined').value = otp;
    }
    
    // Move to next input on digit entry
    function moveToNext(input) {
        combineOTP();
        
        if (input.value.length === 1) {
            const next = input.nextElementSibling;
            if (next && next.classList.contains('otp-input')) {
                next.focus();
            }
        }
        
        // Check if all digits are filled
        const inputs = document.querySelectorAll('.otp-input');
        const allFilled = Array.from(inputs).every(i => i.value.length === 1);
        if (allFilled) {
            document.getElementById('verifyBtn').focus();
        }
    }
    
    // Handle backspace
    function handleBackspace(event, input) {
        if (event.key === 'Backspace' && input.value.length === 0) {
            const prev = input.previousElementSibling;
            if (prev && prev.classList.contains('otp-input')) {
                prev.focus();
                prev.value = '';
            }
        }
        combineOTP();
    }
    
    // Initialize OTP input
    document.addEventListener('DOMContentLoaded', function() {
        const inputs = document.querySelectorAll('.otp-input');
        inputs[0].focus();
        
        // Combine OTP on any input
        inputs.forEach(input => {
            input.addEventListener('input', () => combineOTP());
        });
        
        // Auto-submit when all digits are filled (optional)
        inputs[inputs.length - 1].addEventListener('input', function() {
            const allFilled = Array.from(inputs).every(i => i.value.length === 1);
            if (allFilled) {
                setTimeout(() => {
                    document.querySelector('form').submit();
                }, 500);
            }
        });
    });
    
    // OTP Timer
    let timeLeft = 300; // 5 minutes in seconds
    const timerElement = document.getElementById('timeRemaining');
    const timerContainer = document.getElementById('otpTimer');
    
    function updateTimer() {
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        timerElement.textContent = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        
        if (timeLeft <= 60) {
            timerContainer.classList.add('expiring');
        }
        
        if (timeLeft <= 0) {
            clearInterval(timerInterval);
            timerElement.textContent = 'EXPIRED';
            // Optionally disable the verify button
            document.getElementById('verifyBtn').disabled = true;
        }
        
        timeLeft--;
    }
    
    const timerInterval = setInterval(updateTimer, 1000);
    
    // Resend timer
    let resendTime = 60;
    const resendLink = document.getElementById('resendLink');
    const resendTimer = document.getElementById('resendTimer');
    const resendTimeElement = document.getElementById('resendTime');
    
    function updateResendTimer() {
        resendTime--;
        resendTimeElement.textContent = resendTime;
        
        if (resendTime <= 0) {
            clearInterval(resendTimerInterval);
            resendLink.style.display = 'inline';
            resendTimer.style.display = 'none';
        }
    }
    
    // Initially hide resend link for 60 seconds
    resendLink.style.display = 'none';
    resendTimer.style.display = 'inline';
    const resendTimerInterval = setInterval(updateResendTimer, 1000);
    </script>
</body>
</html>