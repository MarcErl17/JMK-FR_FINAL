<?php
/**
 * Read-only-ish database status for deployment verification.
 *
 * Usage (inside the container, for example over Railway SSH):
 *     php scripts/db-status.php
 *
 * It resolves the same path as the application and connects through db().
 * If the database is genuinely new and empty, db() initializes the schema
 * once (never on an existing database). No user records are printed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found');
}

require dirname(__DIR__) . '/includes/db.php';

$config = app_config();
$path = app_db_path($config);
$dir = dirname($path);

echo "Resolved DB path : {$path}\n";
echo "Directory exists : " . (is_dir($dir) ? 'yes' : 'no') . "\n";
echo "Directory writable: " . (is_writable($dir) ? 'yes' : 'no') . "\n";
echo "File exists      : " . (is_file($path) ? 'yes' : 'no') . "\n";
if (is_file($path)) {
    echo "File size        : " . filesize($path) . " bytes\n";
}

$pdo = db();
if (!$pdo) {
    fwrite(STDERR, "Database is unavailable. See the [JMK FR] lines in the runtime log.\n");
    exit(1);
}

echo "Journal mode     : " . $pdo->query('PRAGMA journal_mode')->fetchColumn() . "\n";
echo "Foreign keys     : " . $pdo->query('PRAGMA foreign_keys')->fetchColumn() . "\n";
echo "Busy timeout     : " . $pdo->query('PRAGMA busy_timeout')->fetchColumn() . "\n";

$tables = $pdo->query(
    "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
)->fetchAll(PDO::FETCH_COLUMN);

echo "Tables           : " . (count($tables) ? implode(', ', $tables) : '(none)') . "\n";
foreach ($tables as $table) {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM "' . str_replace('"', '""', $table) . '"')->fetchColumn();
    echo "  {$table}: {$count} row(s)\n";
}

echo "Integrity check  : " . $pdo->query('PRAGMA integrity_check')->fetchColumn() . "\n";
echo "Foreign key check: " . (count($pdo->query('PRAGMA foreign_key_check')->fetchAll()) === 0 ? 'ok' : 'FAILED') . "\n";
