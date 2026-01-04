<?php
require_once 'includes/functions.php';
require_once 'includes/encryption.php';
$user = require_auth();

// Get user's files
$files = get_user_files($user['id']);

// Handle file download
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download_file'])) {
    $file_id = (int)$_POST['file_id'];
    $password = $_POST['decryption_password'];
    
    try {
        // Get file info
        $file = get_file_by_id($file_id, $user['id']);
        
        if (!$file) {
            $_SESSION['error'] = "File not found or access denied";
            header("Location: download.php");
            exit();
        }
        
        // Check if file exists on disk
        $encrypted_file_path = __DIR__ . '/../uploads/' . $file['encrypted_filename'];
        if (!file_exists($encrypted_file_path)) {
            $_SESSION['error'] = "Encrypted file not found on server";
            header("Location: download.php");
            exit();
        }
        
        // Read encrypted data
        $encrypted_data = file_get_contents($encrypted_file_path);
        
        // We need to retrieve the encryption key from somewhere
        // For now, we'll use a simplified approach
        // In a real application, you'd need to store the encrypted key
        
        // For testing, we'll use a dummy key - in production, this needs proper implementation
        $decrypted_data = decrypt_file(
            $encrypted_data,
            '', // This should be the encrypted key from database
            $file['iv'],
            '', // This should be the tag from database
            '', // This should be the key_tag from database
            $password
        );
        
        if ($decrypted_data === false) {
            throw new Exception("Decryption failed - incorrect password");
        }
        
        // Set headers for download
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Disposition: attachment; filename="' . $file['original_filename'] . '"');
        header('Content-Length: ' . strlen($decrypted_data));
        header('Cache-Control: private');
        header('Pragma: private');
        
        // Output the file
        echo $decrypted_data;
        
        // Log the download
        log_audit($user['id'], 'FILE_DOWNLOAD', 
            "File downloaded: {$file['original_filename']} (ID: {$file_id})");
        
        exit();
        
    } catch (Exception $e) {
        error_log("File download failed: " . $e->getMessage());
        $_SESSION['error'] = "Download failed: " . $e->getMessage();
        header("Location: download.php");
        exit();
    }
}

