<?php
require_once __DIR__ . '/includes/auth.php';
auth_boot();

$next = safe_next($_GET['next'] ?? $_POST['next'] ?? null);

// Already signed in? Nothing to do here.
if (current_user()) {
    redirect($next);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'login.php' . ($next !== 'index.php' ? '?next=' . urlencode($next) : '');

    if (!csrf_verify()) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect($back);
    }

    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');
    $remember   = !empty($_POST['remember']);

    if ($identifier === '' || $password === '') {
        flash_set('error', 'Please enter your email/username and password.');
        old_set(['identifier' => $identifier]);
        redirect($back);
    }
    $identifier = mb_substr($identifier, 0, 150);

    $pdo = db();
    if (!$pdo) {
        flash_set('error', 'We could not reach the database right now. Please try again in a moment.');
        old_set(['identifier' => $identifier]);
        redirect($back);
    }

    try {
        if (login_is_locked($pdo, $identifier)) {
            flash_set('error', 'Too many failed attempts. Please wait ' . (int)app_config()['lockout_minutes'] . ' minutes and try again.');
            old_set(['identifier' => $identifier]);
            redirect($back);
        }

        $st = $pdo->prepare('SELECT id, full_name, username, password_hash, role FROM users WHERE email = ? OR username = ? LIMIT 1');
        $st->execute([$identifier, $identifier]);
        $user = $st->fetch();

        // Always run password_verify (against a dummy hash if no account) so timing doesn't reveal which accounts exist.
        $hash = $user ? $user['password_hash'] : password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $ok = password_verify($password, $hash);

        if ($user && $ok) {
            login_clear_failures($pdo, $identifier);
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user($user, $remember);
            flash_set('success', 'Welcome back, ' . explode(' ', trim($user['full_name']))[0] . '! You are now logged in.');
            redirect($user['role'] === 'admin' && $next === 'index.php' ? 'admin.php' : $next);
        }

        login_record_failure($pdo, $identifier);
        // Same message for wrong password and unknown account (prevents account enumeration).
        flash_set('error', 'Invalid email/username or password. Please try again.');
        old_set(['identifier' => $identifier]);
        redirect($back);
    } catch (PDOException $e) {
        error_log('[JMK FR] login: ' . $e->getMessage());
        flash_set('error', 'Something went wrong on our side. Please try again later.');
        old_set(['identifier' => $identifier]);
        redirect($back);
    }
}

$old = old_get();
$pageTitle = 'Login';
$activeTab = 'login';
require __DIR__ . '/includes/auth_top.php';
?>
                <h2 id="auth-title">Login</h2>
                <p class="subtitle">Enter your details to access your account.</p>

                <?php require __DIR__ . '/includes/flash_messages.php'; ?>

                <form method="post" action="login.php" id="login-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="next" value="<?= e($next) ?>">

                    <div class="field">
                        <label for="identifier">Email or username</label>
                        <input type="text" id="identifier" name="identifier" autocomplete="username"
                               value="<?= e($old['identifier'] ?? '') ?>" required maxlength="150">
                        <small class="field-error" data-for="identifier"></small>
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input type="password" id="password" name="password" autocomplete="current-password" required>
                            <button type="button" class="toggle-pw" data-target="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        <small class="field-error" data-for="password"></small>
                    </div>

                    <div class="row-between">
                        <label class="check"><input type="checkbox" name="remember" value="1"> <span>Remember me</span></label>
                        <a class="link" href="forgot-password.php">Forgot password?</a>
                    </div>

                    <button type="submit" class="btn btn-block">Login</button>
                </form>

                <p class="switch">New to JMK FR FOODHOUSE? <a href="signup.php">Create an account</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
