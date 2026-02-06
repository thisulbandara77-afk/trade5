<?php
/**
 * OMRIX Get Paper Trading History
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

// Start session and require auth
$authAutoCheck = false;
require_once __DIR__ . '/includes/auth_check.php';
requireAuthAPI();

// Only accept GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, null, 'Invalid request method', 405);
}

$userId = getCurrentUserId();
$status = sanitizeInput($_GET['status'] ?? 'all');
$limit = min(intval($_GET['limit'] ?? 50), 100);

try {
    $db = Database::getInstance();
    
    // Get account info
    $account = $db->fetchOne(
        "SELECT * FROM paper_trading_accounts WHERE user_id = ?",
        [$userId]
    );
    
    // Build query
    $sql = "SELECT * FROM paper_trades WHERE user_id = ?";
    $params = [$userId];
    
    if ($status !== 'all' && in_array($status, ['open', 'won', 'lost', 'cancelled'])) {
        $sql .= " AND status = ?";
        $params[] = $status;
    }
    
    $sql .= " ORDER BY opened_at DESC LIMIT ?";
    $params[] = $limit;
    
    $trades = $db->fetchAll($sql, $params);
    
    // Calculate statistics
    $stats = $db->fetchOne(
        "SELECT 
            COUNT(*) as total_trades,
            SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as winning_trades,
            SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) as losing_trades,
            SUM(profit_loss) as total_pnl
         FROM paper_trades 
         WHERE user_id = ? AND status != 'open'",
        [$userId]
    );
    
    $winRate = $stats['total_trades'] > 0 
        ? round(($stats['winning_trades'] / $stats['total_trades']) * 100, 2) 
        : 0;
    
    jsonResponse(true, [
        'account' => $account,
        'trades' => $trades,
        'statistics' => [
            'total_trades' => intval($stats['total_trades']),
            'winning_trades' => intval($stats['winning_trades']),
            'losing_trades' => intval($stats['losing_trades']),
            'win_rate' => $winRate,
            'total_pnl' => floatval($stats['total_pnl'] ?? 0)
        ]
    ], 'Trades retrieved');
    
} catch (Exception $e) {
    error_log("Get paper trades error: " . $e->getMessage());
    jsonResponse(false, null, 'Failed to retrieve trades', 500);
}
