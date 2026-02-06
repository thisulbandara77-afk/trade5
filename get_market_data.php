<?php
/**
 * OMRIX Market Data Endpoint
 * Returns market analysis data for the analyzer dashboard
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

$symbol = sanitizeInput($data['symbol'] ?? 'R_100');
$timeframe = sanitizeInput($data['timeframe'] ?? '1m');

$userId = getCurrentUserId();

try {
    // Get market data from cache or API
    $marketData = getMarketData($symbol, $timeframe);
    
    // Perform analysis
    $analysis = performMarketAnalysis($marketData, $symbol, $timeframe);
    
    // Log analysis
    logAnalysis($userId, $analysis);
    
    jsonResponse(true, $analysis, 'Market analysis complete');
    
} catch (Exception $e) {
    error_log("Market data error: " . $e->getMessage());
    jsonResponse(false, null, 'Failed to get market data', 500);
}

/**
 * Get market data (with caching)
 */
function getMarketData($symbol, $timeframe) {
    $db = Database::getInstance();
    
    // Check cache
    $cacheKey = $symbol . '_' . $timeframe;
    $cached = $db->fetchOne(
        "SELECT data FROM market_data_cache 
         WHERE symbol = ? AND data_type = ? AND expires_at > NOW()",
        [$symbol, $timeframe]
    );
    
    if ($cached) {
        return json_decode($cached['data'], true);
    }
    
    // Generate simulated market data
    // In production, fetch from Deriv API
    $data = generateMarketData($symbol, $timeframe);
    
    // Cache the data
    $expires = date('Y-m-d H:i:s', time() + 60); // 1 minute cache
    $db->insert('market_data_cache', [
        'symbol' => $symbol,
        'market_type' => 'synthetic',
        'data_type' => $timeframe,
        'data' => json_encode($data),
        'expires_at' => $expires
    ]);
    
    return $data;
}

/**
 * Generate simulated market data
 */
function generateMarketData($symbol, $timeframe) {
    $granularity = getGranularity($timeframe);
    $count = 100;
    
    $candles = [];
    $basePrice = getBasePrice($symbol);
    
    $now = time();
    
    for ($i = $count; $i >= 0; $i--) {
        $timestamp = $now - ($i * $granularity);
        
        // Add some randomness but maintain trend
        $trend = sin($i / 10) * 10;
        $noise = mt_rand(-50, 50) / 10;
        
        $open = $basePrice + $trend + $noise;
        $close = $open + (mt_rand(-30, 30) / 10);
        $high = max($open, $close) + (mt_rand(0, 20) / 10);
        $low = min($open, $close) - (mt_rand(0, 20) / 10);
        $volume = mt_rand(1000, 10000);
        
        $candles[] = [
            'time' => $timestamp * 1000,
            'open' => round($open, 2),
            'high' => round($high, 2),
            'low' => round($low, 2),
            'close' => round($close, 2),
            'volume' => $volume
        ];
        
        $basePrice = $close;
    }
    
    return [
        'symbol' => $symbol,
        'timeframe' => $timeframe,
        'candles' => $candles,
        'current_price' => end($candles)['close'],
        'timestamp' => time()
    ];
}

/**
 * Perform market analysis
 */
function performMarketAnalysis($marketData, $symbol, $timeframe) {
    $candles = $marketData['candles'];
    $currentPrice = $marketData['current_price'];
    
    // Calculate indicators
    $sma20 = calculateSMA($candles, 20);
    $sma50 = calculateSMA($candles, 50);
    $rsi = calculateRSI($candles, 14);
    $atr = calculateATR($candles, 14);
    $volatility = calculateVolatility($candles);
    
    // Determine trend
    $trend = determineTrend($candles, $sma20, $sma50);
    
    // Calculate support and resistance
    $levels = calculateSupportResistance($candles);
    
    // Determine trade bias
    $bias = determineTradeBias($trend, $rsi, $currentPrice, $levels);
    
    // Calculate trade quality score
    $qualityScore = calculateQualityScore($trend, $volatility, $rsi, $currentPrice, $levels);
    
    // Calculate risk-reward
    $riskReward = calculateRiskReward($currentPrice, $levels, $bias);
    
    // Position size recommendation
    $positionSize = calculatePositionSize($atr, $currentPrice);
    
    // Warnings
    $warnings = generateWarnings($volatility, $qualityScore, $rsi);
    
    return [
        'symbol' => $symbol,
        'timeframe' => $timeframe,
        'current_price' => $currentPrice,
        'timestamp' => time(),
        'market_condition' => $trend['condition'],
        'trade_bias' => $bias['direction'],
        'confidence' => $bias['confidence'],
        'trade_quality_score' => $qualityScore,
        'volatility_index' => round($volatility, 2),
        'trend_strength' => round($trend['strength'], 2),
        'indicators' => [
            'sma20' => $sma20,
            'sma50' => $sma50,
            'rsi' => round($rsi, 2),
            'atr' => round($atr, 2)
        ],
        'levels' => [
            'support' => round($levels['support'], 2),
            'resistance' => round($levels['resistance'], 2),
            'pivot' => round($levels['pivot'], 2)
        ],
        'risk_reward_ratio' => round($riskReward, 2),
        'recommended_position_size' => round($positionSize, 2),
        'warnings' => $warnings,
        'recommendation' => generateRecommendation($bias, $qualityScore, $warnings)
    ];
}

