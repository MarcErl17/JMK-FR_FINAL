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
 * The database schema is NOT created automatically. Initialize it once with
 * database.sql before opening the site (see README_SETUP.md).
 */

return [
    // ---- DATABASE SETTINGS (SQLite) ----
    // Absolute path to the single-file database. When config.php lives in
    // includes/, this resolves to <project-root>/database.sqlite.
    'db_path' => __DIR__ . '/../database.sqlite',

    // ---- APP SETTINGS ----
    'debug'           => false,      // true = write error details to the PHP error log (never shown on screen)
    'remember_days'   => 30,         // how long "Remember me" lasts
    'max_attempts'    => 5,          // failed logins per account+IP before a temporary lock
    'lockout_minutes' => 15,
    'trust_proxy'     => false,      // true only behind a trusted proxy that sets X-Forwarded-Proto
];
