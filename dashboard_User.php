<?php
require_once 'functions.php';
requireRole('user');

$userId = $_SESSION['user_id'];

// --- NEW CODE: Log this specific entry/visit ---
// To prevent recording log data on form POST reloads, only insert on a clean GET request
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $logStmt = $pdo->prepare("INSERT INTO user_entries (user_id) VALUES (?)");
    $logStmt->execute([$userId]);
}

// Handle form submissions (copied from settings.php for self-contained actions)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Only verify CSRF if helper exists
    if (function_exists('verifyCSRF')) {
        verifyCSRF();
    }

    // UPDATE: Handle Admin Comment Submissions
    if (isset($_POST['submit_admin_comment'])) {
        $commentText = sanitizeInput($_POST['admin_comment'] ?? '');

        if (empty($commentText)) {
            $_SESSION['message'] = 'Comment cannot be left blank.';
            $_SESSION['message_type'] = 'error';
        } else {
            // Assuming database schema: support_tickets/user_comments (id, user_id, message, created_at)
            // Modify table name here to match your exact DB name
            $commentStmt = $pdo->prepare("INSERT INTO user_comments (user_id, message) VALUES (?, ?)");
            $commentStmt->execute([$userId, $commentText]);

            $_SESSION['message'] = 'Your message has been sent to the administration team.';
            $_SESSION['message_type'] = 'success';
        }

        header('Location: dashboard_User.php');
        exit;
    }

    // Update user settings
    if (isset($_POST['update_settings'])) {
        $firstName = sanitizeInput($_POST['first_name'] ?? '');
        $lastName  = sanitizeInput($_POST['last_name'] ?? '');
        $middleInitial = strtoupper(sanitizeInput($_POST['middle_initial'] ?? ''));

        // Clean trailing periods user might have typed to prevent double dots
        $middleInitial = rtrim($middleInitial, '.');

        $errors = [];
        if (empty($firstName)) {
            $errors[] = 'First Name cannot be empty.';
        }
        if (empty($lastName)) {
            $errors[] = 'Last Name cannot be empty.';
        }

        if (empty($errors)) {
            $update = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, middle_initial = ? WHERE id = ?");
            $update->execute([$firstName, $lastName, $middleInitial, $userId]);
            $_SESSION['message'] = 'Profile settings updated successfully.';
            $_SESSION['message_type'] = 'success';
        } else {
            $_SESSION['message'] = implode('<br>', $errors);
            $_SESSION['message_type'] = 'error';
        }

        header('Location: dashboard_User.php');
        exit;
    }

    // Change password
    if (isset($_POST['change_password'])) {
        $currentPassword = $_POST['current_password'];
        $newPassword = $_POST['new_password'];
        $confirmPassword = $_POST['confirm_password'];

        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $userData = $stmt->fetch();

        // Password policy checks
        $passwordLength = strlen($newPassword);
        $hasSpecialChar = preg_match('/[^A-Za-z0-9]/', $newPassword);

        if (!password_verify($currentPassword, $userData['password'])) {
            $_SESSION['message'] = 'Current password is incorrect.';
            $_SESSION['message_type'] = 'error';
        } elseif ($newPassword !== $confirmPassword) {
            $_SESSION['message'] = 'New passwords do not match.';
            $_SESSION['message_type'] = 'error';
        } elseif ($passwordLength < 10 || $passwordLength > 23) {
            $_SESSION['message'] = 'Password must be between 10 and 23 characters long.';
            $_SESSION['message_type'] = 'error';
        } elseif (!$hasSpecialChar) {
            $_SESSION['message'] = 'Password must include at least one special character.';
            $_SESSION['message_type'] = 'error';
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $update->execute([$hashedPassword, $userId]);

            // Keep session valid with the new password hash
            $_SESSION['password_hash'] = $hashedPassword;

            $_SESSION['message'] = 'Password changed successfully.';
            $_SESSION['message_type'] = 'success';
        }

        header('Location: dashboard_User.php');
        exit;
    }
}

