<?php
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRFToken($_POST['csrf_token'] ?? '');
    
    $email = sanitizeInput($_POST['email']);
    $accountType = $_POST['account_type'] ?? 'user';
    $table = ($accountType === 'admin') ? 'admins' : 'users';

    $account = getUserByEmail($email, $table);

    // Security practice: Always show a success message even if the email doesn't exist. 
    // This stops hackers from guessing which emails are registered on your platform!
    if ($account) {
        // Generate a long, secure token
        $token = bin2hex(random_bytes(32));
        storeResetToken($email, $accountType, $token);

        // Build the validation confirmation link string
        $resetLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reset_password.php?token=" . $token;
        sendResetEmail($email, $email, $resetLink);
    }

    setFlashMessage('If the account exists, a secure password recovery instruction link has been dispatched.', 'success');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Secure System</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="forgot_password.css">
</head>
<body>
<div class="recovery-container-wrapper">
    <div class="recovery-card">
        <h2 class="recovery-title">Account Recovery</h2>
        <p class="recovery-subtitle">Provide your registered credentials below to initialize a password reset routing flow.</p>
        
        <?php if (isset($_SESSION['message'])): ?>
            <div class="recovery-alert alert-<?= htmlspecialchars($_SESSION['message_type'] ?? 'success') ?>">
                <?= htmlspecialchars($_SESSION['message']) ?>
            </div>
            <?php unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            
            <div class="recovery-form-group">
                <label for="email">Account Email</label>
                <input type="email" name="email" id="email" required autofocus placeholder="Enter your email address">
            </div>
            
            <div class="recovery-form-group">
                <label for="account_type">Account Role Type</label>
                <select name="account_type" id="account_type" required>
                    <option value="user">Standard User</option>
                    <option value="admin">Administrator</option>
                </select>
            </div>
            
            <button type="submit" class="recovery-action-btn">Send Recovery Instructions</button>
        </form>
        
        <div class="recovery-footer-text">
            <a href="index.php">Back to Login</a>
        </div>
    </div>
</div>
</body>
</html>