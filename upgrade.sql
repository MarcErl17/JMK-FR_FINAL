-- JMK FR FOODHOUSE - checkout + admin upgrade (MariaDB, as bundled with XAMPP).
-- Run AFTER database.sql. Safe to run more than once. Deletes no data.
USE jmk_fr;

ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM('customer','admin') NOT NULL DEFAULT 'customer';
ALTER TABLE login_attempts ADD COLUMN IF NOT EXISTS ip_address VARCHAR(45) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS remember_tokens (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  selector       CHAR(18) NOT NULL UNIQUE,
  validator_hash CHAR(64) NOT NULL,
  expires_at     DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_number   VARCHAR(30)  NOT NULL UNIQUE,
  user_id        INT UNSIGNED NOT NULL,
  checkout_token CHAR(32)     NOT NULL UNIQUE,   -- blocks double submission
  customer_name  VARCHAR(100) NOT NULL,
  contact_number VARCHAR(20)  NOT NULL,
  fulfillment    ENUM('Delivery','Store Pickup') NOT NULL,
  address        VARCHAR(255) NOT NULL DEFAULT '',
  notes          VARCHAR(500) NOT NULL DEFAULT '',
  total          DECIMAL(10,2) NOT NULL,
  order_status   ENUM('Pending','Confirmed','Preparing','Ready for Pickup','Out for Delivery','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED NOT NULL,
  product_code VARCHAR(10)  NOT NULL,
  product_name VARCHAR(100) NOT NULL,   -- copied at time of order
  unit_price   DECIMAL(10,2) NOT NULL,  -- copied at time of order
  quantity     INT UNSIGNED NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  order_id        INT UNSIGNED NOT NULL PRIMARY KEY,
  method          ENUM('cod','pickup','gcash','card') NOT NULL,
  status          ENUM('Pending','Paid','Unpaid') NOT NULL,
  transaction_ref VARCHAR(40) NULL UNIQUE,
  paid_at         DATETIME NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;
