<?php
/**
 * OMRIX Deriv API Handler
 * Secure proxy for Deriv WebSocket API requests
 * Token is NEVER exposed to frontend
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

// Get request data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    jsonResponse(false, null, 'Invalid request data', 400);
}

$action = sanitizeInput($data['action'] ?? '');
$params = $data['params'] ?? [];

$userId = getCurrentUserId();

// Validate action
$allowedActions = [
    'get_balance',
    'get_price',
    'get_candles',
    'get_active_symbols',
    'get_trading_times',
    'ping'
];

if (!in_array($action, $allowedActions)) {
    jsonResponse(false, null, 'Invalid action', 400);
}

try {
    // Get user's encrypted token
    $db = Database::getInstance();
    $tokenData = $db->fetchOne(
        "SELECT token_encrypted, token_iv, token_tag, account_type 
         FROM deriv_tokens 
         WHERE user_id = ? AND is_active = 1",
        [$userId]
    );
    
    if (!$tokenData) {
        logAuditEvent($userId, 'Deriv API request failed - no token', 'api_access', ['action' => $action], 'failure');
        jsonResponse(false, null, 'No Deriv API token configured', 401);
    }
    
    // Decrypt token
    $token = decryptData($tokenData['token_encrypted'], $tokenData['token_iv'], $tokenData['token_tag']);
    
    if (!$token) {
        logAuditEvent($userId, 'Deriv API request failed - decrypt error', 'api_access', ['action' => $action], 'failure');
        jsonResponse(false, null, 'Token decryption failed', 500);
    }
    
    // Update last used timestamp
    $db->update('deriv_tokens', ['last_used' => date('Y-m-d H:i:s')], 'user_id = ? AND is_active = 1', [$userId]);
    
    // Handle the API request
    $result = handleDerivRequest($action, $params, $token);
    
    if ($result['success']) {
        logAuditEvent($userId, 'Deriv API request', 'api_access', ['action' => $action], 'success');
        jsonResponse(true, $result['data'], $result['message'] ?? 'Success');
    } else {
        logAuditEvent($userId, 'Deriv API request failed', 'api_access', [
            'action' => $action,
            'error' => $result['error']
        ], 'failure');
        jsonResponse(false, null, $result['error'], 400);
    }
    
} catch (Exception $e) {
    error_log("Deriv API error: " . $e->getMessage());
    jsonResponse(false, null, 'API request failed', 500);
}

/**
 * Handle Deriv API requests
 * @param string $action API action
 * @param array $params Request parameters
 * @param string $token API token
 * @return array Result
 */
function handleDerivRequest($action, $params, $token) {
    $url = DERIV_WS_URL;
    
    // Build request based on action
    $request = buildDerivRequest($action, $params, $token);
    
    if (!$request) {
        return ['success' => false, 'error' => 'Invalid request parameters'];
    }
    
    // Make request to Deriv API
    // Note: Deriv uses WebSocket, but we can use their REST endpoints where available
    // For WebSocket, you'd need a WebSocket client library
    
    // For this implementation, we'll use a simulated response structure
    // In production, implement proper WebSocket communication
    
    switch ($action) {
        case 'get_balance':
            return getSimulatedBalance($token);
            
        case 'get_price':
            $symbol = $params['symbol'] ?? 'R_100';
            return getSimulatedPrice($symbol);
            
        case 'get_candles':
            $symbol = $params['symbol'] ?? 'R_100';
            $granularity = $params['granularity'] ?? 60;
            $count = $params['count'] ?? 100;
            return getSimulatedCandles($symbol, $granularity, $count);
            
        case 'get_active_symbols':
            return getSimulatedSymbols();
            
        case 'ping':
            return ['success' => true, 'data' => ['pong' => true], 'message' => 'Pong'];
            
        default:
            return ['success' => false, 'error' => 'Action not implemented'];
    }
}

/**
 * Build Deriv API request
 */
function buildDerivRequest($action, $params, $token) {
    $baseRequest = [
        'req_id' => uniqid(),
        'passthrough' => ['user_action' => $action]
    ];
    
    switch ($action) {
        case 'get_balance':
            return array_merge($baseRequest, [
                'balance' => 1,
                'subscribe' => 0
            ]);
            
        case 'get_price':
            return array_merge($baseRequest, [
                'ticks' => $params['symbol'] ?? 'R_100',
                'subscribe' => $params['subscribe'] ?? 0
            ]);
            
        case 'get_candles':
            return array_merge($baseRequest, [
                'ticks_history' => $params['symbol'] ?? 'R_100',
                'adjust_start_time' => 1,
                'count' => $params['count'] ?? 100,
                'end' => 'latest',
                'granularity' => $params['granularity'] ?? 60,
                'style' => 'candles'
            ]);
            
        case 'get_active_symbols':
            return array_merge($baseRequest, [
                'active_symbols' => 'brief',
                'product_type' => 'basic'
            ]);
            
        default:
            return null;
    }
}

