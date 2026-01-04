<?php
// Create necessary directories
$directories = [
    'logs',
    'uploads',
    'includes'
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
        echo "Created directory: $dir<br>";
        
        // Create .htaccess for security in uploads and logs
        if ($dir === 'uploads' || $dir === 'logs') {
            file_put_contents("$dir/.htaccess", "Order Deny,Allow\nDeny from all");
            echo "Created .htaccess in $dir<br>";
        }
    } else {
        echo "Directory exists: $dir<br>";
    }
}

// Create index.php files to prevent directory listing
file_put_contents('logs/index.php', '<?php header("HTTP/1.0 403 Forbidden"); exit(); ?>');
file_put_contents('uploads/index.php', '<?php header("HTTP/1.0 403 Forbidden"); exit(); ?>');

echo "Directories created successfully!";
?>