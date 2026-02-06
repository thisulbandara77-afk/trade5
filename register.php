<?php
/**
 * OMRIX User Registration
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
if (isRateLimited('register_' . $ip, 3, 3600)) {
    logAuditEvent(null, 'Registration rate limited', 'security', ['ip' => $ip], 'warning');
    jsonResponse(false, null, 'Too many registration attempts. Please try again later.', 429);
}

// Get and validate input
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    jsonResponse(false, null, 'Invalid request data', 400);
}

$username = sanitizeInput($data['username'] ?? '');
$email = sanitizeInput($data['email'] ?? '');
$password = $data['password'] ?? '';
$confirmPassword = $data['confirm_password'] ?? '';
$firstName = sanitizeInput($data['first_name'] ?? '');
$lastName = sanitizeInput($data['last_name'] ?? '');
$country = sanitizeInput($data['country'] ?? '');
$termsAccepted = $data['terms_accepted'] ?? false;

// Validation
$errors = [];

if (empty($username) || strlen($username) < 3 || strlen($username) > 50) {
    $errors[] = 'Username must be between 3 and 50 characters.';
}

if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
    $errors[] = 'Username can only contain letters, numbers, and underscores.';
}

if (!validateEmail($email)) {
    $errors[] = 'Please enter a valid email address.';
}

$passwordValidation = validatePassword($password);
if (!$passwordValidation['valid']) {
    $errors = array_merge($errors, $passwordValidation['errors']);
}

if ($password !== $confirmPassword) {
    $errors[] = 'Passwords do not match.';
}

if (!$termsAccepted) {
    $errors[] = 'You must accept the Terms of Service and Privacy Policy.';
}

if (!empty($errors)) {
    jsonResponse(false, ['errors' => $errors], 'Validation failed', 400);
}

try {
    $db = Database::getInstance();
    
    // Check if username exists
    $existing = $db->fetchOne("SELECT id FROM users WHERE username = ?", [$username]);
    if ($existing) {
        jsonResponse(false, ['field' => 'username'], 'Username already taken', 409);
    }
    
    // Check if email exists
    $existing = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$email]);
    if ($existing) {
        jsonResponse(false, ['field' => 'email'], 'Email already registered', 409);
    }
    
    // Hash password
    $passwordHash = password_hash($password, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost' => 4,
        'threads' => 3
    ]);
    
    // Generate verification token
    $verificationToken = bin2hex(random_bytes(32));
    
    // Insert user
    $userId = $db->insert('users', [
        'username' => $username,
        'email' => $email,
        'password_hash' => $passwordHash,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'country' => $country,
        'verification_token' => $verificationToken,
        'account_status' => 'active'
    ]);
    
    // Log successful registration
    logAuditEvent($userId, 'User registered', 'security', [
        'username' => $username,
        'email' => $email,
        'ip' => $ip
    ], 'success');
    
    // Send welcome email (optional - implement with your email system)
    // sendWelcomeEmail($email, $username, $verificationToken);
    
    jsonResponse(true, [
        'user_id' => $userId,
        'message' => 'Registration successful! Please log in.'
    ], 'Account created successfully');
    
} catch (Exception $e) {
    error_log("Registration error: " . $e->getMessage());
    logAuditEvent(null, 'Registration failed', 'error', ['error' => $e->getMessage(), 'ip' => $ip], 'failure');
    jsonResponse(false, null, 'Registration failed. Please try again later.', 500);
}
