<?php
/**
 * File encryption/decryption functions
 */

/**
 * Encrypt file using AES-256-GCM
 */
function encrypt_file($input_path, $password) {
    // Validate file exists
    if (!file_exists($input_path)) {
        throw new Exception("File does not exist: $input_path");
    }
    
    // Generate random key and IV
    $key = openssl_random_pseudo_bytes(32); // 256-bit key
    $iv_length = openssl_cipher_iv_length('aes-256-gcm');
    $iv = openssl_random_pseudo_bytes($iv_length);
    
    // Read file content
    $file_content = file_get_contents($input_path);
    if ($file_content === false) {
        throw new Exception("Failed to read file");
    }
    
    // Encrypt file content
    $encrypted = openssl_encrypt(
        $file_content,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    
    if ($encrypted === false) {
        throw new Exception("Encryption failed: " . openssl_error_string());
    }
    
    // Derive key encryption key from password
    $key_encryption_key = hash_pbkdf2(
        'sha256',
        $password,
        $iv,
        KEY_DERIVATION_ITERATIONS,
        32,
        true
    );
    
    // Encrypt the file encryption key
    $encrypted_key = openssl_encrypt(
        $key,
        'aes-256-gcm',
        $key_encryption_key,
        OPENSSL_RAW_DATA,
        $iv,
        $key_tag
    );
    
    if ($encrypted_key === false) {
        throw new Exception("Key encryption failed: " . openssl_error_string());
    }
    
    // Return all components needed for decryption
    return [
        'encrypted_data' => $encrypted,
        'encrypted_key' => base64_encode($encrypted_key),
        'iv' => base64_encode($iv),
        'tag' => base64_encode($tag),
        'key_tag' => base64_encode($key_tag)
    ];
}

/**
 * Decrypt file using password
 */
function decrypt_file($encrypted_data, $encrypted_key, $iv, $tag, $key_tag, $password) {
    // Decode base64 components
    $encrypted_key = base64_decode($encrypted_key);
    $iv = base64_decode($iv);
    $tag = base64_decode($tag);
    $key_tag = base64_decode($key_tag);
    
    // Derive key encryption key from password
    $key_encryption_key = hash_pbkdf2(
        'sha256',
        $password,
        $iv,
        KEY_DERIVATION_ITERATIONS,
        32,
        true
    );
    
    // Decrypt the file encryption key
    $key = openssl_decrypt(
        $encrypted_key,
        'aes-256-gcm',
        $key_encryption_key,
        OPENSSL_RAW_DATA,
        $iv,
        $key_tag
    );
    
    if ($key === false) {
        throw new Exception("Key decryption failed - incorrect password: " . openssl_error_string());
    }
    
    // Decrypt file content
    $decrypted = openssl_decrypt(
        $encrypted_data,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    
    if ($decrypted === false) {
        throw new Exception("File decryption failed: " . openssl_error_string());
    }
    
    return $decrypted;
}

/**
 * Save encrypted file components to database and disk
 */
function save_encrypted_file($user_id, $original_filename, $file_data, $password) {
    global $pdo;
    
    try {
        // Generate unique filename
        $encrypted_filename = generate_random_string(32) . '.enc';
        $upload_dir = __DIR__ . '/../uploads/';
        
        // Ensure upload directory exists
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
            file_put_contents($upload_dir . '.htaccess', "Order Deny,Allow\nDeny from all");
            file_put_contents($upload_dir . 'index.php', '<?php header("HTTP/1.0 403 Forbidden"); exit(); ?>');
        }
        
        // Encrypt the file
        $encryption_result = encrypt_file($file_data['tmp_name'], $password);
        
        // Save encrypted data to disk
        $file_path = $upload_dir . $encrypted_filename;
        file_put_contents($file_path, $encryption_result['encrypted_data'], LOCK_EX);
        
        // Get file info
        $file_size = filesize($file_path);
        $mime_type = mime_content_type($file_data['tmp_name']);
        
        // Hash the password for storage (not the actual password)
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Save to database
        $stmt = $pdo->prepare("
            INSERT INTO files 
            (user_id, original_filename, encrypted_filename, file_size, mime_type, iv, encryption_key_hash) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $user_id,
            $original_filename,
            $encrypted_filename,
            $file_size,
            $mime_type,
            $encryption_result['iv'],
            $password_hash
        ]);
        
        // Return file info
        return [
            'id' => $pdo->lastInsertId(),
            'encrypted_filename' => $encrypted_filename,
            'iv' => $encryption_result['iv'],
            'encrypted_key' => $encryption_result['encrypted_key'],
            'tag' => $encryption_result['tag'],
            'key_tag' => $encryption_result['key_tag'],
            'file_path' => $file_path
        ];
        
    } catch (Exception $e) {
        error_log("Save encrypted file failed: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Download and decrypt file
 */
function download_file($file_id, $user_id, $password) {
    global $pdo;
    
    try {
        // Get file info from database
        $stmt = $pdo->prepare("
            SELECT f.*, u.username 
            FROM files f
            JOIN users u ON f.user_id = u.id
            WHERE f.id = ? AND f.user_id = ?
        ");
        $stmt->execute([$file_id, $user_id]);
        $file = $stmt->fetch();
        
        if (!$file) {
            throw new Exception("File not found or access denied");
        }
        
        // Read encrypted file from disk
        $encrypted_file_path = __DIR__ . '/../uploads/' . $file['encrypted_filename'];
        if (!file_exists($encrypted_file_path)) {
            throw new Exception("Encrypted file not found on disk");
        }
        
        $encrypted_data = file_get_contents($encrypted_file_path);
        
        // Decrypt the file
        $decrypted_data = decrypt_file(
            $encrypted_data,
            $file['encrypted_key'] ?? '', // We need to store this somewhere
            $file['iv'],
            $file['tag'] ?? '', // We need to store this too
            $file['key_tag'] ?? '', // And this
            $password
        );
        
        return [
            'data' => $decrypted_data,
            'filename' => $file['original_filename'],
            'mime_type' => $file['mime_type'],
            'file_size' => strlen($decrypted_data)
        ];
        
    } catch (Exception $e) {
        error_log("Download file failed: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Validate file upload
 */
function validate_file_upload($file) {
    $errors = [];
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "File upload failed with error code: " . $file['error'];
        return $errors;
    }
    
    // Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = "File size exceeds maximum limit of " . format_bytes(MAX_FILE_SIZE);
    }
    
    // Check if file is empty
    if ($file['size'] === 0) {
        $errors[] = "File is empty";
    }
    
    // Check MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!array_key_exists($mime_type, ALLOWED_MIME_TYPES)) {
        $errors[] = "File type not allowed. Allowed types: " . 
                   implode(', ', array_keys(ALLOWED_MIME_TYPES));
    }
    
    // Check filename for malicious content
    $filename = basename($file['name']);
    if (preg_match('/[^\w\s\-\.]/', $filename)) {
        $errors[] = "Filename contains invalid characters";
    }
    
    return $errors;
}
?>