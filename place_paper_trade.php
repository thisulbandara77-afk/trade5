<?php
/**
 * OMRIX Paper Trading - Place Trade
 * Simulated trading with virtual balance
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

// Validate inputs
$symbol = sanitizeInput($data['symbol'] ?? '');
$tradeType = sanitizeInput($data['trade_type'] ?? ''); // 'buy' or 'sell'
$stake = floatval($data['stake'] ?? 0);
$duration = intval($data['duration'] ?? 5);
$durationUnit = sanitizeInput($data['duration_unit'] ?? 'm'); // t, s, m, h, d
$contractType = sanitizeInput($data['contract_type'] ?? 'call');

$userId = getCurrentUserId();

// Validation
if (empty($symbol)) {
    jsonResponse(false, null, 'Symbol is required', 400);
}

if (!in_array($tradeType, ['buy', 'sell'])) {
    jsonResponse(false, null, 'Invalid trade type', 400);
}

if ($stake < MIN_PAPER_STAKE || $stake > MAX_PAPER_STAKE) {
    jsonResponse(false, null, 'Stake must be between ' . MIN_PAPER_STAKE . ' and ' . MAX_PAPER_STAKE, 400);
}

if (!in_array($durationUnit, ['t', 's', 'm', 'h', 'd'])) {
    jsonResponse(false, null, 'Invalid duration unit', 400);
}

try {
    $db = Database::getInstance();
    
    // Get user's paper trading account
    $account = $db->fetchOne(
        "SELECT id, virtual_balance FROM paper_trading_accounts WHERE user_id = ? LIMIT 1",
        [$userId]
    );
    
    if (!$account) {
        jsonResponse(false, null, 'Paper trading account not found', 404);
    }
    
    // Check sufficient balance
    if ($account['virtual_balance'] < $stake) {
        jsonResponse(false, null, 'Insufficient virtual balance', 400);
    }
    
    // Get current price
    $currentPrice = getCurrentPrice($symbol);
    
    // Calculate potential payout (simulated 85% return)
    $payout = $stake * 1.85;
    
    // Start transaction
    $db->beginTransaction();
    
    // Deduct stake from balance
    $newBalance = $account['virtual_balance'] - $stake;
    $db->update('paper_trading_accounts', 
        ['virtual_balance' => $newBalance],
        'id = ?',
        [$account['id']]
    );
    
    // Create trade record
    $tradeId = $db->insert('paper_trades', [
        'user_id' => $userId,
        'account_id' => $account['id'],
        'trade_type' => $tradeType,
        'symbol' => $symbol,
        'market_type' => 'synthetic',
        'entry_price' => $currentPrice,
        'stake_amount' => $stake,
        'contract_type' => $contractType,
        'duration' => $duration,
        'duration_unit' => $durationUnit,
        'payout' => $payout,
        'status' => 'open'
    ]);
    
    // Commit transaction
    $db->commit();
    
    // Log trade
    logAuditEvent($userId, 'Paper trade placed', 'trade', [
        'trade_id' => $tradeId,
        'symbol' => $symbol,
        'type' => $tradeType,
        'stake' => $stake
    ], 'success');
    
    // Simulate trade outcome (in production, this would be handled by a cron job or webhook)
    // For demo, we'll resolve immediately
    $outcome = simulateTradeOutcome($tradeId, $tradeType, $currentPrice, $symbol, $stake, $payout);
    
    jsonResponse(true, [
        'trade_id' => $tradeId,
        'symbol' => $symbol,
        'trade_type' => $tradeType,
        'entry_price' => $currentPrice,
        'stake' => $stake,
        'payout' => $payout,
        'new_balance' => $outcome['balance'],
        'status' => $outcome['status'],
        'profit_loss' => $outcome['profit_loss'],
        'message' => 'Trade ' . $outcome['status']
    ], 'Trade placed successfully');
    
} catch (Exception $e) {
    if (isset($db)) {
        $db->rollback();
    }
    error_log("Place paper trade error: " . $e->getMessage());
    jsonResponse(false, null, 'Failed to place trade', 500);
}

/**
 * Get current price for symbol
 */
function getCurrentPrice($symbol) {
    $basePrices = [
        'R_100' => 5000,
        'R_75' => 3750,
        'R_50' => 2500,
        'R_25' => 1250,
        'R_10' => 500,
        '1HZ100V' => 100,
        '1HZ75V' => 75,
        '1HZ50V' => 50,
        '1HZ25V' => 25,
        '1HZ10V' => 10
    ];
    
    $base = $basePrices[$symbol] ?? 100;
    $variation = (mt_rand(-100, 100) / 10000) * $base;
    
    return round($base + $variation, 2);
}

/**
 * Simulate trade outcome
 */
function simulateTradeOutcome($tradeId, $tradeType, $entryPrice, $symbol, $stake, $payout) {
    $db = Database::getInstance();
    
    // Simulate price movement (50/50 for demo)
    $won = mt_rand(0, 100) > 45; // Slight edge to simulate realistic outcomes
    
    // Get exit price
    $exitPrice = getCurrentPrice($symbol);
    
    if ($won) {
        $profitLoss = $payout - $stake;
        $status = 'won';
    } else {
        $profitLoss = -$stake;
        $status = 'lost';
    }
    
    // Update trade
    $db->update('paper_trades', [
        'exit_price' => $exitPrice,
        'profit_loss' => $profitLoss,
        'status' => $status,
        'closed_at' => date('Y-m-d H:i:s')
    ], 'id = ?', [$tradeId]);
    
    // Update account balance and stats
    $account = $db->fetchOne("SELECT id, virtual_balance FROM paper_trading_accounts WHERE user_id = ?", 
        [getCurrentUserId()]);
    
    $newBalance = $account['virtual_balance'] + $payout;
    
    $db->query("CALL UpdatePaperTradeStats(?, ?)", [$account['id'], $profitLoss]);
    
    return [
        'status' => $status,
        'profit_loss' => $profitLoss,
        'balance' => $newBalance
    ];
}
