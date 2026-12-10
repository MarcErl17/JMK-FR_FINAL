<?php
require_once __DIR__ . '/includes/shop.php';
$u = require_login();                      // protected page: redirects guests to login.php
$pdo = must_db();

$st = $pdo->prepare('SELECT full_name, username, email, created_at FROM users WHERE id = ?');
$st->execute([$u['id']]);
$row = $st->fetch();
if (!$row) {                               // account no longer exists
    logout_user();
    session_start_secure();
    flash_set('error', 'Please log in again.');
    redirect('login.php');
}
$st = $pdo->prepare('SELECT o.order_number, o.created_at, o.total, o.order_status, p.method, p.status AS payment_status
                     FROM orders o JOIN payments p ON p.order_id = o.id WHERE o.user_id = ? ORDER BY o.id DESC');
$st->execute([$u['id']]);
$orders = $st->fetchAll();

page_header('My Account');
?>
<div class="panel">
    <p class="subtitle">You are logged in.</p>
    <dl class="details">
        <dt>Full name</dt><dd><?= e($row['full_name']) ?></dd>
        <dt>Username</dt><dd><?= e($row['username']) ?></dd>
        <dt>Email</dt><dd><?= e($row['email']) ?></dd>
        <dt>Member since</dt><dd><?= e(date('F j, Y', strtotime($row['created_at']))) ?></dd>
    </dl>
    <a href="logout.php" class="btn">Logout</a>
</div>
<div class="panel table-wrap">
    <h3>Order History</h3>
    <?php if (!$orders): ?>
        <p>No orders yet. <a class="link" href="product.php">Browse products</a></p>
    <?php else: ?>
    <table>
        <thead><tr><th>Order no.</th><th>Date</th><th>Total</th><th>Payment</th><th>Payment status</th><th>Order status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><?= e($o['order_number']) ?></td>
                <td><?= e(date('M j, Y', strtotime($o['created_at']))) ?></td>
                <td><?= peso($o['total']) ?></td>
                <td><?= e(PAYMENT_METHODS[$o['method']]) ?></td>
                <td><?= badge($o['payment_status']) ?></td>
                <td><?= badge($o['order_status']) ?></td>
                <td><a class="link" href="order.php?no=<?= e(urlencode($o['order_number'])) ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php page_footer();
