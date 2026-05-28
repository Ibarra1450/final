<?php
require_once 'functions.php';
requireRole('admin');

// --- NEW CODE: Log this specific admin entry/visit ---
// To prevent recording log data on form POST updates or page redirects, only insert on a clean GET request
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $adminId = $_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null;
    if ($adminId) {
        $logStmt = $pdo->prepare("INSERT INTO admin_entries (admin_id) VALUES (?)");
        $logStmt->execute([$adminId]);
    }
}

// --- NEW CODE: Handle Finish and Ignore Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['comment_id'])) {
    $commentId = (int)$_POST['comment_id'];
    $action = $_POST['action'];

    if (in_array($action, ['finish', 'ignore'])) {
        $statusValue = ($action === 'finish') ? 'finished' : 'ignored';
        
        // Update query targeting your user_comments table status column
        // Note: If your column doesn't exist yet, run: ALTER TABLE user_comments ADD COLUMN status VARCHAR(20) DEFAULT 'pending';
        $updateStmt = $pdo->prepare("UPDATE user_comments SET status = ? WHERE id = ?");
        $updateStmt->execute([$statusValue, $commentId]);
        
        $_SESSION['message'] = "Report dynamic status successfully updated to " . ucfirst($statusValue) . ".";
        $_SESSION['message_type'] = "success";
        
        header("Location: dashboard_Admin.php");
        exit;
    }
}

// Get all users and admins for management
$users = $pdo->query("SELECT id, email, first_name, last_name, middle_initial, created_at FROM users ORDER BY created_at DESC")->fetchAll();
$admins = $pdo->query("SELECT id, email, first_name, last_name, middle_initial, created_at FROM admins ORDER BY created_at DESC")->fetchAll();

