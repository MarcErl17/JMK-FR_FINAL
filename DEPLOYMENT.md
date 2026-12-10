# JMK FR FOODHOUSE - Production Deployment Guide (Linux VPS)

This guide prepares the existing PHP + SQLite application for a fresh
Ubuntu/Debian VPS behind Apache 2.4 and PHP-FPM. It preserves the current
architecture: no framework, no MySQL, no database server.

> **Scope warning:** GCash and card methods are **demo-only**. This application
> is ready for cash-on-delivery / cash-on-pickup ordering, but it is **not ready
> for real online payments** until a payment gateway is integrated and tested.

> **Railway deployments:** see [`RAILWAY.md`](./RAILWAY.md). The database must
> live on a persistent volume (normally `/data/database.sqlite`); the
> application resolves that path automatically and initializes the schema once
> for a genuinely empty database.

---

## 1. Production Readiness Checklist

| Item | Status |
|---|---|
| PHP 8.2 runtime workflow test (106/106 HTTP checks) | **PASS** |
| SQLite schema, FKs, CHECK constraints, indexes | **PASS** |
| `pdo_sqlite`, WAL, foreign-key enforcement | **PASS** |
| Password hashing, CSRF, session regeneration, login lockout | **PASS** |
| Customer/admin authorization separation | **PASS** |
| SQL injection and open-redirect attempts | **PASS** |
| `database.sqlite` excluded from Git | **PASS** |
| `includes/config.php` and legacy configs untracked from Git | **PASS** (working copies retained) |
| Apache deny rules for DB, `.git`, `includes/`, legacy and deploy files | **PASS** |
| Security headers + CSP | **PASS** in templates; verify on target |
| HTTPS/HSTS/secure-cookie design | **PASS** in templates; verify on target |
| SQLite database outside web root | **PASS** in this guide's layout |
| Backup + integrity-check procedure | **PASS** (scripts provided) |
| Demo payment labeling | **PASS** — UI, refs and admin notes say DEMO |
| Real payment processing | **BLOCKER** — no gateway; do not enable real GCash/card |
| Existing MySQL data migration | **NOT PERFORMED** — only relevant if old data exists |
| Apache vhost / TLS / PHP-FPM on the target VPS | **NOT TESTED HERE** — validate after install |
| PHP version parity | Tested on 8.2.12; validate on target (8.3 recommended) |

**Do not call the site production-ready for real online payments** until the
payment gateway is integrated and separately tested.

---

## 2. Recommended Layout

```text
/var/www/jmk-fr/                     # Apache DocumentRoot, application
/var/lib/jmk-fr/database.sqlite      # SQLite DB, outside the web root
/var/backups/jmk-fr/                 # encrypted/off-site backup source
/var/log/php/jmk-fr-error.log        # PHP error log
/etc/apache2/sites-available/jmk-fr.conf
/etc/php/8.3/fpm/conf.d/99-jmk-fr.ini
```

`/var/www/jmk-fr` is still the application root because the code expects
`includes/`, `assets/` and `database.sql` relative to it. The database is moved
outside the web root via `db_path` in `includes/config.php`.

---

## 3. Required Server Packages

Ubuntu 24.04 LTS is recommended for PHP 8.3 (closest to the tested 8.2).
On Ubuntu 26.04, substitute `php8.5-*` and `php8.5-fpm` where applicable.

```bash
sudo apt update
sudo apt install -y \
  apache2 \
  php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-opcache \
  sqlite3 openssl rsync ufw \
  certbot python3-certbot-apache
```

Required PHP extensions:

- `pdo_sqlite` (provided by `php8.3-sqlite3`)
- `sqlite3` (same package)
- `mbstring`
- `openssl`, `session`, `json` (standard PHP packages)

Verify:

```bash
php -v
php -m | grep -iE 'pdo_sqlite|sqlite3|mbstring|openssl|session|json'
```

---

## 4. Pre-Deployment Git Audit

Run from the repository root before packaging:

