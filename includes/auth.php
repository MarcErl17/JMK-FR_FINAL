<?php
/**
 * Shared authentication helpers: sessions, CSRF, flash messages,
 * rate limiting, "remember me" and access checks.
 */
require_once __DIR__ . '/db.php';

const REMEMBER_COOKIE = 'jmk_remember';

/* ---------- Output / navigation helpers ---------- */

function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Only allow redirects to a short whitelist of our own pages (prevents open redirects and login loops). */
function safe_next(?string $next, string $default = 'index.php'): string
{
    $allowed = ['index.php', 'product.php', 'cart.php', 'contact.php', 'aboutus.php', 'account.php', 'checkout.php', 'admin.php', 'admin_orders.php'];
    return in_array((string)$next, $allowed, true) ? (string)$next : $default;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    // Do not trust a client-supplied X-Forwarded-Proto unless the deployment
    // explicitly says a trusted reverse proxy sets it (config trust_proxy).
    if (empty(app_config()['trust_proxy'])) {
        return false;
    }
    $proto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    return $proto === 'https';
}

/* ---------- Sessions ---------- */

function session_start_secure(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('JMKSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),   // true automatically on HTTPS (production)
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Call at the top of every page: starts the session and restores "remember me" logins. */
function auth_boot(): void
{
    session_start_secure();
    if (empty($_SESSION['user_id']) && !empty($_COOKIE[REMEMBER_COOKIE])) {
        remember_restore();
    }
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    session_start_secure();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    session_start_secure();
    $sent = $_POST['csrf'] ?? '';
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

/* ---------- Flash messages (survive redirects) ---------- */

function flash_set(string $type, string $message): void
{
    session_start_secure();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_get(): array
{
    session_start_secure();
    $m = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $m;
}

/** Remember non-sensitive form values (never passwords) across a redirect. */
function old_set(array $values): void
{
    session_start_secure();
    $_SESSION['old'] = $values;
}

function old_get(): array
{
    session_start_secure();
    $o = $_SESSION['old'] ?? [];
    unset($_SESSION['old']);
    return $o;
}

/* ---------- Current user / access control ---------- */

function current_user(): ?array
{
    session_start_secure();
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id'        => (int)$_SESSION['user_id'],
        'full_name' => (string)($_SESSION['full_name'] ?? ''),
        'username'  => (string)($_SESSION['username'] ?? ''),
    ];
}

function require_login(): array
{
    auth_boot();
    $u = current_user();
    if (!$u) {
        flash_set('error', 'Please log in to view that page.');
        $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
        redirect('login.php?next=' . urlencode($self));
    }
    return $u;
}

/** Role is read from the database on every request, so it cannot be faked by the browser. */
function is_admin(): bool
{
    static $result = null;
    if ($result === null) {
        $result = false;
        $u = current_user();
        if ($u && ($pdo = db())) {
            try {
                $st = $pdo->prepare('SELECT role FROM users WHERE id = ?');
                $st->execute([$u['id']]);
                $result = $st->fetchColumn() === 'admin';
            } catch (PDOException $e) {
                error_log('[JMK FR] is_admin: ' . $e->getMessage());
            }
        }
    }
    return $result;
}

function require_admin(): array
{
    $u = require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('403 - Administrators only. <a href="index.php">Back to homepage</a>');
    }
    return $u;
}

function login_user(array $row, bool $remember): void
{
    session_start_secure();
    session_regenerate_id(true);               // prevents session fixation
    $_SESSION['user_id']   = (int)$row['id'];
    $_SESSION['full_name'] = $row['full_name'];
    $_SESSION['username']  = $row['username'];
    $_SESSION['csrf']      = bin2hex(random_bytes(32));
    if ($remember) {
        remember_issue((int)$row['id']);
    }
}

function logout_user(): void
{
    session_start_secure();
    remember_forget();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ---------- "Remember me" (selector + hashed validator) ---------- */

function remember_cookie_set(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function remember_issue(int $userId): void
{
    $pdo = db();
    if (!$pdo) { return; }
    $days      = (int)app_config()['remember_days'];
    $selector  = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $expires   = time() + $days * 86400;
    $expires_at = date('Y-m-d H:i:s', $expires);
    try {
        $pdo->prepare('INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at)
                       VALUES (?, ?, ?, ?)')
            ->execute([$userId, $selector, hash('sha256', $validator), $expires_at]);
        remember_cookie_set($selector . ':' . $validator, $expires);
    } catch (PDOException $e) {
        error_log('[JMK FR] remember_issue: ' . $e->getMessage());
    }
}

function remember_restore(): void
{
    $parts = explode(':', (string)($_COOKIE[REMEMBER_COOKIE] ?? ''), 2);
    if (count($parts) !== 2 || !ctype_xdigit($parts[0]) || !ctype_xdigit($parts[1])) {
        remember_cookie_set('', time() - 3600);
        return;
    }
    $pdo = db();
    if (!$pdo) { return; }
    try {
        $st = $pdo->prepare('SELECT t.id, t.validator_hash, u.id AS uid, u.full_name, u.username
                             FROM remember_tokens t JOIN users u ON u.id = t.user_id
                             WHERE t.selector = ? AND t.expires_at > ? LIMIT 1');
        $st->execute([$parts[0], date('Y-m-d H:i:s')]);
        $row = $st->fetch();
        if ($row && hash_equals($row['validator_hash'], hash('sha256', $parts[1]))) {
            $pdo->prepare('DELETE FROM remember_tokens WHERE id = ?')->execute([$row['id']]);
            login_user(['id' => $row['uid'], 'full_name' => $row['full_name'], 'username' => $row['username']], true);
        } else {
            remember_cookie_set('', time() - 3600);   // invalid or expired token
        }
    } catch (PDOException $e) {
        error_log('[JMK FR] remember_restore: ' . $e->getMessage());
    }
}

function remember_forget(): void
{
    $parts = explode(':', (string)($_COOKIE[REMEMBER_COOKIE] ?? ''), 2);
    if (count($parts) === 2 && ctype_xdigit($parts[0]) && ($pdo = db())) {
        try {
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$parts[0]]);
        } catch (PDOException $e) {
            error_log('[JMK FR] remember_forget: ' . $e->getMessage());
        }
    }
    remember_cookie_set('', time() - 3600);
}

/* ---------- Login rate limiting ---------- */

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** True when this IP + account combination has too many recent failures. */
function login_is_locked(PDO $pdo, string $identifier): bool
{
    $c = app_config();
    // SQLite stores attempted_at as UTC (datetime('now')), so the cutoff must be UTC too.
    $cutoff = gmdate('Y-m-d H:i:s', time() - (int)$c['lockout_minutes'] * 60);
    $st = $pdo->prepare('SELECT
            SUM(identifier = ?) AS same_account,
            COUNT(*)            AS from_ip
        FROM login_attempts
        WHERE ip_address = ? AND attempted_at > ?');
    $st->execute([$identifier, client_ip(), $cutoff]);
    $r = $st->fetch();
    return (int)$r['same_account'] >= (int)$c['max_attempts'] || (int)$r['from_ip'] >= (int)$c['max_attempts'] * 4;
}

function login_record_failure(PDO $pdo, string $identifier): void
{
    $pdo->prepare('INSERT INTO login_attempts (ip_address, identifier) VALUES (?, ?)')
        ->execute([client_ip(), $identifier]);
}

function login_clear_failures(PDO $pdo, string $identifier): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND identifier = ?')
        ->execute([client_ip(), $identifier]);
}
