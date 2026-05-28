<?php
require_once 'functions.php';

// Check if already logged in
if (isLoggedIn()) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: dashboard_Admin.php');
    } else {
        header('Location: dashboard_User.php');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRFToken($_POST['csrf_token'] ?? '');

    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $accountType = $_POST['account_type'] ?? 'user';
    
    // --- NEW: BACKEND CAPTCHA VERIFICATION ---
    $captchaVerified = $_POST['captcha_verified'] ?? '0';

    $loginError = null;

    if ($captchaVerified !== '1') {
        $loginError = 'Please complete the captcha verification.';
    } elseif (empty($email) || empty($password)) {
        $loginError = 'Please fill in all fields.';
    } elseif (empty($accountType)) {
        $loginError = 'Please select an account type.';
    } else {
        $table = ($accountType === 'admin') ? 'admins' : 'users';
        $account = getUserByEmail($email, $table);

        if (!$account) {
            $loginError = "No account found with that email for " . ucfirst($accountType);
        } elseif (!password_verify($password, $account['password'])) {
            $loginError = "Incorrect password for " . ucfirst($accountType);
        } else {
            // Initiate OTP authentication tracking parameters
            $_SESSION['temp_user_id'] = $account['id'];
            $_SESSION['temp_name'] = trim(($account['first_name'] ?? '') . ' ' . ($account['last_name'] ?? ''));
            $_SESSION['temp_email'] = $account['email'];
            $_SESSION['temp_role'] = $accountType;
            $_SESSION['temp_password_hash'] = $account['password'];

            // Generate 6-digit OTP
            $otp = sprintf('%06d', mt_rand(1, 999999));
            $_SESSION['otp'] = $otp;
            $_SESSION['otp_time'] = time();

            // 1. Keep your original fallback process: Write to log file
            $otpMessage = date('Y-m-d H:i:s') . " - OTP for " . $_SESSION['temp_name'] . " (" . $account['email'] . "): " . $otp . PHP_EOL;
            file_put_contents('otp.txt', $otpMessage, FILE_APPEND);

            // 2. NEW PROCESS: Instantly deliver the OTP directly to their inbox
            $emailSent = sendOTPEmail($account['email'], $_SESSION['temp_name'], $otp);

            if ($emailSent) {
                setFlashMessage('A secure verification code has been dispatched to your email address.', 'success');
            } else {
                // If SMTP delivery completely fails, they can check otp.txt in development env
                setFlashMessage('Verification code generated. (Email dispatch failed, fallback system active)', 'warning');
            }

            header("Location: otp.php");
            exit;
        }
    }

    if ($loginError) {
        setFlashMessage($loginError, 'error');
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Secure System</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="auth.css">
</head>

<body>

    <div class="dashboard-wrapper">

        <div class="dashboard-sidebar">
            <div class="sidebar-header">
                <div class="sidebar-brand">WEBSECURE</div>
            </div>

            <div class="sidebar-content">
                <img src="https://i.pinimg.com/736x/83/56/55/835655dfe773e2ef81d1878777d24962.jpg"
                    alt="Network Security" class="sidebar-image">
                <h2 class="sidebar-tagline">Securing Connections, Protecting Identity</h2>
            </div>

            <div class="sidebar-footer">
                <a href="#" class="back-link">Back to website</a>
            </div>
        </div>

        <div class="dashboard-header">
            <div class="dashboard-header-content">
                <h1>Welcome Back</h1>
                <p>Please enter your credentials to log in.</p>
            </div>

            <div class="card login-card">

                <?php if (isset($_SESSION['message'])): ?>
                    <div class="alert-message alert-<?= htmlspecialchars($_SESSION['message_type'] ?? 'success') ?>">
                        <?= htmlspecialchars($_SESSION['message']) ?>
                    </div>
                <?php endif; ?>

                <div class="form-container">
                    <form method="post" action="" onsubmit="return validateFormSubmit(event)">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" name="email" id="email" placeholder="Enter your email" required
                                autofocus>
                        </div>

                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="password" name="password" id="password" placeholder="Enter your password"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="account_type">Login As</label>
                            <select name="account_type" id="account_type" required>
                                <option value="user">Standard User</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>

                        <div class="form-group" style="margin: 20px 0;">
                            <label style="display: flex; align-items: center; cursor: pointer; border: 1px solid #ddd; padding: 12px; background: #fafafa; border-radius: 6px; width: 100%; box-sizing: border-box;">
                                <input type="checkbox" id="captcha-checkbox" style="margin-right: 12px; width: 18px; height: 18px; cursor: pointer;" onclick="openCaptchaModal(event)">
                                <span style="font-size: 14px; color: #555; user-select: none;">I'm not a robot</span>
                            </label>
                            <input type="hidden" name="captcha_verified" id="captcha-verified" value="0">
                        </div>

                        <button type="submit" class="action-btn">Login</button>
                    </form>

                    <div class="footer-text">
                        Don't have an account? <a href="register.php">Register</a>
                        <br>
                        Forgot password? <a href="forgot_password.php">Reset it here</a>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div id="captcha-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 99999; justify-content: center; align-items: center;">
        <div style="background: white; padding: 25px; border-radius: 8px; text-align: center; box-shadow: 0px 4px 20px rgba(0,0,0,0.3); width: 300px; font-family: Arial, sans-serif;">
            <h3 style="margin-top: 0; color: #333;">Security Check</h3>
            <p style="color: #666; font-size: 14px;">Please solve the expression to proceed:</p>
            <p id="captcha-question" style="font-size: 22px; font-weight: bold; margin: 15px 0; color: #007bff; letter-spacing: 1px;"></p>
            <input type="number" id="captcha-answer" placeholder="Your answer" style="width: 100%; padding: 10px; box-sizing: border-box; margin-bottom: 15px; text-align: center; border: 1px solid #ccc; border-radius: 4px; font-size: 16px;">
            <br>
            <div style="display: flex; gap: 10px;">
                <button type="button" onclick="verifyCaptcha()" style="flex: 1; background: #007bff; color: white; border: none; padding: 10px; border-radius: 4px; cursor: pointer; font-weight: bold;">Verify</button>
                <button type="button" onclick="closeCaptchaModal()" style="flex: 1; background: #6c757d; color: white; border: none; padding: 10px; border-radius: 4px; cursor: pointer; font-weight: bold;">Cancel</button>
            </div>
        </div>
    </div>

    <div id="chocolateBar" class="chocolate-bar hidden"></div>

    <?php if (isset($_SESSION['message'])): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof showChocolateBar === 'function') {
                    showChocolateBar(
                        <?= json_encode($_SESSION['message']) ?>,
                        <?= json_encode($_SESSION['message_type'] ?? 'success') ?>
                    );
                }
            });
        </script>
        <?php
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);
    endif;
    ?>

    <script src="main.js"></script>

    <script>
    let num1, num2, correctAnswer;

    function openCaptchaModal(event) {
        const checkbox = document.getElementById('captcha-checkbox');
        const verifiedInput = document.getElementById('captcha-verified');
        
        // If already passed, allow standard checking behavior
        if (verifiedInput.value === "1") return;

        // Block automatic checkbox ticking
        event.preventDefault(); 

        // Generate dynamic math addition problem (Numbers 1-10)
        num1 = Math.floor(Math.random() * 10) + 1;
        num2 = Math.floor(Math.random() * 10) + 1;
        correctAnswer = num1 + num2;

        document.getElementById('captcha-question').innerText = `${num1} + ${num2} = ?`;
        document.getElementById('captcha-answer').value = '';
        document.getElementById('captcha-modal').style.display = 'flex';
        
        // Bring immediate focus to answer field
        setTimeout(() => document.getElementById('captcha-answer').focus(), 100);
    }

    function verifyCaptcha() {
        const userAnswer = parseInt(document.getElementById('captcha-answer').value);
        
        if (userAnswer === correctAnswer) {
            document.getElementById('captcha-checkbox').checked = true;
            document.getElementById('captcha-verified').value = "1";
            closeCaptchaModal();
        } else {
            alert('Incorrect answer. Please try again.');
            document.getElementById('captcha-answer').value = '';
            document.getElementById('captcha-answer').focus();
        }
    }

    function closeCaptchaModal() {
        document.getElementById('captcha-modal').style.display = 'none';
        const verifiedInput = document.getElementById('captcha-verified');
        if (verifiedInput.value !== "1") {
            document.getElementById('captcha-checkbox').checked = false;
        }
    }

    function validateFormSubmit(event) {
        const verifiedInput = document.getElementById('captcha-verified').value;
        if (verifiedInput !== "1") {
            alert("Please complete the 'I'm not a robot' security check.");
            event.preventDefault();
            return false;
        }
        return true;
    }
    </script>
</body>

</html>