// Technical indicator functions

function calculateSMA($candles, $period) {
    $closes = array_column($candles, 'close');
    $slice = array_slice($closes, -$period);
    return array_sum($slice) / count($slice);
}

function calculateRSI($candles, $period) {
    $closes = array_column($candles, 'close');
    $gains = 0;
    $losses = 0;
    
    for ($i = count($closes) - $period; $i < count($closes); $i++) {
        $change = $closes[$i] - $closes[$i - 1];
        if ($change > 0) {
            $gains += $change;
        } else {
            $losses += abs($change);
        }
    }
    
    $avgGain = $gains / $period;
    $avgLoss = $losses / $period;
    
    if ($avgLoss == 0) return 100;
    
    $rs = $avgGain / $avgLoss;
    return 100 - (100 / (1 + $rs));
}

function calculateATR($candles, $period) {
    $trValues = [];
    
    for ($i = count($candles) - $period; $i < count($candles); $i++) {
        $high = $candles[$i]['high'];
        $low = $candles[$i]['low'];
        $prevClose = $candles[$i - 1]['close'] ?? $candles[$i]['open'];
        
        $tr1 = $high - $low;
        $tr2 = abs($high - $prevClose);
        $tr3 = abs($low - $prevClose);
        
        $trValues[] = max($tr1, $tr2, $tr3);
    }
    
    return array_sum($trValues) / count($trValues);
}

function calculateVolatility($candles) {
    $closes = array_column($candles, 'close');
    $returns = [];
    
    for ($i = 1; $i < count($closes); $i++) {
        $returns[] = ($closes[$i] - $closes[$i - 1]) / $closes[$i - 1];
    }
    
    $mean = array_sum($returns) / count($returns);
    $variance = 0;
    
    foreach ($returns as $return) {
        $variance += pow($return - $mean, 2);
    }
    
    $stdDev = sqrt($variance / count($returns));
    return $stdDev * 100 * sqrt(252); // Annualized volatility
}

function determineTrend($candles, $sma20, $sma50) {
    $currentPrice = end($candles)['close'];
    
    $strength = 0;
    $condition = 'neutral';
    
    if ($sma20 > $sma50) {
        $condition = 'bullish';
        $strength = ($sma20 - $sma50) / $sma50 * 100;
    } elseif ($sma20 < $sma50) {
        $condition = 'bearish';
        $strength = ($sma50 - $sma20) / $sma50 * 100;
    }
    
    // Add price position relative to MAs
    if ($currentPrice > $sma20) {
        $strength += 0.5;
    }
    
    return [
        'condition' => $condition,
        'strength' => min($strength, 10)
    ];
}

function calculateSupportResistance($candles) {
    $lows = array_column($candles, 'low');
    $highs = array_column($candles, 'high');
    
    sort($lows);
    rsort($highs);
    
    $support = array_sum(array_slice($lows, 0, 5)) / 5;
    $resistance = array_sum(array_slice($highs, 0, 5)) / 5;
    $pivot = ($support + $resistance) / 2;
    
    return [
        'support' => $support,
        'resistance' => $resistance,
        'pivot' => $pivot
    ];
}

function determineTradeBias($trend, $rsi, $currentPrice, $levels) {
    $direction = 'neutral';
    $confidence = 50;
    
    // RSI conditions
    $rsiOversold = $rsi < 30;
    $rsiOverbought = $rsi > 70;
    
    // Price position
    $nearSupport = abs($currentPrice - $levels['support']) / $currentPrice < 0.01;
    $nearResistance = abs($currentPrice - $levels['resistance']) / $currentPrice < 0.01;
    
    if ($trend['condition'] === 'bullish' && ($rsiOversold || $nearSupport)) {
        $direction = 'buy';
        $confidence = 60 + $trend['strength'] * 3;
    } elseif ($trend['condition'] === 'bearish' && ($rsiOverbought || $nearResistance)) {
        $direction = 'sell';
        $confidence = 60 + $trend['strength'] * 3;
    }
    
    return [
        'direction' => $direction,
        'confidence' => min(round($confidence), 95)
    ];
}