```bash
git ls-files | grep -Ei '(^|/)(config\.php|database\.sqlite|\.env|.*\.log)$'
git status --short
```

Expected: no `database.sqlite`, no live `includes/config.php`, and no production
credentials in tracked files.

The live config and legacy config copies were removed from the Git index while
keeping the working files:

```bash
git rm --cached includes/config.php
git rm --cached _legacy_backup/api/config.php \
                _legacy_backup/includes/config.php \
                _legacy_backup/older_nested_copy/api/config.php
```

`.gitignore` covers:

- `database.sqlite`, `-wal`, `-shm`, `-journal`, `*.sqlite`, `*.sqlite3`, `*.db`
- `includes/config.php`
- `_legacy_backup/**/config.php`
- logs, temp files, `.env`, IDE files

If a secret was ever committed, removing it now does **not** remove it from Git
history. Rotate the secret and rewrite history only if necessary.

---

## 5. Server Setup

### 5.1 Directories and ownership

```bash
sudo install -d -o root     -g www-data -m 0750 /var/www/jmk-fr
sudo install -d -o www-data -g www-data -m 0750 /var/lib/jmk-fr
sudo install -d -o root     -g root     -m 0700 /var/backups/jmk-fr
sudo install -d -o www-data -g adm      -m 0750 /var/log/php
```

### 5.2 Deploy application files

From your workstation:

```bash
rsync -a --delete \
  --exclude '.git/' \
  --exclude 'database.sqlite*' \
  --exclude 'includes/config.php' \
  --exclude '_legacy_backup/' \
  --exclude 'deploy/' \
  --exclude 'graphify-out/' \
  --exclude 'README_SETUP.md' \
  --exclude 'migration_plan.md' \
  --exclude 'DEPLOYMENT.md' \
  ./ user@vps:/tmp/jmk-fr-release/
```

On the VPS:

```bash
sudo rsync -a --delete /tmp/jmk-fr-release/ /var/www/jmk-fr/
sudo chown -R root:www-data /var/www/jmk-fr
sudo find /var/www/jmk-fr -type d -exec chmod 0750 {} \;
sudo find /var/www/jmk-fr -type f -exec chmod 0640 {} \;
```

Do not copy `deploy/` into the web root. Install the Apache/PHP files from this
repository manually from `/etc`, as shown below.

### 5.3 Create the local configuration

```bash
sudo install -o root -g www-data -m 0640 \
  /var/www/jmk-fr/includes/config.sample.php \
  /var/www/jmk-fr/includes/config.php
sudoedit /var/www/jmk-fr/includes/config.php
```

Set the database path outside the web root:

```php
return [
    'db_path'          => '/var/lib/jmk-fr/database.sqlite',
    'debug'            => false,
    'remember_days'    => 30,
    'max_attempts'     => 5,
    'lockout_minutes'  => 15,
    // Only true behind a trusted reverse proxy that overwrites X-Forwarded-Proto.
    'trust_proxy'      => false,
];
```

Never put real secrets in `includes/config.sample.php` or any tracked file.

### 5.4 Initialize the SQLite database

```bash
sudo install -o www-data -g www-data -m 0640 /dev/null /var/lib/jmk-fr/database.sqlite
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite < /var/www/jmk-fr/database.sql
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite \
  "PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA integrity_check;"
```

Expected: `wal` and `ok`.

Verify file ownership:

```bash
sudo ls -l /var/lib/jmk-fr/
```

The directory must be writable by `www-data` so SQLite can create
`database.sqlite-wal` and `database.sqlite-shm`. Directory mode `0750` with
owner `www-data:www-data` is sufficient.

Register the first account in the browser, then promote it:

```bash
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite \
  "UPDATE users SET role='admin' WHERE email='you@example.com';"
```

---

## 6. Apache Configuration

Use [`deploy/apache-jmk-fr.conf`](./deploy/apache-jmk-fr.conf) as the virtual
host. Replace `jmkfr.example.com` and the PHP-FPM socket version.