// --- UPDATE CODE: Fetch user comments/problems with structural status data ---
$commentsStmt = $pdo->prepare("
    SELECT uc.id, uc.message, uc.created_at, uc.status, u.first_name, u.last_name, u.email 
    FROM user_comments uc 
    JOIN users u ON uc.user_id = u.id 
    ORDER BY uc.created_at DESC 
    LIMIT 50
");
$commentsStmt->execute();
$adminComments = $commentsStmt->fetchAll();

// Calculate quantities for the Finish Progress Bar metrics
$totalReports = count($adminComments);
$finishedCount = 0;
$ignoredCount = 0;
$pendingCount = 0;

foreach ($adminComments as $comment) {
    $status = $comment['status'] ?? 'pending';
    if ($status === 'finished') $finishedCount++;
    elseif ($status === 'ignored') $ignoredCount++;
    else $pendingCount++;
}

$finishedPercentage = $totalReports > 0 ? round(($finishedCount / $totalReports) * 100) : 0;

// Get statistics
$stats = [
    'total_users' => count($users),
    'total_admins' => count($admins),
    'new_users_today' => $pdo->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()")->fetchColumn(),
    'new_admins_today' => $pdo->query("SELECT COUNT(*) FROM admins WHERE DATE(created_at) = CURDATE()")->fetchColumn()
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - WEBSECURE Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="dashboard-admin.css">
    
    <style>
        .main-header {
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
        }
        /* Style additions for our new custom comments layout table inside System Reports */
        .comments-log-container {
            max-height: 350px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            margin-bottom: 25px;
        }
        .comments-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.9rem;
        }
        .comments-table th, .comments-table td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .comments-table th {
            background-color: #f8fafc;
            position: sticky;
            top: 0;
            color: #475569;
            font-weight: 600;
            z-index: 1;
        }
        .comments-table tr:hover {
            background-color: #f8fafc;
        }
        
        /* New Action Row Inline Layout Styles */
        .report-actions-form {
            display: inline-block;
            margin-right: 4px;
        }
        .btn-status-finish {
            background-color: #10b981;
            color: #fff;
            border: none;
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 0.8rem;
            cursor: pointer;
            font-weight: 500;
        }
        .btn-status-finish:hover { background-color: #059669; }
        .btn-status-ignore {
            background-color: #64748b;
            color: #fff;
            border: none;
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 0.8rem;
            cursor: pointer;
            font-weight: 500;
        }
        .btn-status-ignore:hover { background-color: #475569; }
        
        .status-pill {
            display: inline-block;
            padding: 3px 8px;
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 12px;
            text-transform: uppercase;
        }
        .status-pill.pending { background-color: #fef3c7; color: #d97706; }
        .status-pill.finished { background-color: #d1fae5; color: #065f46; }
        .status-pill.ignored { background-color: #f1f5f9; color: #475569; }

        /* Progress Reporting Metric Bar styles */
        .report-progress-section {
            background: #fff;
            padding: 20px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            margin-top: 15px;
        }
        .progress-bar-title {
            font-size: 0.95rem;
            color: #1e293b;
            font-weight: 600;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
        }
        .progress-outer-container {
            width: 100%;
            background-color: #e2e8f0;
            border-radius: 10px;
            height: 16px;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .progress-inner-fill {
            background-color: #10b981;
            height: 100%;
            width: 0%;
            transition: width 0.4s ease;
        }
        .progress-stat-legends {
            display: flex;
            gap: 20px;
            font-size: 0.85rem;
            color: #475569;
        }
        .legend-item span {
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="portal-wrapper">
        
        <div class="admin-sidebar">
            <div class="sidebar-header">
                <h3 class="sidebar-title">ADMIN PORTAL</h3>
            </div>
            
            <div class="sidebar-welcome">
                <p>Welcome,<br><strong><?= htmlspecialchars($_SESSION['name']) ?></strong></p>
                <span class="admin-badge">ADMIN</span>
            </div>
            
            <nav class="sidebar-nav">
                <a href="#" class="nav-item active" onclick="showTab('dashboard'); return false;">
                    <span class="nav-label">Dashboard</span>
                </a>
                <a href="#" class="nav-item" onclick="showTab('users'); return false;">
                    <span class="nav-label">User Management</span>
                </a>
                <a href="#" class="nav-item" onclick="showTab('admins'); return false;">
                    <span class="nav-label">Admin Management</span>
                </a>
                <a href="#" class="nav-item" onclick="showTab('reports'); return false;">
                    <span class="nav-label">System Reports</span>
                </a>
            </nav>
        </div>
        
        <div class="portal-main">
            
            <div id="dashboard-tab" class="tab-content active">
                <div class="main-header">
                    <h1>Admin Dashboard</h1>
                    <a href="logout.php" class="header-logout-btn">Logout</a>
                </div>

                <div class="admin-profile-section">
                    <div class="panel-card">
                        <div class="panel-header">
                            <h2>ADMIN PROFILE</h2>
                        </div>
                        <div class="panel-content">
                            <div class="info-row">
                                <span class="info-label">Admin Name:</span>
                                <span class="info-value"><?= htmlspecialchars($_SESSION['name'] ?? 'Not Set') ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Email Address:</span>
                                <span class="info-value"><?= htmlspecialchars($_SESSION['email'] ?? 'Not Set') ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Role:</span>
                                <span class="info-value">Administrator</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Account Status:</span>
                                <span class="info-value"><span class="status-badge active">Active</span></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Users Managed:</span>
                                <span class="info-value"><?= $stats['total_users'] ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Admins:</span>
                                <span class="info-value"><?= $stats['total_admins'] ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="main-content-section">
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['total_users'] ?></div>
                            <div class="stat-label">Total Users</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['total_admins'] ?></div>
                            <div class="stat-label">Total Admins</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['new_users_today'] ?></div>
                            <div class="stat-label">New Users Today</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['new_admins_today'] ?></div>
                            <div class="stat-label">New Admins Today</div>
                        </div>
                    </div>

                    <div class="main-grid">
                        <div class="panel-card">
                            <div class="panel-header">
                                <h2>QUICK STATISTICS</h2>
                            </div>
                            <div class="panel-content">
                                <div class="info-row">
                                    <span class="info-label">New Users Today:</span>
                                    <span class="info-value stat-highlight"><?= $stats['new_users_today'] ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">New Admins Today:</span>
                                    <span class="info-value stat-highlight"><?= $stats['new_admins_today'] ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">System Health:</span>
                                    <span class="info-value"><span class="health-badge good">Optimal</span></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Database Status:</span>
                                    <span class="info-value"><span class="health-badge good">Connected</span></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="users-tab" class="tab-content">
                <div class="main-header">
                    <h1>User Management</h1>
                    <a href="logout.php" class="header-logout-btn">Logout</a>
                </div>
                
                <div class="panel-card">
                    <div class="panel-header">
                        <h2>ALL USERS</h2>
                        <span class="record-count"><?= count($users) ?> Records</span>
                    </div>
                    <table class="user-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= $user['id'] ?></td>
                                <td>
                                    <?php
                                    $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['middle_initial'] ? $user['middle_initial'] . ' ' : '') . ($user['last_name'] ?? ''));
                                    echo htmlspecialchars($fullName ?: 'Not Set');
                                    ?>
                                </td>
                                <td><?= htmlspecialchars($user['email']) ?></td>
                                <td><?= date('Y-m-d', strtotime($user['created_at'])) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="action-btn edit-btn" onclick="editUser(<?= $user['id'] ?>, 'user')">Edit</button>
                                        <button class="action-btn delete-btn" onclick="deleteUser(<?= $user['id'] ?>, 'user')">Delete</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div id="admins-tab" class="tab-content">
                <div class="main-header">
                    <h1>Admin Management</h1>
                    <a href="logout.php" class="header-logout-btn">Logout</a>
                </div>
                
                <div class="panel-card">
                    <div class="panel-header">
                        <h2>ALL ADMINS</h2>
                        <span class="record-count"><?= count($admins) ?> Records</span>
                    </div>
                    <table class="user-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($admins as $admin): ?>
                            <tr>
                                <td><?= $admin['id'] ?></td>
                                <td>
                                    <?php
                                    $fullName = trim(($admin['first_name'] ?? '') . ' ' . ($admin['middle_initial'] ? $admin['middle_initial'] . ' ' : '') . ($admin['last_name'] ?? ''));
                                    echo htmlspecialchars($fullName ?: 'Not Set');
                                    ?>
                                </td>
                                <td><?= htmlspecialchars($admin['email']) ?></td>
                                <td><?= date('Y-m-d', strtotime($admin['created_at'])) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="action-btn edit-btn" onclick="editUser(<?= $admin['id'] ?>, 'admin')">Edit</button>
                                        <button class="action-btn delete-btn" onclick="deleteUser(<?= $admin['id'] ?>, 'admin')">Delete</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div id="reports-tab" class="tab-content">
                <div class="main-header">
                    <h1>System Reports</h1>
                    <a href="logout.php" class="header-logout-btn">Logout</a>
                </div>
                
                <div class="panel-card" style="margin-bottom: 24px;">
                    <div class="panel-header">
                        <h2>USER RECOGNIZED PROBLEMS & COMMENTS</h2>
                        <span class="record-count"><?= count($adminComments) ?> Messages</span>
                    </div>
                    <div class="panel-content">
                        <div class="comments-log-container">
                            <table class="comments-table">
                                <thead>
                                    <tr>
                                        <th style="width: 20%;">User Information</th>
                                        <th style="width: 45%;">Problem Description / Comment Text</th>
                                        <th style="width: 15%;">Date Submitted</th>
                                        <th style="width: 10%;">Status</th>
                                        <th style="width: 10%;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($adminComments)): ?>
                                        <?php foreach ($adminComments as $comment): 
                                            $currentStatus = $comment['status'] ?? 'pending';
                                        ?>
                                            <tr>
                                                <td style="vertical-align: top;">
                                                    <strong style="color: #1e293b; display: block;">
                                                        <?= htmlspecialchars(trim(($comment['first_name'] ?? '') . ' ' . ($comment['last_name'] ?? ''))) ?: 'Anonymous User' ?>
                                                    </strong>
                                                    <span style="font-size: 0.8rem; color: #64748b;"><?= htmlspecialchars($comment['email']) ?></span>
                                                </td>
                                                <td style="vertical-align: top; color: #334155; line-height: 1.5; word-break: break-word;">
                                                    <?= nl2br(htmlspecialchars($comment['message'])) ?>
                                                </td>
                                                <td style="vertical-align: top; color: #64748b; font-size: 0.85rem;">
                                                    <?= date('F j, Y, g:i A', strtotime($comment['created_at'])) ?>
                                                </td>
                                                <td style="vertical-align: top;">
                                                    <span class="status-pill <?= $currentStatus ?>"><?= $currentStatus ?></span>
                                                </td>
                                                <td style="vertical-align: top;">
                                                    <?php if ($currentStatus === 'pending'): ?>
                                                        <form method="POST" class="report-actions-form" onsubmit="return confirm('Mark this report as Finished?');">
                                                            <input type="hidden" name="comment_id" value="<?= $comment['id'] ?>">
                                                            <input type="hidden" name="action" value="finish">
                                                            <button type="submit" class="btn-status-finish">Finish</button>
                                                        </form>
                                                        <form method="POST" class="report-actions-form" style="margin-top: 4px;" onsubmit="return confirm('Ignore this report?');">
                                                            <input type="hidden" name="comment_id" value="<?= $comment['id'] ?>">
                                                            <input type="hidden" name="action" value="ignore">
                                                            <button type="submit" class="btn-status-ignore">Ignore</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span style="font-size: 0.8rem; color: #94a3b8; font-style: italic;">Resolved</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" style="text-align: center; color: #94a3b8; padding: 30px; font-style: italic;">
                                                No support problems or comments have been filed by users.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="report-progress-section">
                            <div class="progress-bar-title">
                                <span>Student Report Finish Rate</span>
                                <span><?= $finishedPercentage ?>% Completed</span>
                            </div>
                            <div class="progress-outer-container">
                                <div class="progress-inner-fill" style="width: <?= $finishedPercentage ?>%;"></div>
                            </div>
                            <div class="progress-stat-legends">
                                <div class="legend-item">Total Reports: <span><?= $totalReports ?></span></div>
                                <div class="legend-item" style="color: #10b981;">Finished: <span><?= $finishedCount ?></span></div>
                                <div class="legend-item" style="color: #d97706;">Pending: <span><?= $pendingCount ?></span></div>
                                <div class="legend-item" style="color: #64748b;">Ignored: <span><?= $ignoredCount ?></span></div>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="panel-card">
                    <div class="panel-header">
                        <h2>ACTIVITY LOG</h2>
                    </div>
                    <div class="activity-log">
                        <?php
                        if (file_exists('activity.log')) {
                            $logs = file('activity.log', FILE_IGNORE_NEW_LINES);
                            $logs = array_slice($logs, -20); // Show last 20 entries
                            if (!empty($logs)) {
                                echo '<pre>' . htmlspecialchars(implode("\n", array_reverse($logs))) . '</pre>';
                            } else {
                                echo '<p class="no-data">No activity logs found.</p>';
                            }
                        } else {
                            echo '<p class="no-data">No activity logs available.</p>';
                        }
                        ?>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div id="chocolateBar" class="chocolate-bar hidden"></div>
    <?php if (isset($_SESSION['message'])): ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        showChocolateBar(<?= json_encode($_SESSION['message']) ?>, <?= json_encode($_SESSION['message_type'] ?? 'success') ?>);
    });
    </script>
    <?php unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <?php endif; ?>
    
    <script>
    function showTab(tabName) {
        // Hide all tabs
        document.querySelectorAll('.tab-content').forEach(tab => {
            tab.classList.remove('active');
        });
        
        // Remove active class from all nav items
        document.querySelectorAll('.nav-item').forEach(item => {
            item.classList.remove('active');
        });
        
        // Show selected tab
        const tabElement = document.getElementById(tabName + '-tab');
        if (tabElement) {
            tabElement.classList.add('active');
        }
        
        // Add active class to clicked nav item
        if(event && event.target) {
            event.target.closest('.nav-item').classList.add('active');
        }
    }
    
    function editUser(id, type) {
        if (confirm('Edit user ' + id + ' (' + type + ')?')) {
            window.location.href = 'edit_user.php?id=' + id + '&type=' + type;
        }
    }
    
    function deleteUser(id, type) {
        if (confirm('Are you sure you want to delete this ' + type + '? This action cannot be undone.')) {
            window.location.href = 'delete_user.php?id=' + id + '&type=' + type;
        }
    }
    </script>
    <script src="main.js"></script>
</body>
</html>