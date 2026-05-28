<?php
require_once 'config.php'; // Pulls in session_start()

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['captcha'] ?? '') === 'verified') {
    $_SESSION['captcha_passed'] = true;
    echo json_encode(['status' => 'success']);
    exit;
}
?>