// Get latest user data
$stmt = $pdo->prepare("SELECT email, first_name, last_name, middle_initial, created_at FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// --- NEW CODE: Get Total Entries Count ---
$countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM user_entries WHERE user_id = ?");
$countStmt->execute([$userId]);
$entryCount = $countStmt->fetch()['total'] ?? 0;

// --- NEW CODE: Get History of Entries (Latest First) ---
$historyStmt = $pdo->prepare("SELECT entry_date FROM user_entries WHERE user_id = ? ORDER BY entry_date DESC LIMIT 50");
$historyStmt->execute([$userId]);
$entries = $historyStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - WEBSECURE Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="dashboard-user.css">
    
    <style>
        .entry-log-container {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid #334155;
            border-radius: 4px;
            margin-top: 10px;
            background-color: #090d16;
        }
        .entry-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .entry-table th, .entry-table td {
            padding: 10px 14px;
            border-bottom: 1px solid #334155;
        }
        .entry-table th {
            background-color: #111827;
            position: sticky;
            top: 0;
            color: #38bdf8;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .entry-table tr {
            background-color: #090d16;
            color: #94a3b8;
        }
        .entry-table tr:hover {
            background-color: rgba(56, 189, 248, 0.04);
            color: #f8fafc;
        }
        /* Custom styled textarea variant optimized for IT theme */
        .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #334155;
            border-radius: 4px;
            font-size: 13px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            color: #f8fafc;
            background-color: #0f172a;
            box-sizing: border-box;
            transition: all 0.15s ease-in-out;
            resize: vertical;
            min-height: 100px;
        }
        .form-group textarea:focus {
            border-color: #38bdf8;
            outline: none;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.15);
        }
    </style>
</head>

