<?php
require_once __DIR__ . '/includes/auth.php';
auth_boot();
$pageTitle = 'Forgot Password';
$activeTab = 'login';
require __DIR__ . '/includes/auth_top.php';
?>
                <h2 id="auth-title">Forgot your password?</h2>
                <p class="subtitle">Automatic password reset by email isn't set up on this website yet.</p>
                <div class="alert alert-info" role="status">
                    Please email us at <a class="link" href="mailto:Jmkfrfood@gmail.com">Jmkfrfood@gmail.com</a>
                    from the address you registered with and we'll help you get back in.
                </div>
                <p class="switch"><a href="login.php">&larr; Back to login</a></p>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
