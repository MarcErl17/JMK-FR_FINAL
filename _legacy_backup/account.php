<?php
require_once __DIR__ . '/includes/auth.php';
$u = require_login();                      // protected page: redirects guests to login.php

$row = null;
if ($pdo = db()) {
    try {
        $st = $pdo->prepare('SELECT full_name, username, email, created_at FROM users WHERE id = ?');
        $st->execute([$u['id']]);
        $row = $st->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('[JMK FR] account: ' . $e->getMessage());
    }
}
if (!$row) {                               // account vanished or DB down: end the session safely
    logout_user();
    session_start_secure();
    flash_set('error', 'Please log in again.');
    redirect('login.php');
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account | JMK FR FOODHOUSE</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/nav-auth.css">
</head>
<body class="auth-page">
    <header>
        <h1>JMK FR FOODHOUSE</h1>
        <nav>
            <a href="index.php">Home</a>
            <a href="product.php">Product</a>
            <a href="cart.php">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="aboutus.php">About Us</a>
            <?php require __DIR__ . '/includes/nav_auth.php'; ?>
        </nav>
    </header>
    <?php require __DIR__ . '/includes/flash_banner.php'; ?>
    <main class="auth-stage">
        <div class="auth-bg" aria-hidden="true"><div class="glow glow-a"></div><div class="glow glow-b"></div></div>
        <div class="auth-layout single">
            <section class="auth-card">
                <h2>My Account</h2>
                <p class="subtitle">You are logged in.</p>
                <dl class="account-details">
                    <dt>Full name</dt><dd><?= e($row['full_name']) ?></dd>
                    <dt>Username</dt><dd><?= e($row['username']) ?></dd>
                    <dt>Email</dt><dd><?= e($row['email']) ?></dd>
                    <dt>Member since</dt><dd><?= e(date('F j, Y', strtotime($row['created_at']))) ?></dd>
                </dl>
                <a href="logout.php" class="btn btn-block">Logout</a>
                <p class="back-home"><a href="index.php">&larr; Back to homepage</a></p>
            </section>
        </div>
    </main>
    <footer><p>&copy; 2026 JMK FR FOODHOUSE. All rights reserved.</p></footer>
</body>
</html>
