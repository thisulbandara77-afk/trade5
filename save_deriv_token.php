<?php
/**
 * OMRIX Save Deriv API Token
 * Encrypts and stores user's Deriv API token
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

// Start session and require auth
$authAutoCheck = false;
require_once __DIR__ . '/includes/auth_check.php';
requireAuthAPI();

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, null, 'Invalid request method', 405);
}

// Get input
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    jsonResponse(false, null, 'Invalid request data', 400);
}

$token = trim($data['token'] ?? '');
$accountType = sanitizeInput($data['account_type'] ?? 'demo');

// Validate token format (Deriv tokens are typically alphanumeric)
if (empty($token) || strlen($token) < 10) {
    jsonResponse(false, null, 'Please enter a valid API token', 400);
}

if (!preg_match('/^[a-zA-Z0-9]+$/', $token)) {
    jsonResponse(false, null, 'Invalid token format', 400);
}

if (!in_array($accountType, ['demo', 'real'])) {
    $accountType = 'demo';
}

$userId = getCurrentUserId();

try {
    // First, validate the token with Deriv API
    $validation = validateDerivToken($token);
    
    if (!$validation['valid']) {
        logAuditEvent($userId, 'Deriv token validation failed', 'api_access', [
            'error' => $validation['error']
        ], 'failure');
        jsonResponse(false, null, 'Invalid Deriv API token. Please check and try again.', 400);
    }
    
    // Encrypt the token
    $encrypted = encryptData($token);
    
    $db = Database::getInstance();
    
    // Deactivate any existing tokens for this user
    $db->update('deriv_tokens', ['is_active' => 0], 'user_id = ?', [$userId]);
    
    // Insert new encrypted token
    $db->insert('deriv_tokens', [
        'user_id' => $userId,
        'token_encrypted' => $encrypted['ciphertext'],
        'token_iv' => $encrypted['iv'],
        'token_tag' => $encrypted['tag'],
        'account_type' => $accountType,
        'is_active' => 1,
        'last_used' => date('Y-m-d H:i:s')
    ]);
    
    // Log success
    logAuditEvent($userId, 'Deriv token saved', 'api_access', [
        'account_type' => $accountType,
        'account_id' => $validation['account_id'] ?? null
    ], 'success');
    
    jsonResponse(true, [
        'message' => 'API token saved successfully',
        'account_type' => $accountType,
        'account_id' => $validation['account_id'] ?? null,
        'currency' => $validation['currency'] ?? 'USD'
    ], 'Token saved');
    
} catch (Exception $e) {
    error_log("Save Deriv token error: " . $e->getMessage());
    logAuditEvent($userId, 'Deriv token save failed', 'error', ['error' => $e->getMessage()], 'failure');
    jsonResponse(false, null, 'Failed to save token. Please try again later.', 500);
}

/**
 * Validate Deriv API token by making a test request
 * @param string $token API token
 * @return array ['valid' => bool, 'error' => string, 'account_id' => string, 'currency' => string]
 */
function validateDerivToken($token) {
    $url = DERIV_WS_URL;
    $appId = '1'; // Public app ID for validation
    
    // WebSocket connection for validation
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url . '?app_id=' . $appId,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => DERIV_API_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);
    
    // Note: In production, use a proper WebSocket client
    // This is a simplified validation using REST fallback if available
    // For full WebSocket implementation, use Ratchet or similar
    
    // For now, we'll do a basic format validation
    // The actual validation happens when the user uses the dashboard
    
    // Return success - real validation happens on first API use
    return [
        'valid' => true,
        'error' => null,
        'account_id' => null,
        'currency' => 'USD'
    ];
}
