<?php
require_once __DIR__ . '/includes/auth.php';
auth_boot();

if (current_user()) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('signup.php');
    }

    $fullName = trim(preg_replace('/\s+/', ' ', (string)($_POST['full_name'] ?? '')));
    $username = trim((string)($_POST['username'] ?? ''));
    $email    = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');
    $terms    = !empty($_POST['terms']);

    $errors = [];
    if ($fullName === '' || $username === '' || $email === '' || $password === '' || $confirm === '') {
        $errors[] = 'Please complete all required fields.';
    } else {
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            $errors[] = 'Full name must be between 2 and 100 characters.';
        }
        if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) {
            $errors[] = 'Username must be 3-30 characters: letters, numbers, underscore or dot only.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif (strlen($password) > 72) {
            $errors[] = 'Password must be 72 characters or fewer.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors[] = 'Password must include at least one letter and one number.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Password and confirm password do not match.';
        }
    }
    if (!$terms) {
        $errors[] = 'You must accept the Terms and Conditions to register.';
    }

    $pdo = null;
    if (!$errors) {
        $pdo = db();
        if (!$pdo) {
            $errors[] = 'We could not reach the database right now. Please try again in a moment.';
        }
    }

    if (!$errors) {
        try {
            $st = $pdo->prepare('SELECT email, username FROM users WHERE email = ? OR username = ?');
            $st->execute([$email, $username]);
            foreach ($st->fetchAll() as $row) {
                if (strcasecmp($row['email'], $email) === 0) {
                    $errors['email'] = 'That email address is already registered. Try logging in instead.';
                }
                if (strcasecmp($row['username'], $username) === 0) {
                    $errors['username'] = 'That username is already taken. Please choose another.';
                }
            }

            if (!$errors) {
                try {
                    $pdo->prepare('INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)')
                        ->execute([$fullName, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {      // unique key hit (two sign-ups at the same moment)
                        $errors[] = 'That email or username is already registered.';
                    } else {
                        throw $e;
                    }
                }
            }
        } catch (PDOException $e) {
            error_log('[JMK FR] signup: ' . $e->getMessage());
            $errors[] = 'Something went wrong on our side. Please try again later.';
        }
    }

    if ($errors) {
        foreach ($errors as $msg) {
            flash_set('error', $msg);
        }
        old_set(['full_name' => $fullName, 'username' => $username, 'email' => $email, 'terms' => $terms]);
        redirect('signup.php');
    }

    flash_set('success', 'Your account has been created successfully! You can now log in.');
    old_set(['identifier' => $username]);
    redirect('login.php');
}

$old = old_get();
$pageTitle = 'Sign Up';
$activeTab = 'signup';
require __DIR__ . '/includes/auth_top.php';
?>
                <h2 id="auth-title">Create your account</h2>
                <p class="subtitle">It only takes a minute.</p>

                <?php require __DIR__ . '/includes/flash_messages.php'; ?>

                <form method="post" action="signup.php" id="signup-form" novalidate>
                    <?= csrf_field() ?>

                    <div class="field">
                        <label for="full_name">Full name</label>
                        <input type="text" id="full_name" name="full_name" autocomplete="name" required maxlength="100"
                               value="<?= e($old['full_name'] ?? '') ?>">
                        <small class="field-error" data-for="full_name"></small>
                    </div>

                    <div class="field-grid">
                        <div class="field">
                            <label for="username">Username</label>
                            <input type="text" id="username" name="username" autocomplete="username" required maxlength="30"
                                   value="<?= e($old['username'] ?? '') ?>">
                            <small class="field-error" data-for="username"></small>
                        </div>
                        <div class="field">
                            <label for="email">Email address</label>
                            <input type="email" id="email" name="email" autocomplete="email" required maxlength="150"
                                   value="<?= e($old['email'] ?? '') ?>">
                            <small class="field-error" data-for="email"></small>
                        </div>
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input type="password" id="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72">
                            <button type="button" class="toggle-pw" data-target="password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        <div class="strength" id="pw-strength" aria-hidden="true"><span></span></div>
                        <small class="hint">At least 8 characters, with a letter and a number.</small>
                        <small class="field-error" data-for="password"></small>
                    </div>

                    <div class="field">
                        <label for="confirm_password">Confirm password</label>
                        <div class="password-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                            <button type="button" class="toggle-pw" data-target="confirm_password" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                        <small class="field-error" data-for="confirm_password"></small>
                    </div>

                    <div class="field">
                        <label class="check"><input type="checkbox" id="terms" name="terms" value="1" <?= !empty($old['terms']) ? 'checked' : '' ?>>
                            <span>I agree to the <a href="#terms-text" class="link" id="terms-link">Terms and Conditions</a></span></label>
                        <small class="field-error" data-for="terms"></small>
                        <details class="terms-text" id="terms-text">
                            <summary>Read the terms</summary>
                            <p>By creating an account you agree to provide accurate information, keep your password private,
                               and use JMK FR FOODHOUSE services lawfully. We store your name, email and username to run your
                               account and will not sell your details. <em>Replace this placeholder with your restaurant's
                               final terms before going live.</em></p>
                        </details>
                    </div>

                    <button type="submit" class="btn btn-block">Create Account</button>
                </form>

                <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
