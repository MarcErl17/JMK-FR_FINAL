<?php
/**
 * One-off admin password reset for the JMK FR FOODHOUSE SQLite deployment.
 *
 * Run on the target environment (e.g. Railway SSH/shell) so it uses the same
 * DB path resolution and PHP runtime as the application:
 *
 *   JMK_ADMIN_EMAIL='admin@jmkfoodhouse.com' \
 *   JMK_ADMIN_NEW_PASSWORD='Admin@12345' \
 *   php scripts/reset-admin-password.php
 *
 * Safety:
 * - CLI only.
 * - Updates ONLY the existing admin row matching the given email + role='admin'.
 * - Uses prepared statements.
 * - Never prints passwords or password hashes.
 * - Does not create/delete users, tables, or databases.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

require dirname(__DIR__) . '/includes/db.php';

$email = trim((string)(getenv('JMK_ADMIN_EMAIL') ?: ''));
$newPassword = (string)(getenv('JMK_ADMIN_NEW_PASSWORD') ?: '');

if ($email === '' || $newPassword === '') {
    fwrite(STDERR, "Missing JMK_ADMIN_EMAIL or JMK_ADMIN_NEW_PASSWORD.\n");
    exit(2);
}
if (strlen($newPassword) < 8) {
    fwrite(STDERR, "Refusing: password is too short.\n");
    exit(2);
}

$config = app_config();
$path = app_db_path($config);
$real = realpath($path) ?: $path;

echo "Resolved DB path : {$real}\n";
echo "File exists      : " . (is_file($real) ? 'yes' : 'no') . "\n";

$pdo = db();
if (!$pdo) {
    fwrite(STDERR, "Database unavailable. Check [JMK FR] runtime logs.\n");
    exit(1);
}

$pdo->beginTransaction();
try {
    $st = $pdo->prepare('SELECT id, email, role, password_hash FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $user = $st->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $pdo->rollBack();
        fwrite(STDERR, "No user found for the provided email.\n");
        exit(1);
    }

    $hash = (string)($user['password_hash'] ?? '');
    $info = password_get_info($hash);
    $algo = isset($info['algo']) ? (int)$info['algo'] : 0;
    $algoName = isset($info['algoName']) ? (string)$info['algoName'] : 'unknown';

    echo "Account found    : yes\n";
    echo "User id          : " . (int)$user['id'] . "\n";
    echo "Role             : " . (string)$user['role'] . "\n";
    echo "Email matches    : " . (hash_equals(strtolower($email), strtolower((string)$user['email'])) ? 'yes' : 'no') . "\n";
    echo "Hash length      : " . strlen($hash) . "\n";
    echo "Hash algo        : {$algoName} ({$algo})\n";
    echo "Hash valid       : " . ($algo !== 0 ? 'yes' : 'no') . "\n";
    echo "Verify current   : " . (password_verify($newPassword, $hash) ? 'true' : 'false') . "\n";

    if ((string)$user['role'] !== 'admin') {
        $pdo->rollBack();
        fwrite(STDERR, "Refusing: matched account is not an admin.\n");
        exit(1);
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if (!is_string($newHash) || $newHash === '') {
        $pdo->rollBack();
        fwrite(STDERR, "Failed to generate password hash.\n");
        exit(1);
    }

    $newInfo = password_get_info($newHash);
    $newVerify = password_verify($newPassword, $newHash);
    if ((int)($newInfo['algo'] ?? 0) === 0 || $newVerify !== true) {
        $pdo->rollBack();
        fwrite(STDERR, "Generated hash failed validation.\n");
        exit(1);
    }

    $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND email = ? AND role = 'admin'");
    $upd->execute([$newHash, (int)$user['id'], $email]);
    $count = $upd->rowCount();

    if ($count !== 1) {
        $pdo->rollBack();
        fwrite(STDERR, "Refusing: expected to update exactly 1 row, updated {$count}.\n");
        exit(1);
    }

    // Re-read and verify inside the same transaction.
    $chk = $pdo->prepare('SELECT email, role, password_hash FROM users WHERE id = ? LIMIT 1');
    $chk->execute([(int)$user['id']]);
    $after = $chk->fetch(PDO::FETCH_ASSOC);
    $afterOk = $after
        && (string)$after['role'] === 'admin'
        && hash_equals(strtolower($email), strtolower((string)$after['email']))
        && password_verify($newPassword, (string)$after['password_hash']);

    if (!$afterOk) {
        $pdo->rollBack();
        fwrite(STDERR, "Post-update verification failed; rolled back.\n");
        exit(1);
    }

    $pdo->commit();

    echo "Rows updated     : 1\n";
    echo "Post-verify      : true\n";
    echo "Role after       : admin\n";
    echo "RESULT           : OK (password updated for existing admin account only)\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