// Simulated responses for development
// In production, replace with actual API calls

function getSimulatedBalance($token) {
    return [
        'success' => true,
        'data' => [
            'balance' => 10000.00,
            'currency' => 'USD',
            'id' => 'Demo Account'
        ],
        'message' => 'Balance retrieved'
    ];
}

function getSimulatedPrice($symbol) {
    $basePrices = [
        'R_100' => 5000.00,
        'R_75' => 3750.00,
        'R_50' => 2500.00,
        'R_25' => 1250.00,
        'R_10' => 500.00,
        '1HZ100V' => 100.00,
        '1HZ75V' => 75.00,
        '1HZ50V' => 50.00,
        '1HZ25V' => 25.00,
        '1HZ10V' => 10.00
    ];
    
    $basePrice = $basePrices[$symbol] ?? 100.00;
    $variation = (mt_rand(-100, 100) / 10000) * $basePrice;
    
    return [
        'success' => true,
        'data' => [
            'symbol' => $symbol,
            'bid' => round($basePrice + $variation, 2),
            'ask' => round($basePrice + $variation + 0.01, 2),
            'epoch' => time(),
            'pip_size' => 2
        ],
        'message' => 'Price retrieved'
    ];
}

function getSimulatedCandles($symbol, $granularity, $count) {
    $candles = [];
    $basePrice = 5000.00;
    
    $now = time();
    $interval = $granularity;
    
    for ($i = $count; $i >= 0; $i--) {
        $timestamp = $now - ($i * $interval);
        $variation = (mt_rand(-500, 500) / 100);
        $open = $basePrice + $variation;
        $close = $open + (mt_rand(-200, 200) / 100);
        $high = max($open, $close) + (mt_rand(0, 100) / 100);
        $low = min($open, $close) - (mt_rand(0, 100) / 100);
        
        $candles[] = [
            'epoch' => $timestamp,
            'open' => round($open, 2),
            'high' => round($high, 2),
            'low' => round($low, 2),
            'close' => round($close, 2)
        ];
        
        $basePrice = $close;
    }
    
    return [
        'success' => true,
        'data' => [
            'candles' => $candles,
            'symbol' => $symbol,
            'granularity' => $granularity
        ],
        'message' => 'Candles retrieved'
    ];
}

function getSimulatedSymbols() {
    return [
        'success' => true,
        'data' => [
            'symbols' => [
                ['symbol' => 'R_100', 'display_name' => 'Volatility 100 Index', 'market' => 'synthetic'],
                ['symbol' => 'R_75', 'display_name' => 'Volatility 75 Index', 'market' => 'synthetic'],
                ['symbol' => 'R_50', 'display_name' => 'Volatility 50 Index', 'market' => 'synthetic'],
                ['symbol' => 'R_25', 'display_name' => 'Volatility 25 Index', 'market' => 'synthetic'],
                ['symbol' => 'R_10', 'display_name' => 'Volatility 10 Index', 'market' => 'synthetic'],
                ['symbol' => '1HZ100V', 'display_name' => 'Volatility 100 (1s) Index', 'market' => 'synthetic'],
                ['symbol' => '1HZ75V', 'display_name' => 'Volatility 75 (1s) Index', 'market' => 'synthetic'],
                ['symbol' => '1HZ50V', 'display_name' => 'Volatility 50 (1s) Index', 'market' => 'synthetic'],
                ['symbol' => '1HZ25V', 'display_name' => 'Volatility 25 (1s) Index', 'market' => 'synthetic'],
                ['symbol' => '1HZ10V', 'display_name' => 'Volatility 10 (1s) Index', 'market' => 'synthetic'],
                ['symbol' => 'frxEURUSD', 'display_name' => 'EUR/USD', 'market' => 'forex'],
                ['symbol' => 'frxGBPUSD', 'display_name' => 'GBP/USD', 'market' => 'forex'],
                ['symbol' => 'frxUSDJPY', 'display_name' => 'USD/JPY', 'market' => 'forex']
            ]
        ],
        'message' => 'Symbols retrieved'
    ];
}
