# OMRIX - Derivatives Market Analyzer & Paper Trading Platform

> **"Face Everything. Rise Above All."**

## Overview

OMRIX is a professional derivatives market analyzer and paper trading platform designed for traders who want to analyze volatility indices and practice their strategies without risking real capital.

## Features

### Market Analyzer
- Real-time technical analysis
- Trade bias detection (Buy/Sell/Neutral)
- Trade Quality Score (0-100)
- Volatility indicators
- Support/Resistance levels
- Risk-to-Reward calculations
- Position size recommendations
- "NO TRADE" warnings for poor conditions

### Paper Trading
- $10,000 virtual starting balance
- Simulated trades with real market conditions
- Complete trade history
- Performance statistics (win rate, profit factor, drawdown)
- Risk-free strategy testing

### Security
- AES-256-GCM encryption for API tokens
- Secure PHP sessions with HTTP-only cookies
- CSRF protection
- Password hashing with Argon2id
- Comprehensive audit logging
- Rate limiting

## Technology Stack

- **Frontend**: HTML5, CSS3, JavaScript (Vanilla)
- **Backend**: PHP 8.0+
- **Database**: MySQL 5.7+
- **Web Server**: Apache with mod_rewrite

## Installation

### Prerequisites

- PHP 8.0 or higher
- MySQL 5.7 or higher
- Apache web server with mod_rewrite
- SSL certificate (recommended for production)

### Step 1: Clone/Upload Files

Upload all files to your web server document root or a subdirectory.

### Step 2: Create Database

1. Create a new MySQL database named `omrix`
2. Import the database schema:
   ```bash
   mysql -u username -p omrix < database.sql
   ```

### Step 3: Configure Database Connection

Edit `includes/config.php` and update the database credentials:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'omrix');
define('DB_USER', 'your_db_username');
define('DB_PASS', 'your_strong_password');
```

### Step 4: Set Encryption Keys

In `includes/config.php`, set secure encryption keys:

```php
// Generate with: openssl rand -base64 32
define('ENCRYPTION_KEY', 'your_32_byte_encryption_key_here_');
define('CSRF_TOKEN_SECRET', 'your_csrf_secret_here');
```

### Step 5: Set File Permissions

```bash
chmod 755 /path/to/omrix
chmod 777 /path/to/omrix/logs  # For error logging
```

### Step 6: Configure Web Server

Ensure Apache mod_rewrite is enabled and `.htaccess` files are allowed.

For Nginx, add the following to your server block:

```nginx
location / {
    try_files $uri $uri/ /index.html;
}

location ~ ^/(includes|logs|config) {
    deny all;
    return 403;
}

location ~ \.(sql|log|ini|conf|env)$ {
    deny all;
    return 403;
}
```

### Step 7: Enable HTTPS (Production)

Uncomment the HTTPS redirect in `.htaccess`:

```apache
RewriteCond %{HTTPS} off
RewriteRule ^(.*)$ https://%{HTTP_HOST}/$1 [R=301,L]
```

## Usage

### First Time Setup

1. Navigate to your OMRIX installation URL
2. Click "Get Started" to create an account
3. Log in with your credentials
4. Enter your Deriv API token (Demo recommended for paper trading)
5. Start analyzing markets and placing paper trades

### Getting a Deriv API Token

1. Log in to your [Deriv](https://app.deriv.com) account
2. Go to Account Settings → API Token
3. Create a new token with appropriate permissions
4. Copy and paste the token into OMRIX

## Security Considerations

### Critical Security Settings

1. **Always use HTTPS in production**
2. **Keep encryption keys secret** - Never commit them to version control
3. **Regularly update PHP and MySQL** to latest stable versions
4. **Monitor audit logs** for suspicious activity
5. **Use strong passwords** for database and admin accounts
6. **Enable two-factor authentication** on your Deriv account

### File Permissions

- PHP files: 644
- Directories: 755
- Logs directory: 777 (or 755 with proper ownership)

### Database Security

- Use a dedicated database user with minimal privileges
- Never use root user for application
- Regular database backups recommended

## API Integration

OMRIX uses the official Deriv WebSocket API for market data. All API tokens are:

- Encrypted with AES-256-GCM before storage
- Never exposed to the frontend
- Used only server-side for API requests

## Troubleshooting

### Common Issues

**"Database connection failed"**
- Check database credentials in `includes/config.php`
- Ensure MySQL is running
- Verify database exists

**"CSRF token validation failed"**
- Clear browser cookies
- Check system time is correct
- Ensure sessions are working

**"Unable to save API token"**
- Verify encryption key is set correctly
- Check database permissions
- Review error logs

### Error Logs

Check the following locations for errors:
- `logs/error.log` - PHP errors
- `logs/php_errors.log` - PHP-specific errors
- Apache/Nginx error logs

## Legal Disclaimer

**IMPORTANT:** OMRIX is for educational and demonstration purposes only.

- This is **NOT financial advice**
- Trading involves substantial risk of loss
- Past performance does not guarantee future results
- Always conduct your own research
- Consider seeking advice from a licensed financial advisor

OMRIX does not:
- Provide investment advice
- Guarantee profits
- Store real trading funds
- Execute live trades (paper trading only)

## License

Copyright © 2024 OMRIX. All rights reserved.

## Support

For support and questions:
- Help Center: [your-support-url]
- Email: support@yourdomain.com
- Documentation: [your-docs-url]

## Acknowledgments

- Deriv API for market data
- Inter font family by Rasmus Andersson
- JetBrains Mono font family

---

**Trade responsibly. Never risk more than you can afford to lose.**
