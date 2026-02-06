<?php
/**
 * OMRIX Reset Paper Account
 * Resets paper trading account to default balance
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

$userId = getCurrentUserId();

try {
    $db = Database::getInstance();
    
    // Get account ID
    $account = $db->fetchOne(
        "SELECT id FROM paper_trading_accounts WHERE user_id = ?",
        [$userId]
    );
    
    if (!$account) {
        jsonResponse(false, null, 'Paper account not found', 404);
    }
    
    // Start transaction
    $db->beginTransaction();
    
    // Reset account
    $db->update('paper_trading_accounts', [
        'virtual_balance' => DEFAULT_VIRTUAL_BALANCE,
        'total_trades' => 0,
        'winning_trades' => 0,
        'losing_trades' => 0,
        'total_profit_loss' => 0,
        'max_drawdown' => 0
    ], 'id = ?', [$account['id']]);
    
    // Delete all trades for this account
    $db->delete('paper_trades', 'account_id = ?', [$account['id']]);
    
    // Commit
    $db->commit();
    
    // Log action
    logAuditEvent($userId, 'Paper account reset', 'settings_change', [], 'success');
    
    jsonResponse(true, [
        'new_balance' => DEFAULT_VIRTUAL_BALANCE,
        'message' => 'Paper account reset successfully'
    ], 'Account reset');
    
} catch (Exception $e) {
    if (isset($db)) {
        $db->rollback();
    }
    error_log("Reset paper account error: " . $e->getMessage());
    jsonResponse(false, null, 'Failed to reset account', 500);
}
