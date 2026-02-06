# OMRIX Deployment Guide

## Security Checklist

### Pre-Deployment

- [ ] Change default database credentials
- [ ] Generate secure encryption keys
- [ ] Enable HTTPS/SSL
- [ ] Configure security headers
- [ ] Set proper file permissions
- [ ] Disable directory listing
- [ ] Protect sensitive files (.htaccess, .sql, .log)
- [ ] Enable error logging (disable display)
- [ ] Configure rate limiting
- [ ] Set up backup strategy

### Post-Deployment

- [ ] Test all authentication flows
- [ ] Verify CSRF protection works
- [ ] Confirm API token encryption
- [ ] Check session security
- [ ] Validate input sanitization
- [ ] Review audit logs are recording
- [ ] Test rate limiting functionality
- [ ] Verify HTTPS redirects

## Environment Configuration

### Production Settings

Edit `includes/config.php`:

```php
// Production mode
define('APP_ENV', 'production');
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// HTTPS only
define('APP_URL', 'https://yourdomain.com');

// Secure session settings
ini_set('session.cookie_secure', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');
```

### SSL/HTTPS Setup

1. Obtain SSL certificate (Let's Encrypt recommended)
2. Configure Apache/Nginx for HTTPS
3. Force HTTPS redirects in .htaccess
4. Update HSTS headers

### Database Security

```sql
-- Create dedicated user
CREATE USER 'omrix_app'@'localhost' IDENTIFIED BY 'strong_random_password';

-- Grant minimal privileges
GRANT SELECT, INSERT, UPDATE, DELETE ON omrix.* TO 'omrix_app'@'localhost';
FLUSH PRIVILEGES;
```

## Server Requirements

### Minimum Requirements

- PHP 8.0+
- MySQL 5.7+ or MariaDB 10.3+
- Apache 2.4+ with mod_rewrite
- 512MB RAM
- 1GB disk space

### Recommended

- PHP 8.1+
- MySQL 8.0+
- Apache 2.4+ or Nginx 1.18+
- 1GB+ RAM
- SSD storage
- SSL certificate

### PHP Extensions Required

- mysqli/pdo_mysql
- openssl
- json
- session
- mbstring

## Performance Optimization

### Enable OPcache

```ini
opcache.enable=1
opcache.memory_consumption=128
opcache.interned_strings_buffer=8
opcache.max_accelerated_files=4000
opcache.revalidate_freq=60
opcache.fast_shutdown=1
```

### Database Optimization

```sql
-- Add additional indexes if needed
ALTER TABLE paper_trades ADD INDEX idx_user_status (user_id, status);
ALTER TABLE analysis_logs ADD INDEX idx_user_created (user_id, created_at);

-- Optimize tables regularly
OPTIMIZE TABLE paper_trades;
OPTIMIZE TABLE analysis_logs;
OPTIMIZE TABLE audit_logs;
```

### Caching Strategy

- Market data cached for 60 seconds
- Analysis results cached per request
- Consider Redis for session storage in high-traffic scenarios

## Monitoring

### Log Files to Monitor

- `/var/log/apache2/error.log` - Apache errors
- `/var/log/mysql/error.log` - MySQL errors
- `logs/error.log` - Application errors
- `logs/php_errors.log` - PHP errors

### Key Metrics

- Login success/failure rates
- API response times
- Database query performance
- Error rates
- Active sessions

### Alert Thresholds

- Failed logins > 10/minute
- 500 errors > 5/minute
- Database connections > 80% of max
- Disk space > 85% full

## Backup Strategy

### Database Backups

```bash
#!/bin/bash
# Daily backup script
DATE=$(date +%Y%m%d)
mysqldump -u backup_user -p'password' omrix > /backups/omrix_$DATE.sql
gzip /backups/omrix_$DATE.sql
# Keep last 30 days
find /backups -name "omrix_*.sql.gz" -mtime +30 -delete
```

### File Backups

- Backup application files daily
- Store backups offsite
- Test restore procedures monthly

## Security Hardening

### Apache Hardening

```apache
# Disable server tokens
ServerTokens Prod
ServerSignature Off

# Limit request body size
LimitRequestBody 1048576

# Timeout settings
Timeout 30
KeepAliveTimeout 5
```

### PHP Hardening

```ini
; Disable dangerous functions
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source

; Limit resource usage
max_execution_time = 30
max_input_time = 30
memory_limit = 128M
upload_max_filesize = 2M
post_max_size = 2M
max_input_vars = 1000

; Session security
session.cookie_httponly = 1
session.cookie_secure = 1
session.use_only_cookies = 1
session.use_strict_mode = 1
session.gc_maxlifetime = 7200
```

### MySQL Hardening

```ini
# Disable remote root access
bind-address = 127.0.0.1

# Secure file permissions
chmod 600 /etc/mysql/my.cnf

# Regular security updates
```

## Troubleshooting

### Common Deployment Issues

**500 Internal Server Error**
- Check file permissions
- Review Apache error logs
- Verify .htaccess syntax
- Check PHP error logs

**Database Connection Errors**
- Verify credentials
- Check MySQL is running
- Confirm database exists
- Test connection manually

**Session Issues**
- Check session save path permissions
- Verify cookie settings
- Clear browser cookies
- Check disk space

**CSRF Token Errors**
- Synchronize server time
- Check session is working
- Verify token generation
- Clear browser cache

## Update Procedures

### Minor Updates

1. Backup current installation
2. Upload new files (excluding config.php)
3. Run database migrations if needed
4. Clear caches
5. Test functionality

### Major Updates

1. Full backup (files + database)
2. Create maintenance page
3. Upload new files
4. Run all database migrations
5. Update configuration
6. Test thoroughly
7. Remove maintenance page

## Support Contacts

- Technical Support: support@yourdomain.com
- Security Issues: security@yourdomain.com
- Documentation: https://docs.yourdomain.com

---

**Last Updated:** 2024
**Version:** 1.0.0
