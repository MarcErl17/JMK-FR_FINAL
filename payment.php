<?php
require_once __DIR__ . '/includes/shop.php';
$u = require_login();
$pdo = must_db();
$number = is_string($_GET['no'] ?? null) ? $_GET['no'] : '';
$o = find_order($pdo, $number, $u['id']);
if (!$o) { flash_set('error', 'Order not found.'); redirect('account.php'); }
$view = 'order.php?no=' . urlencode($o['order_number']);
if (!in_array($o['method'], ['gcash', 'card'], true) || $o['payment_status'] !== 'Pending' || $o['order_status'] === 'Cancelled') {
    redirect($view);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('payment.php?no=' . urlencode($o['order_number']));
    }
    $ref = 'DEMO-' . strtoupper($o['method']) . '-' . strtoupper(bin2hex(random_bytes(6)));
    // "status = Pending" means a second click changes nothing.
    $st = $pdo->prepare("UPDATE payments SET status = 'Paid', transaction_ref = ?, paid_at = datetime('now') WHERE order_id = ? AND status = 'Pending'");
    $st->execute([$ref, $o['id']]);
    if ($st->rowCount() === 1) { flash_set('success', 'Demo payment successful! Reference: ' . $ref . ' (no money was transferred).'); }
    redirect($view . '&placed=1');
}
page_header('Demo Payment');
?>
<div class="panel center">
    <p class="demo-flag">DEMO PAYMENT - NO ACTUAL MONEY IS TRANSFERRED</p>
    <h3><?= e(PAYMENT_METHODS[$o['method']]) ?></h3>
    <p>Order <?= e($o['order_number']) ?></p>
    <p class="amount"><?= peso($o['total']) ?></p>
    <form method="post" onsubmit="this.querySelector('button').disabled = true;">
        <?= csrf_field() ?>
        <button class="btn" type="submit">Confirm Demo Payment</button>
    </form>
    <p><a class="link" href="<?= e($view) ?>">Pay later</a></p>
</div>
<?php page_footer();