// Handle file deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_file'])) {
    $file_id = (int)$_POST['file_id'];
    
    if (delete_file($file_id, $user['id'])) {
        $_SESSION['success'] = "File deleted successfully";
        header("Location: download.php");
        exit();
    } else {
        $_SESSION['error'] = "Failed to delete file";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Files - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .files-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin: 30px 0;
        }
        .files-table table {
            width: 100%;
            border-collapse: collapse;
        }
        .files-table th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #e9ecef;
        }
        .files-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #e9ecef;
            color: #6c757d;
        }
        .files-table tr:hover {
            background: #f8f9fa;
        }
        .file-icon-cell {
            width: 40px;
            text-align: center;
        }
        .file-icon {
            font-size: 20px;
        }
        .file-actions {
            display: flex;
            gap: 10px;
        }
        .action-btn {
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 14px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .download-btn {
            background: #007bff;
            color: white;
        }
        .download-btn:hover {
            background: #0056b3;
        }
        .delete-btn {
            background: #dc3545;
            color: white;
        }
        .delete-btn:hover {
            background: #c82333;
        }
        .no-files {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }
        .no-files-icon {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <div>
                    <h1>📁 My Files</h1>
                    <p class="subtitle">Download or delete your encrypted files</p>
                </div>
                <div class="header-actions">
                    <a href="dashboard.php" class="btn btn-secondary">← Dashboard</a>
                    <a href="upload.php" class="btn btn-primary">Upload New</a>
                </div>
            </div>
            
            <nav class="main-nav">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="upload.php" class="nav-link">Upload</a>
                <a href="download.php" class="nav-link active">My Files</a>
                <a href="logout.php" class="nav-link">Logout</a>
            </nav>
        </header>
        
        <main class="main-content">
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
            
            <?php if (empty($files)): ?>
                <div class="no-files">
                    <div class="no-files-icon">📂</div>
                    <h3>No files yet</h3>
                    <p>You haven't uploaded any files. Start by uploading your first encrypted file.</p>
                    <a href="upload.php" class="btn btn-primary" style="margin-top: 20px;">
                        📤 Upload Your First File
                    </a>
                </div>
            <?php else: ?>
                <div class="files-summary">
                    <p>You have <strong><?php echo count($files); ?></strong> encrypted files totaling 
                    <strong><?php echo format_bytes(array_sum(array_column($files, 'file_size'))); ?></strong>.</p>
                </div>
                
                <div class="files-table">
                    <table>
                        <thead>
                            <tr>
                                <th class="file-icon-cell"></th>
                                <th>Filename</th>
                                <th>Size</th>
                                <th>Uploaded</th>
                                <th>Type</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($files as $file): 
                                $icon = getFileIcon($file['mime_type'], $file['original_filename']);
                            ?>
                            <tr>
                                <td class="file-icon-cell">
                                    <div class="file-icon"><?php echo $icon; ?></div>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($file['original_filename']); ?></strong>
                                </td>
                                <td><?php echo format_bytes($file['file_size']); ?></td>
                                <td><?php echo date('Y-m-d H:i', strtotime($file['uploaded_at'])); ?></td>
                                <td><?php echo htmlspecialchars($file['mime_type'] ?? 'Unknown'); ?></td>
                                <td>
                                    <div class="file-actions">
                                        <button class="action-btn download-btn" 
                                                onclick="showDownloadModal(<?php echo $file['id']; ?>, '<?php echo addslashes($file['original_filename']); ?>')">
                                            Download
                                        </button>
                                        <button class="action-btn delete-btn" 
                                                onclick="showDeleteModal(<?php echo $file['id']; ?>, '<?php echo addslashes($file['original_filename']); ?>')">
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </main>
        
        <footer class="footer">
            <p>Viewing files for: <strong><?php echo htmlspecialchars($user['username']); ?></strong></p>
            <p class="footer-links">
                <a href="dashboard.php">Dashboard</a> | 
                <a href="upload.php">Upload</a> | 
                <a href="download.php">Files</a> | 
                <a href="logout.php">Logout</a>
            </p>
        </footer>
    </div>
    
    <!-- Download Modal -->
    <div class="modal" id="downloadModal">
        <div class="modal-content">
            <h3>🔓 Download File</h3>
            <p id="downloadFileName"></p>
            <p class="text-muted">Enter the encryption password to decrypt and download this file.</p>
            
            <form method="POST" action="" id="downloadForm">
                <input type="hidden" name="file_id" id="downloadFileId">
                <input type="hidden" name="download_file" value="1">
                
                <div class="form-group">
                    <label for="decryption_password">Encryption Password *</label>
                    <input type="password" id="decryption_password" name="decryption_password" 
                           required class="form-control" autocomplete="off">
                    <small class="form-text">Enter the password you used when uploading this file</small>
                </div>
                
                <div class="form-group" style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary btn-block">
                        🔓 Decrypt & Download
                    </button>
                    <button type="button" class="btn btn-secondary btn-block" 
                            onclick="closeModal('downloadModal')" style="margin-top: 10px;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete Modal -->
    <div class="modal" id="deleteModal">
        <div class="modal-content">
            <h3>🗑️ Delete File</h3>
            <p>Are you sure you want to delete <strong id="deleteFileName"></strong>?</p>
            <p class="text-muted">This action cannot be undone. The encrypted file will be permanently deleted.</p>
            
            <form method="POST" action="" id="deleteForm">
                <input type="hidden" name="file_id" id="deleteFileId">
                <input type="hidden" name="delete_file" value="1">
                
                <div class="form-group" style="margin-top: 20px;">
                    <button type="submit" class="btn btn-danger btn-block">
                        🗑️ Yes, Delete Permanently
                    </button>
                    <button type="button" class="btn btn-secondary btn-block" 
                            onclick="closeModal('deleteModal')" style="margin-top: 10px;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
    function getFileIcon(mimeType, fileName) {
        const extension = fileName.split('.').pop().toLowerCase();
        
        if (mimeType && mimeType.includes('image')) return '🖼️';
        if (mimeType && mimeType.includes('pdf')) return '📕';
        if (mimeType && mimeType.includes('word') || extension === 'doc' || extension === 'docx') return '📝';
        if (mimeType && mimeType.includes('excel') || extension === 'xls' || extension === 'xlsx') return '📊';
        if (mimeType && mimeType.includes('zip') || extension === 'rar' || extension === '7z') return '🗜️';
        if (mimeType && mimeType.includes('text') || extension === 'txt') return '📄';
        
        return '📁';
    }
    
    function showDownloadModal(fileId, fileName) {
        document.getElementById('downloadFileName').textContent = fileName;
        document.getElementById('downloadFileId').value = fileId;
        document.getElementById('downloadModal').style.display = 'flex';
        document.getElementById('decryption_password').focus();
    }
    
    function showDeleteModal(fileId, fileName) {
        document.getElementById('deleteFileName').textContent = fileName;
        document.getElementById('deleteFileId').value = fileId;
        document.getElementById('deleteModal').style.display = 'flex';
    }
    
    function closeModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
    }
    
    // Close modal when clicking outside
    window.addEventListener('click', function(event) {
        const downloadModal = document.getElementById('downloadModal');
        const deleteModal = document.getElementById('deleteModal');
        
        if (event.target === downloadModal) {
            closeModal('downloadModal');
        }
        if (event.target === deleteModal) {
            closeModal('deleteModal');
        }
    });
    
    // Handle download form submission
    document.getElementById('downloadForm').addEventListener('submit', function(e) {
        const password = document.getElementById('decryption_password').value;
        if (!password) {
            e.preventDefault();
            alert('Please enter the encryption password');
            return;
        }
        
        // Show loading state
        const submitBtn = this.querySelector('button[type="submit"]');
        submitBtn.innerHTML = '⏳ Decrypting...';
        submitBtn.disabled = true;
    });
    </script>
</body>
</html>