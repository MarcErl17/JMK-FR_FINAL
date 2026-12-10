<?php
/** Shared top of the Login / Sign Up pages. Expects $pageTitle and $activeTab ('login'|'signup'). */
?><!DOCTYPE html>
<html lang="en" class="no-js">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | JMK FR FOODHOUSE</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/nav-auth.css">
    <script>document.documentElement.className = 'js';</script>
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
            <?php require __DIR__ . '/nav_auth.php'; ?>
        </nav>
    </header>

    <main class="auth-stage">
        <!-- Decorative layer: never receives clicks -->
        <div class="auth-bg" aria-hidden="true">
            <div class="glow glow-a"></div>
            <div class="glow glow-b"></div>
            <?php for ($i = 1; $i <= 16; $i++): ?>
                <span class="dot" style="--x:<?= ($i * 37) % 97 + 1 ?>%;--s:<?= 4 + ($i * 5) % 9 ?>px;--d:<?= 9 + ($i * 3) % 11 ?>s;--t:<?= -(($i * 7) % 14) ?>s"></span>
            <?php endfor; ?>
            <svg class="ring ring-a" viewBox="0 0 200 200"><circle cx="100" cy="100" r="96" /><circle cx="100" cy="100" r="70" /><circle cx="100" cy="100" r="44" /></svg>
            <svg class="ring ring-b" viewBox="0 0 200 200"><circle cx="100" cy="100" r="96" /><circle cx="100" cy="100" r="62" /></svg>
        </div>

        <div class="auth-layout">
            <aside class="auth-brand">
                <p class="eyebrow">Welcome to</p>
                <h2>JMK FR FOODHOUSE</h2>
                <span class="gold-line"></span>
                <p class="tagline"><?= $activeTab === 'signup'
                    ? 'Create your account and join the JMK FR FOODHOUSE family.'
                    : 'Good to see you again. Log in to continue to your account.' ?></p>
            </aside>

            <section class="auth-card" aria-labelledby="auth-title">
                <div class="auth-tabs" role="tablist">
                    <a href="login.php<?= isset($_GET['next']) ? '?next=' . urlencode(safe_next($_GET['next'])) : '' ?>"
                       class="<?= $activeTab === 'login' ? 'active' : '' ?>" <?= $activeTab === 'login' ? 'aria-current="page"' : '' ?>>Login</a>
                    <a href="signup.php" class="<?= $activeTab === 'signup' ? 'active' : '' ?>" <?= $activeTab === 'signup' ? 'aria-current="page"' : '' ?>>Sign Up</a>
                </div>
