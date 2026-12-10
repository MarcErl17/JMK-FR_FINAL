<?php
/** Shared helpers for checkout, order history and admin pages. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/products.php';

const PAYMENT_METHODS = [
    'cod'    => 'Cash on Delivery',
    'pickup' => 'Cash on Pickup',
    'gcash'  => 'GCash (DEMO PAYMENT)',
    'card'   => 'Card Payment (DEMO PAYMENT)',
];
const ORDER_STATUSES   = ['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Out for Delivery', 'Completed', 'Cancelled'];
const PAYMENT_STATUSES = ['Pending', 'Unpaid', 'Paid'];
const MAX_QTY = 50;

function peso($n): string { return '₱' . number_format((float)$n, 2); }

/** Formats a SQLite UTC datetime (datetime('now')) in the server's local timezone. */
function fmt_datetime(?string $utc, string $format): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
    } catch (Exception $e) {
        return $utc;
    }
}

function must_db(): PDO
{
    $pdo = db();
    if (!$pdo) {
        http_response_code(503);
        exit('The database is unavailable. Check that the SQLite database file exists and is writable (see README_SETUP.md).');
    }
    return $pdo;
}

function badge(string $status): string
{
    return '<span class="badge badge-' . e(strtolower(str_replace(' ', '-', $status))) . '">' . e($status) . '</span>';
}

function page_header(string $title): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | JMK FR FOODHOUSE</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/nav-auth.css">
    <link rel="stylesheet" href="assets/css/shop.css">
    <script src="cart.js"></script>
</head>
<body class="shop-page">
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
    <?php require __DIR__ . '/flash_banner.php'; ?>
    <main class="shop">
        <h2 class="shop-title"><?= e($title) ?></h2>
<?php
}

function page_footer(): void
{
    // After an order is saved, empty the browser cart once.
    if (!empty($_SESSION['clear_cart'])) {
        unset($_SESSION['clear_cart']);
        echo '<script>Cart.clear();</script>';
    }
    echo '</main><footer><p>&copy; 2026 JMK FR FOODHOUSE. All rights reserved.</p></footer></body></html>';
}

/** Loads one order. Pass $userId to restrict it to its owner. */
function find_order(PDO $pdo, string $number, ?int $userId = null): ?array
{
    $sql = 'SELECT o.*, p.method, p.status AS payment_status, p.transaction_ref, p.paid_at
            FROM orders o JOIN payments p ON p.order_id = o.id WHERE o.order_number = ?';
    $args = [$number];
    if ($userId !== null) {
        $sql .= ' AND o.user_id = ?';
        $args[] = $userId;
    }
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetch() ?: null;
}

function order_summary(PDO $pdo, array $o): void
{
    $st = $pdo->prepare('SELECT product_name, unit_price, quantity FROM order_items WHERE order_id = ? ORDER BY id');
    $st->execute([$o['id']]);
    ?>
    <div class="panel">
        <dl class="details">
            <dt>Order number</dt><dd><?= e($o['order_number']) ?></dd>
            <dt>Order date</dt><dd><?= e(fmt_datetime($o['created_at'], 'M j, Y g:i A')) ?></dd>
            <dt>Order status</dt><dd><?= badge($o['order_status']) ?></dd>
            <dt>Payment method</dt><dd><?= e(PAYMENT_METHODS[$o['method']]) ?></dd>
            <dt>Payment status</dt><dd><?= badge($o['payment_status']) ?></dd>
            <?php if ($o['transaction_ref']): ?><dt>Demo transaction ref.</dt><dd><?= e($o['transaction_ref']) ?></dd><?php endif; ?>
            <dt>Customer</dt><dd><?= e($o['customer_name']) ?>, <?= e($o['contact_number']) ?></dd>
            <dt>Receive by</dt><dd><?= e($o['fulfillment']) ?></dd>
            <?php if ($o['address'] !== ''): ?><dt>Address</dt><dd><?= e($o['address']) ?></dd><?php endif; ?>
            <?php if ($o['notes'] !== ''): ?><dt>Instructions</dt><dd><?= nl2br(e($o['notes'])) ?></dd><?php endif; ?>
        </dl>
    </div>
    <div class="panel table-wrap">
        <table>
            <thead><tr><th>Product</th><th>Price</th><th>Qty</th><th>Subtotal</th></tr></thead>
            <tbody>
            <?php foreach ($st->fetchAll() as $i): ?>
                <tr><td><?= e($i['product_name']) ?></td><td><?= peso($i['unit_price']) ?></td>
                    <td><?= (int)$i['quantity'] ?></td><td><?= peso($i['unit_price'] * $i['quantity']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="3">Total</th><th><?= peso($o['total']) ?></th></tr></tfoot>
        </table>
    </div>
<?php
}
