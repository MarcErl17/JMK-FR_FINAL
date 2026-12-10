-- JMK FR FOODHOUSE - SQLite schema (single source of truth)
--
-- Fresh installation:  sqlite3 database.sqlite < database.sql
-- (See README_SETUP.md for alternatives if the sqlite3 CLI is not installed.)
--
-- Notes:
--  * Run against a new/empty database. IF NOT EXISTS makes a re-run harmless,
--    but it will NOT alter tables that already exist.
--  * Foreign keys are declared with ON DELETE CASCADE and enforced by
--    includes/db.php (PRAGMA foreign_keys = ON on every connection).
--  * upgrade.sql has been retired; this file contains the complete schema.

PRAGMA foreign_keys = ON;

-- ---------------------------------------------------------------------------
-- Users and authentication
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  full_name     VARCHAR(100)  NOT NULL,
  username      VARCHAR(30)   NOT NULL UNIQUE,
  email         VARCHAR(150)  NOT NULL UNIQUE,
  password_hash VARCHAR(255)  NOT NULL,
  created_at    DATETIME      NOT NULL DEFAULT (datetime('now')),
  role          VARCHAR(20)   NOT NULL DEFAULT 'customer'
                CHECK (role IN ('customer', 'admin'))
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  identifier   VARCHAR(150)  NOT NULL,
  attempted_at DATETIME      NOT NULL DEFAULT (datetime('now')),
  ip_address   VARCHAR(45)   NOT NULL DEFAULT ''
);

-- Used by login_is_locked(): identifier lookup and per-IP window scan.
CREATE INDEX IF NOT EXISTS idx_login_attempts_identifier_time
  ON login_attempts (identifier, attempted_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_time
  ON login_attempts (ip_address, attempted_at);

CREATE TABLE IF NOT EXISTS remember_tokens (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id        INTEGER      NOT NULL,
  selector       CHAR(18)     NOT NULL UNIQUE,
  validator_hash CHAR(64)     NOT NULL,
  expires_at     DATETIME     NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_remember_tokens_user
  ON remember_tokens (user_id);

-- ---------------------------------------------------------------------------
-- Orders and payments
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS orders (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  order_number   VARCHAR(30)   NOT NULL UNIQUE,
  user_id        INTEGER       NOT NULL,
  checkout_token CHAR(32)      NOT NULL UNIQUE,
  customer_name  VARCHAR(100)  NOT NULL,
  contact_number VARCHAR(20)   NOT NULL,
  fulfillment    VARCHAR(20)   NOT NULL DEFAULT 'Delivery'
                 CHECK (fulfillment IN ('Delivery', 'Store Pickup')),
  address        VARCHAR(255)  NOT NULL DEFAULT '',
  notes          VARCHAR(500)  NOT NULL DEFAULT '',
  total          DECIMAL(10,2) NOT NULL,
  order_status   VARCHAR(30)   NOT NULL DEFAULT 'Pending'
                 CHECK (order_status IN ('Pending', 'Confirmed', 'Preparing',
                                          'Ready for Pickup', 'Out for Delivery',
                                          'Completed', 'Cancelled')),
  created_at     DATETIME      NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_orders_user
  ON orders (user_id);

CREATE TABLE IF NOT EXISTS order_items (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id     INTEGER       NOT NULL,
  product_code VARCHAR(10)   NOT NULL,
  product_name VARCHAR(100)  NOT NULL,
  unit_price   DECIMAL(10,2) NOT NULL,
  quantity     INTEGER       NOT NULL CHECK (quantity > 0),
  FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_order_items_order
  ON order_items (order_id);

CREATE TABLE IF NOT EXISTS payments (
  order_id        INTEGER       NOT NULL PRIMARY KEY,
  method          VARCHAR(20)   NOT NULL DEFAULT 'cod'
                  CHECK (method IN ('cod', 'pickup', 'gcash', 'card')),
  status          VARCHAR(20)   NOT NULL DEFAULT 'Pending'
                  CHECK (status IN ('Pending', 'Unpaid', 'Paid')),
  transaction_ref VARCHAR(40)   UNIQUE,
  paid_at         DATETIME,
  FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
);
