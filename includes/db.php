<?php
/**
 * Database connection (PDO + prepared statements).
 *
 * SQLite is a single file. On Railway the file must live on the persistent
 * volume (normally /data/database.sqlite), never inside the application
 * directory, which is replaced on every deploy.
 *
 * Resolution order for the database file:
 *   1. JMK_DB_PATH (or DB_PATH) environment variable
 *   2. RAILWAY_VOLUME_MOUNT_PATH/database.sqlite, if the platform sets it
 *   3. /data/database.sqlite when running on Railway or when config.php is
 *      absent and /data exists (the documented Railway volume mount)
 *   4. 'db_path' from includes/config.php (local/VPS installs)
 *   5. <project-root>/database.sqlite (last-resort local default)
 *
 * A brand-new, completely empty database is initialized once from
 * database.sql. Existing databases are never altered or recreated here.
 */

/** True when the process looks like a Railway deployment. */
function app_on_railway(): bool
{
    foreach (['RAILWAY_ENVIRONMENT', 'RAILWAY_ENVIRONMENT_NAME', 'RAILWAY_PROJECT_ID', 'RAILWAY_SERVICE_ID'] as $key) {
        $value = getenv($key);
        if (is_string($value) && $value !== '') {
            return true;
        }
    }
    return false;
}

/** Send PHP errors to the Railway runtime log (stderr) without showing them to users. */
function app_configure_logging(): void
{
    // A missing config.php is the normal production shape (it is gitignored),
    // so use it as a deployment signal even if PHP-FPM clears the environment.
    $deployed = app_on_railway() || !is_file(__DIR__ . '/config.php');
    if (!$deployed && getenv('JMK_LOG_STDERR') === false) {
        return;
    }
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('html_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', 'php://stderr');
}
app_configure_logging();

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

/**
 * Log an exception with operational context.
 *
 * Deliberately logs only the exception message/code/location. Request data,
 * SQL parameters, passwords, hashes, session IDs and CSRF tokens are never
 * passed here.
 */
function app_log_exception(string $context, Throwable $e): void
{
    $message = str_replace(["\r", "\n"], ' ', $e->getMessage());
    error_log(sprintf(
        '[JMK FR] %s: %s: %s (code %s) at %s:%d',
        $context,
        get_class($e),
        $message,
        (string)$e->getCode(),
        $e->getFile(),
        $e->getLine()
    ));
}

/** Resolve the configured database path, preferring platform overrides. */
function app_db_path(array $config): string
{
    foreach (['JMK_DB_PATH', 'DB_PATH'] as $key) {
        $value = getenv($key);
        if (is_string($value) && trim($value) !== '') {
            $path = trim($value);
            // A relative path would be resolved against the web server's cwd.
            if ($path[0] !== '/') {
                $path = dirname(__DIR__) . '/' . $path;
            }
            return $path;
        }
    }

    $mount = getenv('RAILWAY_VOLUME_MOUNT_PATH');
    if (is_string($mount) && trim($mount) !== '') {
        return rtrim(trim($mount), '/') . '/database.sqlite';
    }

    if ((app_on_railway() || !is_file(__DIR__ . '/config.php')) && is_dir('/data')) {
        return '/data/database.sqlite';
    }

    return (string)($config['db_path'] ?? __DIR__ . '/../database.sqlite');
}

/** Extra, non-sensitive diagnostics used only when a connection fails. */
function app_log_db_context(string $dbPath): void
{
    $dir = dirname($dbPath);
    error_log(sprintf(
        '[JMK FR] DB context: path=%s dir_exists=%s dir_writable=%s file_exists=%s pdo_sqlite=%s',
        $dbPath,
        is_dir($dir) ? 'yes' : 'no',
        is_writable($dir) ? 'yes' : 'no',
        is_file($dbPath) ? 'yes' : 'no',
        extension_loaded('pdo_sqlite') ? 'yes' : 'no'
    ));
}

/**
 * Switch a connection to WAL mode.
 *
 * PRAGMA journal_mode does not always honour busy_timeout while another
 * connection is creating/switching the database, so retry briefly instead of
 * failing the whole request during the first deploy.
 */
function app_enable_wal(PDO $pdo): void
{
    for ($attempt = 0; $attempt < 20; $attempt++) {
        try {
            $mode = strtolower((string)$pdo->query('PRAGMA journal_mode = WAL;')->fetchColumn());
            if ($mode === 'wal') {
                return;
            }
        } catch (PDOException $e) {
            $message = strtolower($e->getMessage());
            if (strpos($message, 'locked') === false && strpos($message, 'busy') === false) {
                throw $e;
            }
        }
        usleep(100000); // 100 ms
    }
    error_log('[JMK FR] WAL mode could not be enabled; continuing with the default journal mode');
}

/**
 * Initialize the schema only for a genuinely new and empty database.
 * Existing databases (including ones with data but an unexpected shape) are
 * left untouched and reported in the log.
 */
function app_ensure_schema(PDO $pdo, string $dbPath): void
{
    $tables = $pdo->query(
        "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
    )->fetchAll(PDO::FETCH_COLUMN);

    if (in_array('users', $tables, true)) {
        return; // Normal application database.
    }

    if ($tables !== []) {
        error_log('[JMK FR] Database has tables but no users table; schema left untouched: '
            . implode(',', $tables));
        return;
    }

    $schemaFile = dirname(__DIR__) . '/database.sql';
    if (!is_file($schemaFile) || !is_readable($schemaFile)) {
        error_log('[JMK FR] Schema file is missing or unreadable: ' . $schemaFile);
        return;
    }
    $sql = file_get_contents($schemaFile);
    if ($sql === false || trim($sql) === '') {
        error_log('[JMK FR] Schema file is empty: ' . $schemaFile);
        return;
    }

    // Serialize first-time initialization so two simultaneous requests cannot
    // both create the schema.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $count = (int)$pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        )->fetchColumn();
        if ($count === 0) {
            $pdo->exec($sql);
            error_log('[JMK FR] Initialized new SQLite schema at ' . $dbPath);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $ignored) {
            // Ignore rollback failures; the original error is what matters.
        }
        throw $e;
    }
}

/** Returns a shared PDO connection to SQLite, or null if unavailable. */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }

    $config = app_config();
    $dbPath = app_db_path($config);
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
        // Critical SQLite pragmas - must run on each new connection.
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        app_enable_wal($pdo);
        $pdo->exec('PRAGMA synchronous = NORMAL;');

        try {
            app_ensure_schema($pdo, $absolutePath);
        } catch (Throwable $e) {
            // Keep the connection usable for diagnostics; the request will
            // surface its own friendly error if a table is still missing.
            app_log_exception('DB schema initialization failed', $e);
        }
    } catch (PDOException $e) {
        // Log privately; visitors only ever see a friendly message.
        app_log_exception('DB connection failed', $e);
        app_log_db_context($absolutePath);
        $pdo = null;
    }
    return $pdo;
}