Key properties:

- HTTP redirects to canonical HTTPS (ACME challenge excluded).
- TLS 1.2/1.3 only.
- `DocumentRoot /var/www/jmk-fr`.
- `AllowOverride None` — all access rules are in the vhost, not `.htaccess`.
- `includes/`, `deploy/`, `_legacy_backup/`, `graphify-out/` denied.
- Database, schema, docs, logs, `.git` and hidden files denied.
- Security headers, CSP, HSTS and `X-Powered-By` removal.
- PHP-FPM via Unix socket.

Install:

```bash
sudo a2dismod mpm_prefork 2>/dev/null || true
sudo a2enmod mpm_event ssl headers rewrite proxy proxy_fcgi setenvif
sudo a2enconf php8.3-fpm
sudo cp deploy/apache-jmk-fr.conf /etc/apache2/sites-available/jmk-fr.conf
sudo a2ensite jmk-fr
sudo a2dissite 000-default 2>/dev/null || true
sudo apache2ctl configtest
sudo systemctl reload apache2
```

Harden the server banner in `/etc/apache2/conf-available/security.conf`:

```apache
ServerTokens Prod
ServerSignature Off
```

Then:

```bash
sudo systemctl reload apache2
```

The project `.htaccess` remains as defense-in-depth for shared hosting where
`AllowOverride` is enabled. Under the provided vhost it is intentionally ignored
(`AllowOverride None`) and the vhost rules are authoritative.

---

## 7. PHP Configuration

Install [`deploy/php-jmk-fr.ini`](./deploy/php-jmk-fr.ini):

```bash
sudo cp deploy/php-jmk-fr.ini /etc/php/8.3/fpm/conf.d/99-jmk-fr.ini
sudo systemctl restart php8.3-fpm
```

Highlights:

- `display_errors=Off`, `log_errors=On`, private error log.
- `expose_php=Off`, `cgi.fix_pathinfo=0`.
- Strict sessions, `HttpOnly`, `SameSite=Lax`, `Secure` cookies.
- `date.timezone=Asia/Manila` (change if the business timezone differs).
- OPcache enabled; adjust `validate_timestamps` for immutable releases.
- Optional `disable_functions` and `open_basedir` are commented until tested.

Verify the effective settings:

```bash
php-fpm8.3 -i | grep -E 'display_errors|expose_php|session.cookie|error_log'
```

---

## 8. TLS / HTTPS

Point DNS `A`/`AAAA` records at the VPS and open ports 80/443:

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Apache Full'
sudo ufw enable
```

Obtain a Let's Encrypt certificate before enabling the HTTPS vhost:

```bash
sudo systemctl stop apache2
sudo certbot certonly --standalone \
  -d jmkfr.example.com -d www.jmkfr.example.com \
  --agree-tos -m admin@example.com
sudo systemctl start apache2
```

The certificate paths in the vhost must match:

```text
/etc/letsencrypt/live/jmkfr.example.com/fullchain.pem
/etc/letsencrypt/live/jmkfr.example.com/privkey.pem
```

Renewal check:

```bash
sudo certbot renew --dry-run
systemctl list-timers | grep certbot
```

HSTS is enabled in the HTTPS vhost. Remove `includeSubDomains` until every
subdomain is HTTPS-only.

### Reverse proxies

The application now ignores `X-Forwarded-Proto` unless
`'trust_proxy' => true` is set in `includes/config.php`. Only enable it when a
trusted proxy overwrites the header and direct access to PHP-FPM/Apache is
blocked. The proxy must also set `REMOTE_ADDR` correctly (for example Apache
`mod_remoteip`) so login rate limiting does not see only the proxy IP.

---

## 9. Post-Deployment Verification

```bash
# HTTPS works and HTTP redirects
curl -sI https://jmkfr.example.com/ | head
curl -sI http://jmkfr.example.com/ | head