<body>
    <div class="portal-wrapper">

        <div class="portal-main">

            <div class="main-header">
                <h1>User Dashboard</h1>
                <a href="logout.php" class="header-logout-btn">Logout</a>
            </div>

            <div class="main-grid">

                <div class="panel-card">
                    <div class="panel-header">
                        <h2>PROFILE DETAILS</h2>
                    </div>
                    <div class="panel-content">
                        <div class="info-row">
                            <span class="info-label">Full Name:</span>
                            <span class="info-value">
                                <?php 
                                    $firstName = $user['first_name'] ?? '';
                                    // Strip existing periods and append exactly one dot safely
                                    $midRaw = trim($user['middle_initial'] ?? '');
                                    $middleInitial = !empty($midRaw) ? rtrim($midRaw, '.') . '.' : '';
                                    $lastName = $user['last_name'] ?? '';
                                    
                                    $fullName = trim("$firstName $middleInitial $lastName");
                                    echo htmlspecialchars(!empty($fullName) ? $fullName : 'Not Set');
                                ?>
                            </span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Email Address:</span>
                            <span class="info-value"><?= htmlspecialchars($user['email']) ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Member Since:</span>
                            <span class="info-value"><?= date('F j, Y', strtotime($user['created_at'])) ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Account Role:</span>
                            <span class="info-value">Standard User</span>
                        </div>
                        
                        <div class="info-row" style="margin-top: 15px; border-top: 1px dashed #334155; padding-top: 15px;">
                            <span class="info-label"><strong>Total Portal Entries:</strong></span>
                            <span class="info-value stat-highlight"><strong><?= $entryCount ?> times</strong></span>
                        </div>

                        <h3 style="font-size: 11px; font-weight:700; letter-spacing:0.5px; text-transform:uppercase; font-family:ui-monospace,monospace; margin-top: 20px; color: #38bdf8;">Entry History Breakdown</h3>
                        <div class="entry-log-container">
                            <table class="entry-table">
                                <thead>
                                    <tr>
                                        <th>Entry #</th>
                                        <th>Date & Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $displayCount = $entryCount; 
                                    if (!empty($entries)): 
                                        foreach ($entries as $entry): 
                                    ?>
                                        <tr>
                                            <td>#<?= $displayCount-- ?></td>
                                            <td><?= date('F j, Y — g:i A', strtotime($entry['entry_date'])) ?></td>
                                        </tr>
                                    <?php 
                                        endforeach; 
                                    else: 
                                    ?>
                                        <tr>
                                            <td colspan="2" style="text-align: center; color: #94a3b8;">No entries tracked yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>

                <div class="panel-card">
                    <div class="panel-header">
                        <h2>ACCOUNT CONFIGURATION</h2>
                    </div>
                    <div class="panel-content">
                        <form method="POST">
                            <?php if (function_exists('csrfField')) echo csrfField(); ?>

                            <div class="form-group">
                                <label>First Name</label>
                                <input type="text" name="first_name" value="<?= htmlspecialchars($user['first_name'] ?? '') ?>" required>
                            </div>

                            <div class="form-group">
                                <label>Last Name</label>
                                <input type="text" name="last_name" value="<?= htmlspecialchars($user['last_name'] ?? '') ?>" required>
                            </div>

                            <div class="form-group">
                                <label>Middle Initial</label>
                                <input type="text" name="middle_initial" value="<?= htmlspecialchars(rtrim($user['middle_initial'] ?? '', '.')) ?>" maxlength="2" placeholder="e.g. J">
                            </div>

                            <div class="form-group">
                                <label>Email Address</label>
                                <input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled>
                            </div>

                            <button type="submit" name="update_settings" class="btn btn-teal">
                                Save Profile Settings
                            </button>
                        </form>
                    </div>
                </div>

            </div>

            <div class="main-grid mt-4">
                <div class="panel-card span-2">
                    <div class="panel-header">
                        <h2>Report System Problems & Comments to Admin</h2>
                    </div>
                    <div class="panel-content">
                        <form method="POST">
                            <?php if (function_exists('csrfField')) echo csrfField(); ?>
                            <div class="form-group">
                                <label for="admin_comment">Describe the issue or feedback you are facing:</label>
                                <textarea id="admin_comment" name="admin_comment" placeholder="Type your message here... The system administrator will review your message within your Activity Log entries panel." required></textarea>
                            </div>
                            <button type="submit" name="submit_admin_comment" class="btn btn-teal" style="max-width: 250px; margin-top: 4px;">
                                Send Message to Admin
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="main-grid mt-4">
                <div class="panel-card span-2">
                    <div class="panel-header">
                        <h2>UPDATE ACCOUNT PASSWORD</h2>
                    </div>
                    <div class="panel-content">
                        <form method="POST">
                            <?php if (function_exists('csrfField')) echo csrfField(); ?>

                            <div class="form-group">
                                <label>Current Password</label>
                                <input type="password" name="current_password" required>
                            </div>

                            <div class="form-group">
                                <label>New Password (10-23 characters)</label>
                                <input type="password" name="new_password" minlength="10" maxlength="23" required>
                            </div>

                            <div class="form-group">
                                <label>Confirm New Password</label>
                                <input type="password" name="confirm_password" minlength="10" maxlength="23" required>
                            </div>

                            <button type="submit" name="change_password" class="btn btn-teal">
                                Update Password Securely
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div id="chocolateBar" class="chocolate-bar hidden"></div>
    <?php if (isset($_SESSION['message'])): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof showChocolateBar === 'function') {
                    showChocolateBar(<?= json_encode($_SESSION['message']) ?>, <?= json_encode($_SESSION['message_type'] ?? 'success') ?>);
                } else {
                    alert(<?= json_encode($_SESSION['message']) ?>);
                }
            });
        </script>
        <?php 
        unset($_SESSION['message']);
        unset($_SESSION['message_type']); 
        ?>
    <?php endif; ?>
    <script src="main.js"></script>
</body>

</html>