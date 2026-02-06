<?php
/**
 * OMRIX Secure Logout
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

// Start session
configureSession();
session_start();

// Get user ID before clearing session
$userId = $_SESSION['user_id'] ?? null;

// Log logout event
if ($userId) {
    logAuditEvent($userId, 'User logged out', 'logout', ['ip' => $_SERVER['REMOTE_ADDR'] ?? null], 'success');
}

// Clear all session data
$_SESSION = [];

// Delete session cookie
if (isset($_COOKIE[SESSION_NAME])) {
    setcookie(SESSION_NAME, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
}

// Destroy session
session_destroy();

// Clear remember me cookie if exists
if (isset($_COOKIE['omrix_remember'])) {
    setcookie('omrix_remember', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
}

// Return JSON response for AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
    exit;
}

// Redirect to login page
header('Location: /login.html?logged_out=1');
exit;
