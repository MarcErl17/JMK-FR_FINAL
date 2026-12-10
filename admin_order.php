<?php
require_once __DIR__ . '/includes/shop.php';
require_admin();
$pdo = must_db();
$number = is_string($_GET['no'] ?? null) ? $_GET['no'] : '';
$o = find_order($pdo, $number);
if (!$o) { flash_set('error', 'Order not found.'); redirect('admin_orders.php'); }
$self = 'admin_order.php?no=' . urlencode($o['order_number']);

// "Out for Delivery" only for deliveries, "Ready for Pickup" only for pickups.
$allowed = array_values(array_diff(ORDER_STATUSES, [$o['fulfillment'] === 'Delivery' ? 'Ready for Pickup' : 'Out for Delivery']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order = $_POST['order_status'] ?? $o['order_status'];
    $pay   = $_POST['payment_status'] ?? $o['payment_status'];
    if (!csrf_verify()) {
        flash_set('error', 'Your session expired. Please try again.');
    } elseif (!in_array($order, $allowed, true) || !in_array($pay, PAYMENT_STATUSES, true)) {
        flash_set('error', 'That status is not valid for this order.');
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ?')->execute([$order, $o['id']]);
            if ($pay !== $o['payment_status']) {
                $pdo->prepare('UPDATE payments SET status = ?, paid_at = ' . ($pay === 'Paid' ? "datetime('now')" : 'NULL') . ' WHERE order_id = ?')
                    ->execute([$pay, $o['id']]);
            }
            $pdo->commit();
            flash_set('success', 'Order ' . $o['order_number'] . ' updated.');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('[JMK FR] admin update: ' . $e->getMessage());
            flash_set('error', 'The order could not be updated.');
        }
    }
    redirect(($_POST['back'] ?? '') === 'list' ? 'admin_orders.php' : $self);
}

page_header('Manage Order');
?>
<p class="actions"><a class="link" href="admin_orders.php">&larr; All orders</a></p>
<?php order_summary($pdo, $o); ?>
<form class="panel" method="post" action="<?= e($self) ?>">
    <?= csrf_field() ?>
    <label>Order status
        <select name="order_status">
            <?php foreach ($allowed as $s): ?><option <?= $s === $o['order_status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Payment status
        <select name="payment_status">
            <?php foreach (PAYMENT_STATUSES as $s): ?><option <?= $s === $o['payment_status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
    </label>
    <button class="btn" type="submit">Save Changes</button>
</form>
<?php page_footer();
