<?php
/**
 * JMK FR FOODHOUSE - database configuration (SAMPLE)
 *
 * Copy this file to config.php and edit the values if your setup differs.
 * The defaults below match a fresh XAMPP install on your own computer
 * (MySQL user "root" with an EMPTY password). Never use these values on a live server.
 */
return [
    // ---- LOCAL DEVELOPMENT SETTINGS (XAMPP) ----
    'db_host'    => '127.0.0.1',
    'db_port'    => 3306,            // change to 3307 etc. if another MySQL already uses 3306
    'db_name'    => 'jmk_fr_foodhouse',
    'db_user'    => 'root',
    'db_pass'    => '',              // XAMPP default is empty
    'db_charset' => 'utf8mb4',

    // ---- APP SETTINGS ----
    'debug'          => false,       // true = write error details to the PHP error log (never shown on screen)
    'remember_days'  => 30,          // how long "Remember me" lasts
    'max_attempts'   => 5,           // failed logins per account+IP before a temporary lock
    'lockout_minutes'=> 15,
];
