<?php
/**
 * JMK FR FOODHOUSE - configuration sample (SQLite)
 *
 * Copy this file to config.php and adjust the values if your setup differs:
 *     cp includes/config.sample.php includes/config.php
 *
 * Do not commit config.php: it is environment-specific. Never put real
 * credentials or secrets in this sample file.
 *
 * The database schema is created automatically once from database.sql when the
 * database file is genuinely new and empty (see includes/db.php). Existing
 * databases are never altered or recreated. You can still import database.sql
 * manually before the first request if you prefer (see README_SETUP.md).
 *
 * Railway: mount a persistent volume at /data. When config.php is absent,
 * includes/db.php uses /data/database.sqlite automatically and creates the
 * schema there once, only if the database is completely empty. Override the
 * location with the JMK_DB_PATH (or DB_PATH) environment variable.
 */

return [
    // ---- DATABASE SETTINGS (SQLite) ----
    // Absolute path to the single-file database. When config.php lives in
    // includes/, this resolves to <project-root>/database.sqlite.
    // JMK_DB_PATH / DB_PATH override this value when set.
    'db_path' => __DIR__ . '/../database.sqlite',

    // ---- APP SETTINGS ----
    'debug'           => false,      // true = write error details to the PHP error log (never shown on screen)
    'remember_days'   => 30,         // how long "Remember me" lasts
    'max_attempts'    => 5,          // failed logins per account+IP before a temporary lock
    'lockout_minutes' => 15,
    'trust_proxy'     => false,      // true only behind a trusted proxy that sets X-Forwarded-Proto
];