function calculateQualityScore($trend, $volatility, $rsi, $currentPrice, $levels) {
    $score = 50;
    
    // Trend alignment
    if ($trend['condition'] !== 'neutral') {
        $score += $trend['strength'] * 2;
    }
    
    // Volatility check (optimal range 15-35%)
    if ($volatility >= 15 && $volatility <= 35) {
        $score += 10;
    } elseif ($volatility > 50) {
        $score -= 10;
    }
    
    // RSI favorability
    if ($rsi >= 30 && $rsi <= 70) {
        $score += 5;
    }
    
    // Distance from levels
    $range = $levels['resistance'] - $levels['support'];
    $position = ($currentPrice - $levels['support']) / $range;
    
    if ($position > 0.3 && $position < 0.7) {
        $score += 5;
    }
    
    return min(max(round($score), 0), 100);
}

function calculateRiskReward($currentPrice, $levels, $bias) {
    $range = $levels['resistance'] - $levels['support'];
    
    if ($bias['direction'] === 'buy') {
        $risk = $currentPrice - $levels['support'];
        $reward = $levels['resistance'] - $currentPrice;
    } elseif ($bias['direction'] === 'sell') {
        $risk = $levels['resistance'] - $currentPrice;
        $reward = $currentPrice - $levels['support'];
    } else {
        return 1;
    }
    
    if ($risk <= 0) return 1;
    
    return $reward / $risk;
}

function calculatePositionSize($atr, $currentPrice) {
    $riskPercent = 2; // 2% risk per trade
    $accountBalance = 10000; // Default paper balance
    
    $riskAmount = $accountBalance * ($riskPercent / 100);
    $stopLoss = $atr * 2; // 2x ATR stop
    
    if ($stopLoss <= 0) return 0;
    
    $positionSize = $riskAmount / $stopLoss;
    
    return min($positionSize, $accountBalance * 0.1); // Max 10% of account
}

function generateWarnings($volatility, $qualityScore, $rsi) {
    $warnings = [];
    
    if ($volatility > 50) {
        $warnings[] = 'High volatility detected - reduce position size';
    }
    
    if ($qualityScore < 40) {
        $warnings[] = 'Low trade quality - consider waiting';
    }
    
    if ($rsi > 80 || $rsi < 20) {
        $warnings[] = 'Extreme RSI levels - potential reversal imminent';
    }
    
    if ($qualityScore < 30) {
        $warnings[] = 'NO TRADE - Conditions unfavorable';
    }
    
    return $warnings;
}

function generateRecommendation($bias, $qualityScore, $warnings) {
    if (in_array('NO TRADE - Conditions unfavorable', $warnings)) {
        return 'WAIT';
    }
    
    if ($qualityScore < 50) {
        return 'CAUTION';
    }
    
    if ($bias['direction'] === 'neutral') {
        return 'NEUTRAL';
    }
    
    return strtoupper($bias['direction']);
}

function getGranularity($timeframe) {
    $map = [
        '1m' => 60,
        '5m' => 300,
        '15m' => 900,
        '1h' => 3600,
        '4h' => 14400,
        '1d' => 86400
    ];
    
    return $map[$timeframe] ?? 60;
}

function getBasePrice($symbol) {
    $prices = [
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
    
    return $prices[$symbol] ?? 100;
}

function logAnalysis($userId, $analysis) {
    try {
        $db = Database::getInstance();
        $db->insert('analysis_logs', [
            'user_id' => $userId,
            'symbol' => $analysis['symbol'],
            'market_type' => 'synthetic',
            'timeframe' => $analysis['timeframe'],
            'trade_bias' => $analysis['trade_bias'],
            'confidence_score' => $analysis['confidence'],
            'volatility_index' => $analysis['volatility_index'],
            'trend_strength' => $analysis['trend_strength'],
            'support_level' => $analysis['levels']['support'],
            'resistance_level' => $analysis['levels']['resistance'],
            'risk_reward_ratio' => $analysis['risk_reward_ratio'],
            'recommended_position_size' => $analysis['recommended_position_size'],
            'market_condition' => $analysis['market_condition'],
            'warning_flags' => implode(', ', $analysis['warnings'])
        ]);
    } catch (Exception $e) {
        error_log("Failed to log analysis: " . $e->getMessage());
    }
}