# Sensitive files are blocked
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/database.sqlite
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/database.sql
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/includes/config.php
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/.git/config
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/deploy/apache-jmk-fr.conf
```

Expected: `403`, `403`, `403`, `404`, `403` (or `404`).

```bash
# Security headers
curl -sI https://jmkfr.example.com/ | \
  grep -Ei 'strict-transport|content-security|x-frame|x-content-type|referrer-policy|permissions-policy'

# Cookies after login (browser DevTools or curl cookie jar)
curl -sI https://jmkfr.example.com/login.php | grep -i set-cookie
```

Then run the manual workflow matrix in `README_SETUP.md`: register, login,
remember-me, checkout (COD/pickup), admin update, dashboard, lockout and logout.
Optional but recommended: run the existing 106-check smoke harness against the
staging URL before switching DNS.

---

## 10. Backup and Restore

### 10.1 Manual consistent backup

```bash
sudo install -d -o root -g root -m 0700 /var/backups/jmk-fr
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite \
  ".timeout 5000" \
  ".backup '/var/backups/jmk-fr/database-$(date -u +%Y%m%dT%H%M%SZ).sqlite'"
```

Use `.backup` while the site is running. If copying files manually, stop Apache
and PHP-FPM first and copy `database.sqlite` **plus** `-wal` and `-shm`.

### 10.2 Automated backup script

Install [`deploy/backup-jmk-fr.sh`](./deploy/backup-jmk-fr.sh) as
`/usr/local/sbin/jmk-fr-backup`, then run it as root:

```bash
sudo install -o root -g root -m 0750 deploy/backup-jmk-fr.sh /usr/local/sbin/jmk-fr-backup
sudo /usr/local/sbin/jmk-fr-backup
```

Cron example (02:15 daily):

```cron
15 2 * * * root /usr/local/sbin/jmk-fr-backup >/var/log/jmk-fr-backup.log 2>&1
```

The script creates a gzip backup, runs `PRAGMA integrity_check`, writes a
SHA-256 checksum, and deletes backups older than `RETENTION_DAYS` (default 30).
Copy backups off-site and encrypt them if they contain customer data.

### 10.3 Restore

Install [`deploy/restore-jmk-fr.sh`](./deploy/restore-jmk-fr.sh) as
`/usr/local/sbin/jmk-fr-restore`:

```bash
sudo install -o root -g root -m 0750 deploy/restore-jmk-fr.sh /usr/local/sbin/jmk-fr-restore
sudo /usr/local/sbin/jmk-fr-backup        # pre-restore safety backup
sudo PHP_FPM_SERVICE=php8.3-fpm /usr/local/sbin/jmk-fr-restore \
  /var/backups/jmk-fr/database-YYYYMMDDTHHMMSSZ.sqlite.gz
```

The restore script verifies gzip and SHA-256, runs `integrity_check`, requires
typing `RESTORE`, stops Apache/PHP-FPM, replaces the database, removes stale
WAL/SHM files, fixes ownership and restarts services.

Verify after restore:

```bash
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite \
  "PRAGMA integrity_check; SELECT COUNT(*) FROM users; SELECT COUNT(*) FROM orders;"
