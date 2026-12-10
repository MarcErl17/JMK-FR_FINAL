# JMK FR FOODHOUSE - checkout and admin (PHP + SQLite)

**Status: the SQLite migration has passed a full PHP runtime smoke test
(106/106 checks on PHP 8.2.12 with `pdo_sqlite` and Apache).** The manual test
matrix below is still useful before a production release. All payments are
simulated. No money moves and no financial details are collected.

## 1. Requirements

- PHP 7.4 or newer (the code uses typed functions/returns and arrow functions;
  PHP 8.1+ recommended).
- The `pdo_sqlite` PHP extension (mandatory). The `sqlite3` extension and CLI are optional.
- A web server (Apache, Nginx, or `php -S`) and a writable project directory.

### Required PHP extensions

Check from a terminal:

```bash
php -m | grep -iE 'pdo_sqlite|sqlite3'
```

You must see `pdo_sqlite`. If it is missing, install/enable it:

- Debian/Ubuntu: `sudo apt install php-sqlite3` (then restart the web server).
- XAMPP/Windows: open `php.ini` and make sure `extension=pdo_sqlite` is not commented out.

The application does **not** use MySQL/MariaDB and does not need a database server.

## 2. Database file location

- Schema file: `database.sql` (project root, safe to commit).
- Live database: `database.sqlite` (project root by default, **never commit**).
- `includes/config.php` sets `db_path` to `__DIR__ . '/../database.sqlite'`, which
  resolves to `<project-root>/database.sqlite`.
- `JMK_DB_PATH` (or `DB_PATH`) overrides the path without editing tracked files.
  On Railway with a volume at `/data`, the app uses `/data/database.sqlite`
  automatically; see [`RAILWAY.md`](./RAILWAY.md).
- While the site runs, SQLite also creates `database.sqlite-wal` and
  `database.sqlite-shm` next to the database (WAL mode is enabled by `includes/db.php`).

`includes/db.php` initializes the schema automatically **once**, and only when the
database is genuinely new and contains no application tables. Existing databases
are never recreated, overwritten, or altered. You can still import `database.sql`
manually if you prefer (below).

## 3. Installation

1. Copy the project folder to your web root (or use the PHP built-in server).
2. Create the local configuration file:

   ```bash
   cp includes/config.sample.php includes/config.php
   ```

   Edit `includes/config.php` only if your database path or app settings differ.
   Keep `debug` set to `false` on a live site.

3. Initialize the database (from the project root). This step is optional: on
   the first request the application initializes a completely empty database
   automatically. Manual import is still useful when you want explicit control:

   ```bash
   sqlite3 database.sqlite < database.sql
   ```

   No `sqlite3` CLI? Use Python instead:

   ```bash
   python3 -c "import sqlite3; c=sqlite3.connect('database.sqlite'); c.executescript(open('database.sql').read()); c.close()"
   ```

   The schema is safe to run on an empty database; `CREATE ... IF NOT EXISTS`
   makes a repeat run harmless, but it will not modify existing tables.

4. Fix file permissions (Linux/macOS, Apache example):

   ```bash
   sudo chown www-data:www-data database.sqlite
   sudo chmod 660 database.sqlite
   ```

   The project directory must also allow the web-server user to create the
   `-wal`/`-shm` files (usually fine if the directory is writable by that user).
5. Open `http://localhost/JMK_FR/index.php`.

> `upgrade.sql` has been retired and removed. Do not look for it: `database.sql`
> is the complete, current schema.

## 4. Administrator account

1. Register a normal account on the Sign Up page.
2. Promote that account directly in the database (replace the email):

   ```bash
   sqlite3 database.sqlite "UPDATE users SET role = 'admin' WHERE email = 'you@example.com';"
   ```

   Without the `sqlite3` CLI:

   ```bash
   python3 -c "import sqlite3; c=sqlite3.connect('database.sqlite'); c.execute(\"UPDATE users SET role='admin' WHERE email='you@example.com'\"); c.commit(); c.close()"
   ```

3. Log out and log in again. An **Admin** link appears in the navigation.

To change an existing administrator password safely (local or production), use
the CLI helper instead of writing a hash by hand:

```bash
php scripts/set-admin-password.php --email=admin@jmkfoodhouse.com
```

It prompts for the password without echoing it, requires the account to already
be an admin, updates exactly one row with a prepared statement, verifies the new
hash, and leaves the role and all other data unchanged. Never paste a literal
string such as `YOUR_ACTUAL_HASH` into `password_hash`; a stored password must be
the output of `password_hash()`, not text.

Nobody can choose the admin role from the website. If you are locked out by the
rate limiter (`max_attempts` in `includes/config.php`), remove old failures:

```bash
sqlite3 database.sqlite "DELETE FROM login_attempts;"
```

## 5. File permissions and directory requirements

- The web-server user needs **read and write** access to `database.sqlite`.
- It needs **write** access to the project directory so SQLite can create
  `database.sqlite-wal` and `database.sqlite-shm`. Alternatively, pre-create
  those files with the same ownership.
- Never make the whole project world-writable. Grant access only to the database
  file, the WAL/SHM files, and (if used) a backup directory.
- On SELinux systems, the database file/directory may need the web-server
  context (for example `httpd_sys_rw_content_t`).

### Web-server access hardening

