# Database Migration Plan: MySQL → SQLite

## Status at a Glance

| Area | Status |
|------|--------|
| Application code on PDO SQLite | Implemented |
| `database.sql` (complete 6-table schema) | Implemented and verified at the SQLite level |
| Constraints, foreign keys, indexes | Implemented and verified at the SQLite level |
| MySQL-only `NOW()` in payment/admin paths | Fixed (`datetime('now')`) and verified at the SQLite level |
| `upgrade.sql` | Retired and removed (superseded by `database.sql`) |
| PHP runtime / browser workflow smoke test | **Passed** — 106/106 checks on PHP 8.2.12 (`pdo_sqlite`, Apache 2.4) |
| MySQL production data migration | **Not performed** — requires manual action; no MySQL source is available here |

`database.sql` is the authoritative schema. This plan describes how the codebase
got here, what is verified, and what still needs a human.

---

## Phase 1: Original Architecture (Historical Reference)

The application previously used MySQL/MariaDB:

- Engine: MySQL 5.7+ / MariaDB 10.4+
- Host: `127.0.0.1:3306`, database `jmk_fr`, charset `utf8mb4`
- Six tables: `users`, `login_attempts`, `remember_tokens`, `orders`,
  `order_items`, `payments`
- Connection: PDO MySQL DSN in `includes/db.php` (original credentials in the
  old `includes/config.php`, kept only in `_legacy_backup/`)

MySQL is no longer required by the current application code. The historical
schema still exists in `_legacy_backup/database.sql` for reference only.

## Phase 2: Compatibility Mapping

| MySQL construct | SQLite replacement | Where handled |
|---|---|---|
| `INT UNSIGNED AUTO_INCREMENT` | `INTEGER PRIMARY KEY AUTOINCREMENT` | `database.sql` |
| `ENUM(...)` | `TEXT` + `CHECK (... IN (...))` | `database.sql` |
| `TIMESTAMP DEFAULT CURRENT_TIMESTAMP` | `DATETIME DEFAULT (datetime('now'))` | `database.sql` |
| `NOW()` | `datetime('now')` (SQL) or PHP `date('Y-m-d H:i:s')` | `payment.php`, `admin_order.php`, `auth.php` |
| `DATE_SUB(NOW(), INTERVAL n MINUTE)` | PHP-computed cutoff, bound as a parameter | `includes/auth.php` (`login_is_locked()`) |
| `FROM_UNIXTIME(?)` | PHP `date()` before binding | `includes/auth.php` (`remember_issue()`) |
| `ENGINE=InnoDB` | Removed (no storage engines) | `database.sql` |
| MySQL DSN / credentials | `sqlite:/absolute/path/database.sqlite` | `includes/db.php` |
| Foreign keys disabled by default | `PRAGMA foreign_keys = ON` per connection | `includes/db.php` |

SQLite-specific runtime settings applied on every connection in `includes/db.php`:

- `PRAGMA foreign_keys = ON`
- `PRAGMA busy_timeout = 5000`
- `PRAGMA journal_mode = WAL`
- `PRAGMA synchronous = NORMAL`

## Phase 3: Implementation (Implemented)

> This is the former "Phase 4". The phase numbering is now continuous.

### 3.1 Connection layer — `includes/db.php`

- `db()` opens a single SQLite file via PDO and applies the PRAGMAs above.
- `app_config()` reads `includes/config.php`, falling back to
  `includes/config.sample.php` when the local config is absent.
- No MySQL DSN, credentials, or extension usage remains.

### 3.2 Configuration — `includes/config.php`

- Location is `includes/config.php` (not the project root).
- `db_path` is `__DIR__ . '/../database.sqlite'`, i.e. `<project-root>/database.sqlite`.
- Keys: `db_path`, `debug`, `remember_days`, `max_attempts`, `lockout_minutes`.
- `includes/config.sample.php` mirrors this structure and contains no credentials.
- `includes/config.php` is environment-specific and git-ignored.

### 3.3 Schema — `database.sql`

- All six tables are defined in one file: `users`, `login_attempts`,
  `remember_tokens`, `orders`, `order_items`, `payments`.
- Role, order-status, fulfillment, payment-method and payment-status values are
  constrained with `CHECK` clauses that match the PHP constants in
  `includes/shop.php`.
- `payments.transaction_ref` is `UNIQUE` (multiple `NULL`s allowed, as SQLite
  treats them as distinct).
- Foreign keys reference the correct parent tables and columns, with
  `ON DELETE CASCADE` for `remember_tokens.user_id`, `orders.user_id`,
  `order_items.order_id`, and `payments.order_id`.
- Indexes:
  - `idx_login_attempts_identifier_time (identifier, attempted_at)`
  - `idx_login_attempts_ip_time (ip_address, attempted_at)`
  - `idx_remember_tokens_user (user_id)`
  - `idx_orders_user (user_id)`
  - `idx_order_items_order (order_id)`
- `PRAGMA foreign_keys = ON` is included at the top for CLI imports.

### 3.4 Date/time handling

