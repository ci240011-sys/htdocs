<?php
require_once 'includes/functions.php';
$user = require_auth();

// Get user stats
$files = get_user_files($user['id']);
$file_count = count($files);
$total_size = array_sum(array_column($files, 'file_size'));

// Get recent activity
global $pdo;
$stmt = $pdo->prepare("
    SELECT action, details, created_at 
    FROM audit_logs 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->execute([$user['id']]);
$recent_activity = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Secure File Storage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            text-align: center;
            border: 1px solid #e9ecef;
        }
        .stat-card h3 {
            margin-top: 0;
            color: #495057;
            font-size: 16px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .stat-number {
            font-size: 42px;
            font-weight: bold;
            color: #007bff;
            margin: 15px 0;
            line-height: 1;
        }
        .stat-desc {
            color: #6c757d;
            font-size: 14px;
        }
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 30px 0;
        }
        .action-btn {
            background: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            color: #495057;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .action-btn:hover {
            border-color: #007bff;
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0,123,255,0.1);
        }
        .action-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }
        .activity-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .activity-table table {
            width: 100%;
            border-collapse: collapse;
        }
        .activity-table th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #e9ecef;
        }
        .activity-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #e9ecef;
            color: #6c757d;
        }
        .activity-table tr:hover {
            background: #f8f9fa;
        }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-error { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <div>
                    <h1>Welcome back, <?php echo htmlspecialchars($user['username']); ?>!</h1>
                    <p class="subtitle">Secure File Storage Dashboard</p>
                </div>
                <div class="header-actions">
                    <a href="upload.php" class="btn btn-primary">
                        📁 Upload File
                    </a>
                    <a href="logout.php" class="btn btn-secondary">
                        Logout
                    </a>
                </div>
            </div>
            
            <nav class="main-nav">
                <a href="dashboard.php" class="nav-link active">Dashboard</a>
                <a href="upload.php" class="nav-link">Upload</a>
                <a href="download.php" class="nav-link">My Files</a>
                <a href="index.php" class="nav-link">Home</a>
            </nav>
        </header>
        
        <main class="main-content">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <p><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></p>
                </div>
            <?php endif; ?>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Files</h3>
                    <div class="stat-number"><?php echo $file_count; ?></div>
                    <p class="stat-desc">Encrypted files stored</p>
                </div>
                
                <div class="stat-card">
                    <h3>Storage Used</h3>
                    <div class="stat-number"><?php echo format_bytes($total_size); ?></div>
                    <p class="stat-desc">Total encrypted storage</p>
                </div>
                
                <div class="stat-card">
                    <h3>Last Login</h3>
                    <div class="stat-number">
                        <?php 
                        $last_login = $user['last_login'] ?? $user['created_at'];
                        echo date('M j', strtotime($last_login)); 
                        ?>
                    </div>
                    <p class="stat-desc"><?php echo date('g:i A', strtotime($last_login)); ?></p>
                </div>
                
                <div class="stat-card">
                    <h3>Account Status</h3>
                    <div class="stat-number">
                        <span style="color: #28a745;">Active</span>
                    </div>
                    <p class="stat-desc">2FA: Enabled</p>
                </div>
            </div>
            
            <div class="quick-actions">
                <a href="upload.php" class="action-btn">
                    <div class="action-icon">📤</div>
                    <h4>Upload File</h4>
                    <p>Encrypt and store new files</p>
                </a>
                
                <a href="download.php" class="action-btn">
                    <div class="action-icon">📥</div>
                    <h4>My Files</h4>
                    <p>View and download files</p>
                </a>
                
                <a href="#" class="action-btn" onclick="alert('Profile settings coming soon!'); return false;">
                    <div class="action-icon">👤</div>
                    <h4>Profile</h4>
                    <p>Account settings</p>
                </a>
                
                <a href="#" class="action-btn" onclick="alert('Security settings coming soon!'); return false;">
                    <div class="action-icon">🔐</div>
                    <h4>Security</h4>
                    <p>2FA and security settings</p>
                </a>
            </div>
            
            <h2 style="margin: 40px 0 20px 0;">Recent Activity</h2>
            
            <div class="activity-table">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Action</th>
                            <th>Details</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_activity)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 30px; color: #6c757d;">
                                    No recent activity
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recent_activity as $activity): 
                                $badge_class = 'badge-info';
                                if (strpos($activity['action'], 'FAILED') !== false) {
                                    $badge_class = 'badge-error';
                                } elseif (strpos($activity['action'], 'SUCCESS') !== false || 
                                         strpos($activity['action'], 'VERIFIED') !== false) {
                                    $badge_class = 'badge-success';
                                } elseif (strpos($activity['action'], 'ATTEMPT') !== false) {
                                    $badge_class = 'badge-warning';
                                }
                            ?>
                            <tr>
                                <td><?php echo date('Y-m-d H:i', strtotime($activity['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($activity['action']); ?></td>
                                <td><?php echo htmlspecialchars(substr($activity['details'], 0, 100)); ?></td>
                                <td><span class="badge <?php echo $badge_class; ?>"><?php echo $badge_class === 'badge-error' ? 'Failed' : 'Success'; ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="security-tips" style="margin-top: 40px; padding: 20px; background: #e3f2fd; border-radius: 10px;">
                <h3>🔒 Security Tips</h3>
                <ul style="margin: 10px 0; padding-left: 20px;">
                    <li>Always log out after your session</li>
                    <li>Never share your OTP with anyone</li>
                    <li>Use strong, unique passwords</li>
                    <li>Keep your encryption passwords secure</li>
                    <li>Regularly review your file access logs</li>
                </ul>
            </div>
        </main>
        
        <footer class="footer">
            <p>Session active for user: <strong><?php echo htmlspecialchars($user['username']); ?></strong></p>
            <p class="footer-links">
                <a href="dashboard.php">Dashboard</a> | 
                <a href="upload.php">Upload</a> | 
                <a href="download.php">Files</a> | 
                <a href="logout.php">Logout</a>
            </p>
        </footer>
    </div>
</body>
</html>