The project root contains an Apache 2.4 `.htaccess` that denies HTTP access to
`database.sqlite*`, `database.sql`, `.git/`, `graphify-out/`, `deploy/`,
`_legacy_backup/`, `README`/`DEPLOYMENT` docs, hidden environment files, and the
already-protected `includes/` directory. It also adds baseline security headers
(CSP, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
`Permissions-Policy`, COOP/CORP) and removes `X-Powered-By`. This requires Apache
with `AllowOverride All` (or at least `AllowOverride FileInfo AuthConfig Limit
Options`) for the project directory and `mod_headers` enabled.

- The PHP built-in server (`php -S`) **ignores `.htaccess`**. Use it only for local
  development; for a reachable deployment use Apache or equivalent Nginx rules.
- Nginx does not read `.htaccess`. Add equivalent `location` deny rules, or better:
  move `database.sqlite` outside the document root and update `db_path` in
  `includes/config.php` to that absolute path.
- Recommended production layout: keep the SQLite file in a private directory such
  as `/var/lib/jmk-fr/database.sqlite`, owned by the web-server user, with the web
  root containing only PHP, CSS, JS and images.
- For a complete Linux VPS deployment (Apache virtual host, PHP-FPM settings,
  TLS, backups and verification), follow [`DEPLOYMENT.md`](./DEPLOYMENT.md).
- The application only trusts `X-Forwarded-Proto` when `'trust_proxy' => true` is
  set in `includes/config.php`. Leave it `false` unless a trusted reverse proxy
  overwrites the header.

## 6. Backups

Use SQLite's online backup while the site is running:

```bash
sqlite3 database.sqlite ".backup database-backup-$(date +%Y%m%d).sqlite"
```

Or stop the site and copy `database.sqlite` together with any `-wal` and `-shm`
files. Copying only the main file while WAL files exist can lose recent writes.

Production backup and restore scripts (integrity check, SHA-256, retention,
interactive restore) are provided in [`deploy/`](./deploy) and documented in
[`DEPLOYMENT.md`](./DEPLOYMENT.md). Always take a fresh backup before risky
changes and keep copies off the server.

## 7. Tests

The automated runtime audit passed 106/106 checks against PHP 8.2.12 with
`pdo_sqlite` and Apache (registration, login, lockout, remember-me, checkout,
payments, admin, authorization, CSRF and SQL injection attempts). The manual
matrix below is still recommended before a production release.

Use a second browser (or a private window) for the customer while you stay
logged in as admin.

| Test | Expected |
|---|---|
| Add items, open Cart | Badge count matches; Proceed to Checkout shows |
| Checkout while logged out | Sent to login, then back to checkout |
| COD with Delivery | Confirmation page; payment Unpaid, order Pending; cart empties |
| Cash on Pickup with Store Pickup | No address needed; payment Unpaid |
| GCash demo | Payment Pending until Confirm Demo Payment, then Paid with DEMO- reference |
| Card demo, click Pay later | Stays Pending; Complete Demo Payment shows on the order |
| Double-click Place Order, or go Back and resubmit | Only one order |
| Bad contact number / empty address | Error shown, nothing saved |
| Customer opens `admin.php` | 403 |
| Customer opens another customer's `order.php?no=...` | Order not found |
| Admin sets order status and payment Paid | Customer's Order History shows both; `paid_at` is set |
| Dashboard | Counts match `sqlite3 database.sqlite "SELECT COUNT(*) FROM orders;"`; sales = paid, non-cancelled orders |
| Remember me | Closing and reopening the browser restores the login |
| Rate limiting | More than `max_attempts` failures locks the account/IP temporarily |

## 8. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `could not find driver` | `pdo_sqlite` is not enabled. Install/enable it and restart the web server. |
| `no such table: users` | Schema was not imported. Run `sqlite3 database.sqlite < database.sql`. |
| `unable to open database file` / `attempt to write a readonly database` | Permissions/ownership on `database.sqlite` or its directory. See section 5. |
| `database is locked` | Another writer holds the lock; `includes/db.php` sets `busy_timeout = 5000`. Avoid long-running manual transactions and retry. |
| `no such function: NOW` | A MySQL-style query slipped in. All queries must use SQLite date functions such as `datetime('now')`. |
| Admin link missing after promotion | Log out and log in again (the role is read at login). |
| Login always locked | Clear old failures: `sqlite3 database.sqlite "DELETE FROM login_attempts;"`. |
| Database file created but site errors | An empty `.sqlite` file was created by a page visit before the schema import. Import `database.sql` into it, or delete the empty file and re-run the import. |
| Data looks stale/rolled back | A WAL file was lost by copying only `database.sqlite`. Use `.backup` or copy all three files with the site stopped. |

## 9. Notes

- Products live in `includes/products.php`. Change names and prices there.
- The `.html` pages redirect to the `.php` pages.
- `assets/js/auth.js` only provides the password show/hide toggle and sign-up
  strength meter; all validation and authentication remain server-side.
- Dates are stored in UTC by SQLite (`datetime('now')`) and converted to the PHP
  default timezone for display; lockout cutoffs are also computed in UTC.
- `includes/config.php` is environment-specific and git-ignored; commit only
  `includes/config.sample.php`.
- Originals are in `_legacy_backup/` (blocked from the browser), including the
  old `api/` login and the older nested `JMK_FR/JMK_FR` copy. They still reference
  the retired MySQL setup and are kept for reference only.
