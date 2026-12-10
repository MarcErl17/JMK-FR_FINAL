<?php
/** Login / Sign Up (guests) or Account / Logout (signed-in users) links for the site nav. */
$__u = current_user();
if ($__u): ?>
<?php if (is_admin()): ?><a href="admin.php" class="nav-auth">Admin</a><?php endif; ?>
<a href="account.php" class="nav-auth nav-user" title="Your account">Hi, <?= e(explode(' ', trim($__u['full_name']))[0] ?: $__u['username']) ?></a>
            <a href="logout.php" class="nav-auth">Logout</a>
<?php else: ?>
<a href="login.php" class="nav-auth">Login</a>
            <a href="signup.php" class="nav-auth nav-signup">Sign Up</a>
<?php endif; ?>