```

---

## 11. Updates and Rollback

Before every update:

```bash
sudo /usr/local/sbin/jmk-fr-backup
```

Deploy a new release with `rsync` as in section 5, preserving
`includes/config.php` and the database. If a schema change is required, apply it
to a copy first, run `PRAGMA integrity_check`, and keep the pre-update backup.

Rollback = restore the last good backup and redeploy the previous application
files. Do not delete `database.sqlite-wal` while the site is running.

---

## 12. Remaining Security Concerns

| Concern | Severity | Action |
|---|---|---|
| GCash/card are demo-only | **Critical for commerce** | Do not present as real payment; integrate and test a gateway before enabling |
| Existing MySQL data not migrated | **Critical if old data matters** | Perform a manual, verified data migration with row-count reconciliation |
| CSP allows `'unsafe-inline'` | Medium | Remove inline scripts/styles, then tighten `script-src`/`style-src` |
| No WAF / edge rate limiting | Medium | Add Cloudflare/reverse-proxy rate limits; app-level login lockout is not DDoS protection |
| SQLite single-writer | Medium | Fine for small traffic; monitor lock errors and move to a server DB only if scale requires it |
| No automated password reset | Low/Medium | Current page directs users to email; add token-based reset if needed |
| PHP 8.5 not runtime-tested | Low | Prefer PHP 8.3 or re-run the smoke suite on 8.5 |
| Apache vhost/TLS not tested in this workspace | Medium | Run `apache2ctl configtest`, `certbot renew --dry-run`, and the post-deploy checks |
| `_legacy_backup/` remains on disk (untracked configs) | Low | Do not deploy; delete from production copies |
| Git history may still contain old configs | Low | They contain only XAMPP defaults; rotate any real secret that was ever committed |

---

## 13. Deployment Command Summary

```bash
# 1. Packages
sudo apt update
sudo apt install -y apache2 php8.3-fpm php8.3-cli php8.3-sqlite3 \
  php8.3-mbstring php8.3-opcache sqlite3 openssl rsync ufw certbot

# 2. Directories
sudo install -d -o root -g www-data -m 0750 /var/www/jmk-fr
sudo install -d -o www-data -g www-data -m 0750 /var/lib/jmk-fr
sudo install -d -o root -g root -m 0700 /var/backups/jmk-fr
sudo install -d -o www-data -g adm -m 0750 /var/log/php

# 3. Code (from the repository root)
sudo rsync -a --delete \
  --exclude '.git/' --exclude 'database.sqlite*' --exclude 'includes/config.php' \
  --exclude '_legacy_backup/' --exclude 'deploy/' --exclude 'graphify-out/' \
  ./ /var/www/jmk-fr/
sudo chown -R root:www-data /var/www/jmk-fr
sudo find /var/www/jmk-fr -type d -exec chmod 0750 {} \;
sudo find /var/www/jmk-fr -type f -exec chmod 0640 {} \;

# 4. Config (edit db_path to /var/lib/jmk-fr/database.sqlite)
sudo install -o root -g www-data -m 0640 \
  /var/www/jmk-fr/includes/config.sample.php \
  /var/www/jmk-fr/includes/config.php
sudoedit /var/www/jmk-fr/includes/config.php

# 5. Database
sudo install -o www-data -g www-data -m 0640 /dev/null /var/lib/jmk-fr/database.sqlite
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite < /var/www/jmk-fr/database.sql
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite \
  "PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA integrity_check;"

# 6. Apache + PHP
sudo a2dismod mpm_prefork 2>/dev/null || true
sudo a2enmod mpm_event ssl headers rewrite proxy proxy_fcgi setenvif
sudo a2enconf php8.3-fpm
sudo cp deploy/apache-jmk-fr.conf /etc/apache2/sites-available/jmk-fr.conf
sudo cp deploy/php-jmk-fr.ini /etc/php/8.3/fpm/conf.d/99-jmk-fr.ini
sudo a2ensite jmk-fr
sudo a2dissite 000-default 2>/dev/null || true
sudo systemctl restart php8.3-fpm
sudo apache2ctl configtest
sudo systemctl reload apache2

# 7. TLS (after DNS points at the VPS)
sudo systemctl stop apache2
sudo certbot certonly --standalone -d jmkfr.example.com -d www.jmkfr.example.com
sudo systemctl start apache2

# 8. Firewall
sudo ufw allow OpenSSH
sudo ufw allow 'Apache Full'
sudo ufw enable

# 9. Verify
curl -sI https://jmkfr.example.com/ | head
curl -s -o /dev/null -w '%{http_code}\n' https://jmkfr.example.com/database.sqlite
sudo -u www-data sqlite3 /var/lib/jmk-fr/database.sqlite 'PRAGMA integrity_check;'
```
