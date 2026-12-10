<?php
/**
 * Database connection (PDO + prepared statements).
 * Credentials come from includes/config.php - never from JavaScript.
 */
function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/config.php';
        if (!is_file($file)) {
            $file = __DIR__ . '/config.sample.php';
        }
        $cfg = require $file;
    }
    return $cfg;
}

/** Returns a shared PDO connection, or null if the database is unavailable. */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $c = app_config();
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $c['db_host'], $c['db_port'], $c['db_name'], $c['db_charset']);
    try {
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        // Log privately; visitors only ever see a friendly message.
        error_log('[JMK FR] DB connection failed: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}
