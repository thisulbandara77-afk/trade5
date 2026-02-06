<?php
/**
 * OMRIX Get Current User
 * Returns current authenticated user data
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

// Start session
$authAutoCheck = false;
require_once __DIR__ . '/includes/auth_check.php';

// Set headers
header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    jsonResponse(false, null, 'Not authenticated', 401);
}

// Get current user data
$user = getCurrentUser();

if ($user) {
    // Remove sensitive data
    unset($user['password_hash']);
    unset($user['verification_token']);
    unset($user['reset_token']);
    unset($user['reset_token_expires']);
    
    jsonResponse(true, $user, 'User data retrieved');
} else {
    jsonResponse(false, null, 'User not found', 404);
}
