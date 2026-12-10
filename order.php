<?php
require_once __DIR__ . '/includes/shop.php';
$u = require_login();
$pdo = must_db();
$number = is_string($_GET['no'] ?? null) ? $_GET['no'] : '';
$o = find_order($pdo, $number, $u['id']);      // only the owner can open it
if (!$o) { http_response_code(404); }
page_header($o && isset($_GET['placed']) ? 'Order Confirmed' : 'Order Details');
if (!$o): ?>
    <div class="panel"><p>Order not found.</p></div>
<?php else:
    if (isset($_GET['placed'])): ?><div class="alert alert-success" role="status">Thank you! Your order has been saved.</div><?php endif;
    order_summary($pdo, $o);
endif; ?>
<p class="actions">
    <?php if ($o && $o['payment_status'] === 'Pending' && in_array($o['method'], ['gcash', 'card'], true) && $o['order_status'] !== 'Cancelled'): ?>
        <a class="btn" href="payment.php?no=<?= e(urlencode($o['order_number'])) ?>">Complete Demo Payment</a>
    <?php endif; ?>
    <a class="btn" href="index.php">Return to Homepage</a>
    <a class="link" href="account.php">Order History</a>
</p>
<?php page_footer();