- `login_is_locked()` computes the cutoff in PHP and binds it:
  `WHERE ip_address = ? AND attempted_at > ?`.
- `remember_issue()` writes `date('Y-m-d H:i:s', $expires)`.
- `remember_restore()` compares `expires_at > ?` with a PHP-generated datetime.
- `payment.php` sets `paid_at = datetime('now')`.
- `admin_order.php` sets `paid_at = datetime('now')` when marked Paid and `NULL`
  otherwise.
- `orders.created_at`, `users.created_at`, and `login_attempts.attempted_at`
  default to `datetime('now')`.

### 3.5 Application queries

All SQL in `login.php`, `signup.php`, `account.php`, `checkout.php`,
`includes/auth.php`, and `includes/shop.php` was checked against SQLite. The
only MySQL-specific expressions found were the two `NOW()` writes, now fixed.
`admin.php`'s `SUM(condition)` expressions are valid in SQLite (boolean
expressions evaluate to 1/0).

### 3.6 Retired schema file

`upgrade.sql` was removed. It could not run reliably in any scenario (missing
tables on an empty database; column-count mismatch on a fresh or legacy
database) and is superseded by `database.sql`.

## Phase 4: Data Migration from MySQL (NOT PERFORMED — Manual Action Required)

No MySQL server or production data is available in this repository/environment,
so **no data has been migrated**. Do not assume otherwise. The previous
`upgrade.sql` was not a data migration tool.

If legacy MySQL data must be preserved, perform this manually and test on a copy
first:

1. Back up MySQL:
   ```bash
   mysqldump -u root --single-transaction jmk_fr > jmk_fr_backup_$(date +%Y%m%d).sql
   ```
2. Export each table in a machine-readable form. `SELECT ... INTO OUTFILE`
   requires `FILE` privileges and `secure_file_priv`, so a client-side export is
   safer:
   ```bash
   mysql -u root --batch --raw -e "SELECT * FROM jmk_fr.users" > users.tsv
   # Repeat for login_attempts, remember_tokens, orders, order_items, payments
   ```
3. Create a fresh SQLite database with the current schema:
   ```bash
   sqlite3 database.sqlite < database.sql
   ```
4. Import the data with a small custom converter that:
   - inserts explicit `id` values (preserving relationships and `AUTOINCREMENT` state),
   - converts MySQL datetimes to `YYYY-MM-DD HH:MM:SS`,
   - validates `role`, `order_status`, `method`, and `status` values against the
     new `CHECK` constraints,
   - keeps `payments.order_id` = `orders.id`.
   **No converter is implemented in this repository.** The `sqlite3 .import`
   command alone is not sufficient because of constraints and type conversion.
5. Validate:
   ```sql
   SELECT COUNT(*) FROM users;      -- compare with MySQL
   PRAGMA foreign_key_check;        -- must return no rows
   ```
6. Run the full workflow smoke test (Phase 5) on the imported copy.

## Phase 5: Testing

### SQL-level checks performed (verified)

Executed with Python's `sqlite3` (SQLite library bundled with Python 3) against
a temporary database created from `database.sql`:

- Schema imports without error and can be re-run safely (`IF NOT EXISTS`).
- Exactly six tables are created: `users`, `login_attempts`, `remember_tokens`,
  `orders`, `order_items`, `payments`.
- All four declared foreign keys and all five indexes exist.
- Constraint rejection verified for: invalid role, invalid order status,
  invalid fulfillment, invalid payment method, invalid payment status,
  non-positive quantity, duplicate username/email, duplicate non-null
  `transaction_ref`, and foreign-key violations.
- Cascade deletes remove dependent orders, items, payments, and remember tokens.
- `PRAGMA foreign_key_check` returns no rows.
- The fixed payment queries set `paid_at` correctly; `NOW()` still fails,
  confirming the fixes target real SQLite behavior.
- Application queries (`login_is_locked()`, dashboard aggregates, `find_order()`,
  `order_summary()`, remember-token lookup) execute correctly against the schema.

### PHP runtime checks (verified)

A full HTTP smoke test was run against the application on **PHP 8.2.12 with
`pdo_sqlite`**, served by **Apache 2.4 with the project `.htaccess` active**.
All 106 checks passed.

- [x] Registration and login (including remember-me cookie restore and rotation)
- [x] Rate limiting after `max_attempts` failures (lockout triggers and clears)
- [x] Checkout on COD, pickup, GCash and card
- [x] GCash/card demo payment confirmation (`paid_at` set, `transaction_ref` stored)
- [x] Admin order status + payment status update (`paid_at` set/NULL)
- [x] Admin dashboard counts and sales totals
- [x] Cross-customer order access returns "Order not found"
- [x] Logout clears session and remember token

The smoke test confirmed that the previous local-time/UTC mismatch in login
lockout and displayed timestamps was a real bug; both were corrected (see
Phase 6). The PHP built-in server (`php -S`) ignores `.htaccess`, so use Apache
(or configure equivalent Nginx rules) when testing file-access hardening.

## Phase 6: Migration Results

