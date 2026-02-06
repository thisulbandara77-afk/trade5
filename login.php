<?php
/**
 * OMRIX User Login
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

// Start session
configureSession();
session_start();

// Set headers
header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, null, 'Invalid request method', 405);
}

// Check rate limiting
$ip = $_SERVER['REMOTE_ADDR'];
if (isRateLimited('login_' . $ip, MAX_LOGIN_ATTEMPTS, LOCKOUT_DURATION)) {
    logAuditEvent(null, 'Login rate limited', 'security', ['ip' => $ip], 'warning');
    jsonResponse(false, null, 'Too many login attempts. Please try again later.', 429);
}

// Get input
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    jsonResponse(false, null, 'Invalid request data', 400);
}

$username = sanitizeInput($data['username'] ?? '');
$password = $data['password'] ?? '';
$remember = $data['remember'] ?? false;

if (empty($username) || empty($password)) {
    jsonResponse(false, null, 'Please enter both username and password.', 400);
}

try {
    $db = Database::getInstance();
    
    // Find user by username or email
    $user = $db->fetchOne(
        "SELECT id, username, email, password_hash, account_status, login_attempts, locked_until 
         FROM users 
         WHERE username = ? OR email = ?",
        [$username, $username]
    );
    
    if (!$user) {
        logAuditEvent(null, 'Login failed - user not found', 'login', ['username' => $username, 'ip' => $ip], 'failure');
        jsonResponse(false, null, 'Invalid credentials', 401);
    }
    
    // Check if account is locked
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $remaining = ceil((strtotime($user['locked_until']) - time()) / 60);
        logAuditEvent($user['id'], 'Login failed - account locked', 'security', ['ip' => $ip], 'warning');
        jsonResponse(false, null, "Account locked. Please try again in {$remaining} minutes.", 403);
    }
    
    // Check account status
    if ($user['account_status'] !== 'active') {
        logAuditEvent($user['id'], 'Login failed - account ' . $user['account_status'], 'security', ['ip' => $ip], 'warning');
        jsonResponse(false, null, 'Account is not active. Please contact support.', 403);
    }
    
    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        // Increment login attempts
        $newAttempts = $user['login_attempts'] + 1;
        $lockUntil = null;
        
        if ($newAttempts >= MAX_LOGIN_ATTEMPTS) {
            $lockUntil = date('Y-m-d H:i:s', time() + LOCKOUT_DURATION);
        }
        
        $db->update('users', [
            'login_attempts' => $newAttempts,
            'locked_until' => $lockUntil
        ], 'id = ?', [$user['id']]);
        
        logAuditEvent($user['id'], 'Login failed - wrong password', 'login', [
            'attempts' => $newAttempts,
            'ip' => $ip
        ], 'failure');
        
        jsonResponse(false, null, 'Invalid credentials', 401);
    }
    
    // Successful login - reset attempts and update last login
    $db->update('users', [
        'login_attempts' => 0,
        'locked_until' => null,
        'last_login' => date('Y-m-d H:i:s')
    ], 'id = ?', [$user['id']]);
    
    // Regenerate session
    regenerateSession();
    
    // Set session variables
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['logged_in'] = true;
    
    // Set remember me cookie (optional)
    if ($remember) {
        $rememberToken = bin2hex(random_bytes(32));
        // Store hashed token in database and set cookie
        // Implementation depends on your remember me strategy
    }
    
    // Log successful login
    logAuditEvent($user['id'], 'User logged in', 'login', ['ip' => $ip], 'success');
    
    // Check if user has Deriv token
    $hasToken = hasDerivToken($user['id']);
    
    jsonResponse(true, [
        'user_id' => $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'has_deriv_token' => $hasToken,
        'redirect' => $hasToken ? '/dashboard.html' : '/dashboard.html?setup=token'
    ], 'Login successful');
    
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    jsonResponse(false, null, 'Login failed. Please try again later.', 500);
}
