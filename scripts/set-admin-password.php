<?php
/**
 * Set the password for an existing administrator account.
 *
 * CLI only. This script resolves the database path exactly like the
 * application (JMK_DB_PATH / DB_PATH, Railway volume, config.php), reads the
 * new password without echoing it, hashes it with password_hash(), and updates
 * exactly one existing admin row using a prepared statement.
 *
 * It never prints or logs the password or its hash. The account's role is not
 * changed. Remember-me tokens for that account are revoked and its lockout
 * entries are cleared so the new password can be used immediately.
 *
 * Usage (interactive, recommended):
 *     php scripts/set-admin-password.php
 *
 * Other options:
 *     php scripts/set-admin-password.php --email=admin@jmkfoodhouse.com
 *     printf '%s\n' 'NewPassword1' | php scripts/set-admin-password.php --password-stdin
 *
 * `--password-stdin` avoids the password appearing in the process list, but a
 * shell command containing the password can still be saved in shell history.
 * Prefer the interactive prompt when possible.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

require dirname(__DIR__) . '/includes/db.php';

function set_admin_password_fail(string $message): void
{
    fwrite(STDERR, 'ERROR: ' . $message . "\n");
    exit(1);
}

function set_admin_password_usage(): void
{
    fwrite(STDOUT, <<<TXT
Usage: php scripts/set-admin-password.php [options]

Options:
  --email=ADDRESS     Administrator email to update
                      (default: admin@jmkfoodhouse.com)
  --password-stdin    Read the new password from the first line of stdin
                      instead of prompting interactively
  -h, --help          Show this help

The account must already exist and have the admin role. Only its password is
changed; the role, other users, orders and payments are left untouched.
TXT
    );
    fwrite(STDOUT, "\n");
}

/** Read one line from STDIN, hiding terminal echo when possible. */
function set_admin_password_read_secret(string $label): string
{
    $isTty = false;
    if (function_exists('stream_isatty')) {
        $isTty = @stream_isatty(STDIN);
    } elseif (function_exists('posix_isatty')) {
        $isTty = @posix_isatty(STDIN);
    }

    $hide = $isTty && function_exists('shell_exec');
    if ($hide) {
        @shell_exec('stty -echo 2>/dev/null');
    }

    fwrite(STDERR, $label);
    try {
        $line = fgets(STDIN);
    } finally {
        if ($hide) {
            @shell_exec('stty echo 2>/dev/null');
            fwrite(STDERR, "\n");
        }
    }

    return $line === false ? '' : rtrim($line, "\r\n");
}

$email = 'admin@jmkfoodhouse.com';
$passwordFromStdin = false;
$args = array_slice($argv, 1);

for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '-h' || $arg === '--help') {
        set_admin_password_usage();
        exit(0);
    }
    if ($arg === '--password-stdin') {
        $passwordFromStdin = true;
        continue;
    }
    if (strncmp($arg, '--email=', 8) === 0) {
        $email = substr($arg, 8);
        continue;
    }
    if ($arg === '--email' && isset($args[$i + 1])) {
        $email = $args[++$i];
        continue;
    }
    set_admin_password_fail('unknown argument "' . $arg . '". Use --help.');
}

$email = strtolower(trim($email));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    set_admin_password_fail('the email address is not valid.');
}

$password = set_admin_password_read_secret('New password: ');
if ($password === '') {
    set_admin_password_fail('the password cannot be empty.');
}
if (strlen($password) < 8) {
    set_admin_password_fail('the password must be at least 8 characters long.');
}
if (strlen($password) > 72) {
    set_admin_password_fail('the password must be 72 characters or fewer.');
}
if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    set_admin_password_fail('the password must include at least one letter and one number.');
}

if (!$passwordFromStdin) {
    $confirm = set_admin_password_read_secret('Confirm new password: ');
    if (!hash_equals($password, $confirm)) {
        set_admin_password_fail('the passwords do not match.');
    }
}

$pdo = db();
if (!$pdo) {
    set_admin_password_fail('the database is unavailable. Check the [JMK FR] runtime log.');
}

try {
    $lookup = $pdo->prepare('SELECT id, username, email, role FROM users WHERE lower(email) = ?');
    $lookup->execute([$email]);
    $matches = $lookup->fetchAll();

    if (count($matches) === 0) {
        set_admin_password_fail('no account exists with email ' . $email . '.');
    }
    if (count($matches) > 1) {
        set_admin_password_fail('more than one account matched that email; refusing to change anything.');
    }

    $user = $matches[0];
    if ($user['role'] !== 'admin') {
        set_admin_password_fail('account ' . $user['email'] . ' is not an administrator; refusing to change it.');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($hash) || strlen($hash) < 50 || !password_verify($password, $hash)) {
        set_admin_password_fail('PHP could not generate a valid password hash.');
    }

    $pdo->beginTransaction();

    $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND email = ?');
    $update->execute([$hash, $user['id'], $user['email']]);
    $changed = $update->rowCount();
    if ($changed !== 1) {
        $pdo->rollBack();
        set_admin_password_fail('expected to update exactly one account, but updated ' . $changed . '.');
    }

    // Password changes invalidate persistent logins and any temporary lockout.
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$user['id']]);
    $pdo->prepare('DELETE FROM login_attempts WHERE lower(identifier) = ? OR lower(identifier) = ?')
        ->execute([strtolower($user['email']), strtolower($user['username'])]);

    $pdo->commit();

    $verify = $pdo->prepare('SELECT password_hash, role FROM users WHERE id = ?');
    $verify->execute([$user['id']]);
    $saved = $verify->fetch();
    if (!$saved || $saved['role'] !== 'admin' || !password_verify($password, (string)$saved['password_hash'])) {
        set_admin_password_fail('verification after the update failed.');
    }

    fwrite(STDOUT, 'OK: updated 1 administrator row: ' . $user['username'] . ' <' . $user['email'] . ">\n");
    fwrite(STDOUT, "Role preserved: admin. Remember-me tokens revoked; lockout entries cleared for this account.\n");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    app_log_exception('set-admin-password failed', $e);
    set_admin_password_fail('the password could not be updated. See the [JMK FR] runtime log.');
}
