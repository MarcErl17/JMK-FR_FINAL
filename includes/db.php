<?php
/**
 * Database connection (PDO + prepared statements).
 * Credentials come from includes/config.php - never from JavaScript.
 * Now uses SQLite driver for single-file database deployment.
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

/** Returns a shared PDO connection to SQLite, or null if unavailable. */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $c = app_config();
    // SQLite: single-file database at configured path
    $dbPath = $c['db_path'] ?? __DIR__ . '/../database.sqlite';
    $absolutePath = realpath($dbPath);
    if ($absolutePath === false) {
        $absolutePath = $dbPath;
    }
    $dsn = sprintf('sqlite:%s', $absolutePath);
    try {
        $pdo = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Critical SQLite pragmas - must run on each new connection
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
    } catch (PDOException $e) {
        // Log privately; visitors only ever see a friendly message.
        error_log('[JMK FR] DB connection failed: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}