| Component | Status |
|---|---|
| `includes/db.php` SQLite DSN + PRAGMAs | Implemented; runtime verified |
| `includes/config.php` / `config.sample.php` | Implemented; keys consistent |
| `database.sql` (6 tables) | Implemented; verified at SQLite level |
| CHECK constraints | Implemented; verified at SQLite level |
| Foreign keys + cascade | Implemented; verified at SQLite level |
| Indexes | Implemented; verified at SQLite level |
| `payment.php` / `admin_order.php` `NOW()` fixes | Implemented; runtime verified |
| Auth/rate-limit/remember-me SQL | Implemented; runtime verified |
| Checkout/order/admin SQL | Implemented; runtime verified |
| Lockout cutoff (`gmdate`) + UTC display conversion | Fixed and runtime verified |
| `assets/js/auth.js` (missing asset referenced by auth pages) | Restored (password toggle + strength meter) |
| Apache access hardening (`.htaccess`) | Added; verified (`database.sqlite` 403, `.git` 404) |
| `upgrade.sql` | Retired and removed |
| `includes/config.sample.php` | Updated to SQLite |
| `README_SETUP.md` | Updated to SQLite |
| `.gitignore` (DB, WAL/SHM, local config) | Added |
| MySQL data migration | **Not implemented** — requires manual migration |
| Full browser workflow smoke test | **Passed** (106/106 checks) |

### Verification checklist

- [x] Six tables defined in `database.sql`
- [x] Foreign keys valid (`PRAGMA foreign_key_check` empty)
- [x] Indexes present
- [x] Constraints reject invalid data
- [x] `NOW()` removed from application SQL
- [x] User registration works end-to-end (PHP runtime)
- [x] User login/logout works (PHP runtime)
- [x] Remember me works (PHP runtime)
- [x] Admin authentication works (`is_admin()` runtime)
- [x] Rate limiting works (PHP runtime)
- [x] Order creation and retrieval work (PHP runtime)
- [x] Payment confirmation works (PHP runtime)
- [ ] MySQL record counts match after a manual data migration

## Phase 7: Fresh Installation and Operations

The database is **not** created automatically. `db()` only opens the configured
file; visiting a page against a missing/empty database produces
`no such table: users` until the schema is imported.

1. Create the local config:
   ```bash
   cp includes/config.sample.php includes/config.php
   ```
2. Initialize the database from the project root:
   ```bash
   sqlite3 database.sqlite < database.sql
   ```
   Without the CLI:
   ```bash
   python3 -c "import sqlite3; c=sqlite3.connect('database.sqlite'); c.executescript(open('database.sql').read()); c.close()"
   ```
3. Ensure the web-server user can write `database.sqlite` and the project
   directory (for `-wal`/`-shm` files).
4. Open `index.php`, register, then promote the admin:
   ```bash
   sqlite3 database.sqlite "UPDATE users SET role = 'admin' WHERE email = 'you@example.com';"
   ```

Database file location: `<project-root>/database.sqlite`, set by `db_path` in
`includes/config.php` (`__DIR__ . '/../database.sqlite'`).

### Backup and rollback

- Back up with `sqlite3 database.sqlite ".backup backup.sqlite"` (safe with WAL),
  or stop the site and copy `database.sqlite` plus `-wal`/`-shm`.
- Rollback to MySQL is only meaningful if the legacy MySQL data was kept; the
  current code does not support a MySQL DSN. Keep the MySQL dump from Phase 4
  until the SQLite deployment is accepted.
- A failed fresh install can be discarded by deleting the new `database.sqlite`
  and re-importing `database.sql`.

### Schema summary (authoritative definitions live in `database.sql`)

| Table | Key columns and rules |
|---|---|
| `users` | `id` PK; unique `username`, `email`; `role` CHECK `customer`/`admin`; `created_at` default `datetime('now')` |
| `login_attempts` | `id` PK; `identifier`, `attempted_at`, `ip_address`; indexed by `(identifier, attempted_at)` and `(ip_address, attempted_at)` |
| `remember_tokens` | `id` PK; unique `selector`; `validator_hash`; FK `user_id → users.id` CASCADE |
| `orders` | `id` PK; unique `order_number`, `checkout_token`; CHECK `fulfillment` and `order_status`; FK `user_id → users.id` CASCADE; indexed by `user_id` |
| `order_items` | `id` PK; `quantity > 0`; FK `order_id → orders.id` CASCADE; indexed by `order_id` |
| `payments` | `order_id` PK/FK → `orders.id` CASCADE; CHECK `method` and `status`; `transaction_ref` UNIQUE; nullable `paid_at` |

## Next Steps

1. If legacy MySQL data exists, perform Phase 4 manually with a tested converter
   and record the resulting row counts.
2. Deploy behind Apache with `AllowOverride` enabled for the project directory so
   the root `.htaccess` protections apply (or copy the equivalent rules to Nginx).
   The PHP built-in server ignores `.htaccess`.
3. Prefer moving `database.sqlite` outside the document root in production and
   update `db_path` accordingly.
4. Re-run `graphify update .` after any further code changes.
