<?php
require_once 'includes/functions.php';
require_once 'includes/encryption.php';
$user = require_auth();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if file was uploaded
    if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = "Please select a file to upload";
    } elseif (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['file'];
        $password = $_POST['encryption_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate passwords
        if (empty($password)) {
            $errors[] = "Encryption password is required";
        } elseif ($password !== $confirm_password) {
            $errors[] = "Encryption passwords do not match";
        } elseif (strlen($password) < 8) {
            $errors[] = "Encryption password must be at least 8 characters";
        }
        
        // Validate file
        if (empty($errors)) {
            $file_errors = validate_file_upload($file);
            if (!empty($file_errors)) {
                $errors = array_merge($errors, $file_errors);
            }
        }
        
        // Process upload
        if (empty($errors)) {
            try {
                // Save and encrypt file
                $file_info = save_encrypted_file($user['id'], $file['name'], $file, $password);
                
                // Log the upload
                log_audit($user['id'], 'FILE_UPLOAD', 
                    "File uploaded: {$file['name']} ({$file_info['encrypted_filename']}), Size: " . format_bytes($file['size']));
                
                // Send notification (in test mode, just logs)
                require_once 'includes/email.php';
                send_file_upload_notification($user['email'], $user['username'], $file['name']);
                
                $success = "File '{$file['name']}' uploaded and encrypted successfully!";
                $_SESSION['success'] = $success;
                header("Location: dashboard.php");
                exit();
                
            } catch (Exception $e) {
                error_log("File upload failed: " . $e->getMessage());
                $errors[] = "File upload failed: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload File - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .upload-area {
            border: 3px dashed #007bff;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
            background: #f8f9fa;
            margin: 30px 0;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .upload-area:hover {
            background: #e9ecef;
            border-color: #0056b3;
        }
        .upload-area.drag-over {
            background: #d4edda;
            border-color: #28a745;
        }
        .upload-icon {
            font-size: 64px;
            margin-bottom: 20px;
            color: #007bff;
        }
        .file-preview {
            margin: 20px 0;
            padding: 20px;
            background: white;
            border-radius: 10px;
            border: 1px solid #e9ecef;
        }
        .file-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .file-icon {
            font-size: 32px;
        }
        .file-details h4 {
            margin: 0 0 5px 0;
        }
        .file-details p {
            margin: 0;
            color: #6c757d;
            font-size: 14px;
        }
        .encryption-note {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <div>
                    <h1>📤 Upload File</h1>
                    <p class="subtitle">Encrypt and securely store your files</p>
                </div>
                <div class="header-actions">
                    <a href="dashboard.php" class="btn btn-secondary">← Dashboard</a>
                    <a href="download.php" class="btn btn-secondary">My Files</a>
                </div>
            </div>
            
            <nav class="main-nav">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="upload.php" class="nav-link active">Upload</a>
                <a href="download.php" class="nav-link">My Files</a>
                <a href="logout.php" class="nav-link">Logout</a>
            </nav>
        </header>
        
        <main class="main-content">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <h4>Upload Errors:</h4>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <p><?php echo htmlspecialchars($success); ?></p>
                </div>
            <?php endif; ?>
            
            <div class="upload-info">
                <h2>Secure File Upload</h2>
                <p>Your files are encrypted with AES-256-GCM before storage. You'll need the encryption password to download them.</p>
                
                <div class="encryption-note">
                    <strong>⚠️ Important:</strong> Remember your encryption password! 
                    <ul style="margin: 10px 0 0 0; padding-left: 20px;">
                        <li>We don't store your encryption password</li>
                        <li>If you lose the password, you cannot decrypt the file</li>
                        <li>Store your password in a secure password manager</li>
                    </ul>
                </div>
            </div>
            
            <form method="POST" action="" enctype="multipart/form-data" id="uploadForm">
                <!-- File Upload Area -->
                <div class="upload-area" id="uploadArea">
                    <div class="upload-icon">📁</div>
                    <h3>Drag & Drop your files here</h3>
                    <p>or click to browse</p>
                    <p class="text-muted" style="margin-top: 10px;">
                        Maximum file size: <?php echo format_bytes(MAX_FILE_SIZE); ?> <br>
                        Supported formats: <?php echo implode(', ', array_values(ALLOWED_MIME_TYPES)); ?>
                    </p>
                    <input type="file" name="file" id="fileInput" style="display: none;" 
                           onchange="handleFileSelect(event)" required>
                </div>
                
                <!-- File Preview -->
                <div class="file-preview" id="filePreview" style="display: none;">
                    <div class="file-info">
                        <div class="file-icon" id="fileIcon">📄</div>
                        <div class="file-details">
                            <h4 id="fileName"></h4>
                            <p id="fileSize"></p>
                            <p id="fileType"></p>
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="removeFile()">
                        Remove
                    </button>
                </div>
                
                <!-- Encryption Password -->
                <div class="form-section" style="margin: 30px 0;">
                    <h3>Encryption Password</h3>
                    <p>This password will be used to encrypt your file. Keep it secure!</p>
                    
                    <div class="form-group">
                        <label for="encryption_password">Encryption Password *</label>
                        <input type="password" id="encryption_password" name="encryption_password" 
                               required minlength="8" class="form-control">
                        <small class="form-text">Minimum 8 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Encryption Password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" 
                               required minlength="8" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-fill" id="encryptionStrengthFill"></div>
                            </div>
                            <div class="strength-text" id="encryptionStrengthText">Password strength</div>
                        </div>
                    </div>
                </div>
                
                <!-- Submit Button -->
                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block" id="uploadBtn" disabled>
                        🔒 Encrypt & Upload File
                    </button>
                    <p class="text-muted" style="text-align: center; margin-top: 10px;">
                        The encryption process may take a moment depending on file size.
                    </p>
                </div>
            </form>
            
            <div class="security-features" style="margin-top: 40px; padding: 20px; background: #f8f9fa; border-radius: 10px;">
                <h3>🔒 Security Features</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px;">
                    <div>
                        <h4>AES-256-GCM</h4>
                        <p>Military-grade encryption with authenticated encryption</p>
                    </div>
                    <div>
                        <h4>Zero Knowledge</h4>
                        <p>We never see your encryption passwords or file contents</p>
                    </div>
                    <div>
                        <h4>Secure Storage</h4>
                        <p>Encrypted files stored with unique keys and IVs</p>
                    </div>
                    <div>
                        <h4>Audit Trail</h4>
                        <p>All uploads and downloads are logged</p>
                    </div>
                </div>
            </div>
        </main>
        
        <footer class="footer">
            <p>Uploading as: <strong><?php echo htmlspecialchars($user['username']); ?></strong></p>
            <p class="footer-links">
                <a href="dashboard.php">Dashboard</a> | 
                <a href="upload.php">Upload</a> | 
                <a href="download.php">Files</a> | 
                <a href="logout.php">Logout</a>
            </p>
        </footer>
    </div>
    
    <script>
    // Drag and drop functionality
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('fileInput');
    const filePreview = document.getElementById('filePreview');
    const uploadBtn = document.getElementById('uploadBtn');
    
    uploadArea.addEventListener('click', () => fileInput.click());
    
    uploadArea.addEventListener('dragover', (e) => {
        e.preventDefault();
        uploadArea.classList.add('drag-over');
    });
    
    uploadArea.addEventListener('dragleave', () => {
        uploadArea.classList.remove('drag-over');
    });
    
    uploadArea.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadArea.classList.remove('drag-over');
        
        if (e.dataTransfer.files.length) {
            fileInput.files = e.dataTransfer.files;
            handleFileSelect({ target: fileInput });
        }
    });
    
    function handleFileSelect(event) {
        const file = event.target.files[0];
        if (!file) return;
        
        // Check file size
        if (file.size > <?php echo MAX_FILE_SIZE; ?>) {
            alert(`File too large! Maximum size is <?php echo format_bytes(MAX_FILE_SIZE); ?>`);
            return;
        }
        
        // Update preview
        document.getElementById('fileName').textContent = file.name;
        document.getElementById('fileSize').textContent = formatFileSize(file.size);
        document.getElementById('fileType').textContent = file.type || 'Unknown type';
        
        // Set file icon based on type
        const icon = getFileIcon(file.type, file.name);
        document.getElementById('fileIcon').textContent = icon;
        
        // Show preview and enable upload button
        filePreview.style.display = 'block';
        uploadBtn.disabled = false;
    }
    
    function removeFile() {
        fileInput.value = '';
        filePreview.style.display = 'none';
        uploadBtn.disabled = true;
    }
    
    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }
    
    function getFileIcon(mimeType, fileName) {
        const extension = fileName.split('.').pop().toLowerCase();
        
        if (mimeType.includes('image')) return '🖼️';
        if (mimeType.includes('pdf')) return '📕';
        if (mimeType.includes('word') || extension === 'doc' || extension === 'docx') return '📝';
        if (mimeType.includes('excel') || extension === 'xls' || extension === 'xlsx') return '📊';
        if (mimeType.includes('zip') || extension === 'rar' || extension === '7z') return '🗜️';
        if (mimeType.includes('text') || extension === 'txt') return '📄';
        
        return '📁';
    }
    
    // Encryption password strength indicator
    const encryptionPassword = document.getElementById('encryption_password');
    const encryptionStrengthFill = document.getElementById('encryptionStrengthFill');
    const encryptionStrengthText = document.getElementById('encryptionStrengthText');
    
    encryptionPassword.addEventListener('input', function() {
        const password = this.value;
        let strength = 0;
        
        // Length check
        if (password.length >= 8) strength += 25;
        if (password.length >= 12) strength += 15;
        
        // Character type checks
        if (/[a-z]/.test(password)) strength += 15;
        if (/[A-Z]/.test(password)) strength += 15;
        if (/[0-9]/.test(password)) strength += 15;
        if (/[^A-Za-z0-9]/.test(password)) strength += 15;
        
        // Cap at 100
        strength = Math.min(strength, 100);
        
        // Update display
        encryptionStrengthFill.style.width = strength + '%';
        
        // Update text and color
        if (strength < 25) {
            encryptionStrengthFill.style.backgroundColor = '#dc3545';
            encryptionStrengthText.textContent = 'Very Weak';
        } else if (strength < 50) {
            encryptionStrengthFill.style.backgroundColor = '#fd7e14';
            encryptionStrengthText.textContent = 'Weak';
        } else if (strength < 75) {
            encryptionStrengthFill.style.backgroundColor = '#ffc107';
            encryptionStrengthText.textContent = 'Fair';
        } else if (strength < 90) {
            encryptionStrengthFill.style.backgroundColor = '#28a745';
            encryptionStrengthText.textContent = 'Good';
        } else {
            encryptionStrengthFill.style.backgroundColor = '#20c997';
            encryptionStrengthText.textContent = 'Strong';
        }
    });
    
    // Confirm password validation
    const confirmPassword = document.getElementById('confirm_password');
    confirmPassword.addEventListener('input', function() {
        const password = encryptionPassword.value;
        const confirm = this.value;
        
        if (confirm && password !== confirm) {
            this.style.borderColor = '#dc3545';
        } else {
            this.style.borderColor = '#28a745';
        }
    });
    
    // Form validation before submit
    document.getElementById('uploadForm').addEventListener('submit', function(e) {
        const file = fileInput.files[0];
        const password = encryptionPassword.value;
        const confirm = confirmPassword.value;
        
        if (!file) {
            e.preventDefault();
            alert('Please select a file to upload');
            return;
        }
        
        if (!password) {
            e.preventDefault();
            alert('Please enter an encryption password');
            return;
        }
        
        if (password !== confirm) {
            e.preventDefault();
            alert('Encryption passwords do not match');
            return;
        }
        
        if (password.length < 8) {
            e.preventDefault();
            alert('Encryption password must be at least 8 characters');
            return;
        }
        
        // Show loading state
        uploadBtn.innerHTML = '⏳ Encrypting...';
        uploadBtn.disabled = true;
    });
    </script>
</body>
</html>