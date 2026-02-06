-- =====================================================
-- OMRIX DATABASE SCHEMA
-- Derivatives Market Analyzer + Paper Trading Platform
-- =====================================================

-- Create database
CREATE DATABASE IF NOT EXISTS omrix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE omrix;

-- =====================================================
-- TABLE: users
-- User account information
-- =====================================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(50),
    last_name VARCHAR(50),
    country VARCHAR(100),
    timezone VARCHAR(50) DEFAULT 'UTC',
    email_verified TINYINT(1) DEFAULT 0,
    verification_token VARCHAR(255),
    reset_token VARCHAR(255),
    reset_token_expires DATETIME,
    account_status ENUM('active', 'suspended', 'pending') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login DATETIME,
    login_attempts INT DEFAULT 0,
    locked_until DATETIME,
    INDEX idx_email (email),
    INDEX idx_username (username),
    INDEX idx_status (account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: deriv_tokens
-- Encrypted Deriv API tokens (NEVER store plaintext)
-- =====================================================
CREATE TABLE IF NOT EXISTS deriv_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_encrypted TEXT NOT NULL,
    token_iv VARCHAR(255) NOT NULL,
    token_tag VARCHAR(255) NOT NULL,
    account_type ENUM('demo', 'real') DEFAULT 'demo',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_used DATETIME,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: paper_trading_accounts
-- Virtual trading accounts for each user
-- =====================================================
CREATE TABLE IF NOT EXISTS paper_trading_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    account_name VARCHAR(100) DEFAULT 'Primary Paper Account',
    virtual_balance DECIMAL(15, 2) DEFAULT 10000.00,
    currency VARCHAR(3) DEFAULT 'USD',
    total_trades INT DEFAULT 0,
    winning_trades INT DEFAULT 0,
    losing_trades INT DEFAULT 0,
    total_profit_loss DECIMAL(15, 2) DEFAULT 0.00,
    max_drawdown DECIMAL(15, 2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: paper_trades
-- Simulated trade records
-- =====================================================
CREATE TABLE IF NOT EXISTS paper_trades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    account_id INT NOT NULL,
    trade_type ENUM('buy', 'sell') NOT NULL,
    symbol VARCHAR(20) NOT NULL,
    market_type ENUM('forex', 'synthetic', 'crypto', 'commodities', 'indices') NOT NULL,
    entry_price DECIMAL(15, 5) NOT NULL,
    exit_price DECIMAL(15, 5),
    stake_amount DECIMAL(15, 2) NOT NULL,
    contract_type ENUM('call', 'put', 'touch', 'notouch', 'callspread', 'putspread') NOT NULL,
    duration INT NOT NULL,
    duration_unit ENUM('t', 's', 'm', 'h', 'd') NOT NULL,
    payout DECIMAL(15, 2),
    profit_loss DECIMAL(15, 2),
    status ENUM('open', 'won', 'lost', 'cancelled') DEFAULT 'open',
    trade_quality_score INT,
    volatility_at_entry DECIMAL(5, 2),
    risk_reward_ratio DECIMAL(5, 2),
    notes TEXT,
    opened_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES paper_trading_accounts(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_account_id (account_id),
    INDEX idx_symbol (symbol),
    INDEX idx_status (status),
    INDEX idx_opened_at (opened_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: analysis_logs
-- Market analysis history and signals
-- =====================================================
CREATE TABLE IF NOT EXISTS analysis_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    symbol VARCHAR(20) NOT NULL,
    market_type ENUM('forex', 'synthetic', 'crypto', 'commodities', 'indices') NOT NULL,
    timeframe VARCHAR(10) NOT NULL,
    analysis_type ENUM('technical', 'sentiment', 'combined') DEFAULT 'combined',
    trade_bias ENUM('buy', 'sell', 'neutral') NOT NULL,
    confidence_score INT NOT NULL,
    volatility_index DECIMAL(5, 2),
    trend_strength DECIMAL(5, 2),
    support_level DECIMAL(15, 5),
    resistance_level DECIMAL(15, 5),
    risk_reward_ratio DECIMAL(5, 2),
    recommended_position_size DECIMAL(15, 2),
    entry_signal TEXT,
    exit_signal TEXT,
    indicators_data JSON,
    market_condition VARCHAR(50),
    warning_flags TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_symbol (symbol),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: audit_logs
-- Security and activity audit trail
-- =====================================================
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    action_type ENUM('login', 'logout', 'trade', 'api_access', 'settings_change', 'security', 'error') NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    details JSON,
    status ENUM('success', 'failure', 'warning') DEFAULT 'success',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_action_type (action_type),
    INDEX idx_created_at (created_at),
    INDEX idx_ip_address (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: csrf_tokens
-- CSRF protection token storage
-- =====================================================
CREATE TABLE IF NOT EXISTS csrf_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(255) NOT NULL,
    token VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    used TINYINT(1) DEFAULT 0,
    INDEX idx_session_id (session_id),
    INDEX idx_token (token),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: market_data_cache
-- Cached market data to reduce API calls
-- =====================================================
CREATE TABLE IF NOT EXISTS market_data_cache (
    id INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(20) NOT NULL,
    market_type ENUM('forex', 'synthetic', 'crypto', 'commodities', 'indices') NOT NULL,
    data_type VARCHAR(50) NOT NULL,
    data JSON NOT NULL,
    cached_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    INDEX idx_symbol (symbol),
    INDEX idx_data_type (data_type),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: user_settings
-- User preferences and settings
-- =====================================================
CREATE TABLE IF NOT EXISTS user_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    default_symbol VARCHAR(20) DEFAULT 'R_100',
    default_timeframe VARCHAR(10) DEFAULT '1m',
    risk_per_trade DECIMAL(5, 2) DEFAULT 2.00,
    max_daily_loss DECIMAL(15, 2) DEFAULT 100.00,
    enable_notifications TINYINT(1) DEFAULT 1,
    enable_sound_alerts TINYINT(1) DEFAULT 1,
    theme_preference VARCHAR(20) DEFAULT 'dark',
    language VARCHAR(10) DEFAULT 'en',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- INSERT DEFAULT DATA
-- =====================================================

-- Create default paper trading account for demo purposes
-- (This will be created automatically when users register)

-- =====================================================
-- STORED PROCEDURES
-- =====================================================

DELIMITER //

-- Procedure to create paper trading account for new user
CREATE PROCEDURE IF NOT EXISTS CreatePaperTradingAccount(
    IN p_user_id INT,
    IN p_account_name VARCHAR(100),
    IN p_initial_balance DECIMAL(15, 2)
)
BEGIN
    INSERT INTO paper_trading_accounts (user_id, account_name, virtual_balance)
    VALUES (p_user_id, p_account_name, p_initial_balance);
END //

-- Procedure to log audit events
CREATE PROCEDURE IF NOT EXISTS LogAuditEvent(
    IN p_user_id INT,
    IN p_action VARCHAR(100),
    IN p_action_type VARCHAR(20),
    IN p_ip_address VARCHAR(45),
    IN p_user_agent TEXT,
    IN p_details JSON,
    IN p_status VARCHAR(10)
)
BEGIN
    INSERT INTO audit_logs (user_id, action, action_type, ip_address, user_agent, details, status)
    VALUES (p_user_id, p_action, p_action_type, p_ip_address, p_user_agent, p_details, p_status);
END //

-- Procedure to update paper trade statistics
CREATE PROCEDURE IF NOT EXISTS UpdatePaperTradeStats(
    IN p_account_id INT,
    IN p_profit_loss DECIMAL(15, 2)
)
BEGIN
    UPDATE paper_trading_accounts
    SET 
        total_trades = total_trades + 1,
        winning_trades = winning_trades + CASE WHEN p_profit_loss > 0 THEN 1 ELSE 0 END,
        losing_trades = losing_trades + CASE WHEN p_profit_loss <= 0 THEN 1 ELSE 0 END,
        total_profit_loss = total_profit_loss + p_profit_loss,
        virtual_balance = virtual_balance + p_profit_loss,
        updated_at = NOW()
    WHERE id = p_account_id;
END //

DELIMITER ;

-- =====================================================
-- VIEWS
-- =====================================================

-- View for user trading performance summary
CREATE OR REPLACE VIEW user_performance_summary AS
SELECT 
    u.id AS user_id,
    u.username,
    u.email,
    pta.id AS account_id,
    pta.virtual_balance,
    pta.total_trades,
    pta.winning_trades,
    pta.losing_trades,
    CASE 
        WHEN pta.total_trades > 0 THEN ROUND((pta.winning_trades / pta.total_trades) * 100, 2)
        ELSE 0 
    END AS win_rate,
    pta.total_profit_loss,
    CASE 
        WHEN pta.losing_trades > 0 THEN ROUND(pta.winning_trades / pta.losing_trades, 2)
        ELSE NULL 
    END AS profit_factor
FROM users u
LEFT JOIN paper_trading_accounts pta ON u.id = pta.user_id;

-- View for recent analysis with user info
CREATE OR REPLACE VIEW recent_analysis AS
SELECT 
    al.*,
    u.username,
    u.email
FROM analysis_logs al
JOIN users u ON al.user_id = u.id
WHERE al.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
ORDER BY al.created_at DESC;

-- =====================================================
-- TRIGGERS
-- =====================================================

DELIMITER //

-- Trigger to create default settings when user registers
CREATE TRIGGER IF NOT EXISTS after_user_insert
AFTER INSERT ON users
FOR EACH ROW
BEGIN
    -- Create default paper trading account
    INSERT INTO paper_trading_accounts (user_id, account_name, virtual_balance)
    VALUES (NEW.id, 'Primary Paper Account', 10000.00);
    
    -- Create default user settings
    INSERT INTO user_settings (user_id)
    VALUES (NEW.id);
END //

DELIMITER ;

-- =====================================================
-- SECURITY NOTES
-- =====================================================
-- 
-- 1. All passwords are hashed using PHP's password_hash()
-- 2. API tokens are encrypted using AES-256-GCM
-- 3. All queries use prepared statements
-- 4. CSRF tokens are validated on state-changing operations
-- 5. Audit logs track all sensitive actions
-- 6. Failed login attempts are tracked and accounts can be locked
--
-- =====================================================
