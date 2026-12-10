<?php
require_once __DIR__ . '/includes/shop.php';
require_admin();
$pdo = must_db();
$orders = $pdo->query('SELECT o.order_number, o.customer_name, o.created_at, o.total, o.order_status, p.method, p.status AS payment_status
                       FROM orders o JOIN payments p ON p.order_id = o.id ORDER BY o.id DESC')->fetchAll();
page_header('Orders Management');
?>
<p class="actions"><a class="link" href="admin.php">&larr; Dashboard</a></p>
<div class="panel table-wrap">
<?php if (!$orders): ?><p>No orders yet.</p><?php else: ?>
    <table>
        <thead><tr><th>Order no.</th><th>Customer</th><th>Date</th><th>Total</th><th>Method</th><th>Payment</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): $no = urlencode($o['order_number']); ?>
            <tr>
                <td><?= e($o['order_number']) ?></td>
                <td><?= e($o['customer_name']) ?></td>
                <td><?= e(date('M j, Y g:i A', strtotime($o['created_at']))) ?></td>
                <td><?= peso($o['total']) ?></td>
                <td><?= e(PAYMENT_METHODS[$o['method']]) ?></td>
                <td><?= badge($o['payment_status']) ?></td>
                <td><?= badge($o['order_status']) ?></td>
                <td class="row-actions">
                    <a class="link" href="admin_order.php?no=<?= e($no) ?>">View</a>
                    <?php if (!in_array($o['order_status'], ['Completed', 'Cancelled'], true)): ?>
                        <?php foreach (['Completed' => 'Complete', 'Cancelled' => 'Cancel'] as $status => $label): ?>
                        <form method="post" action="admin_order.php?no=<?= e($no) ?>" onsubmit="return confirm('<?= $label ?> this order?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_status" value="<?= $status ?>">
                            <input type="hidden" name="back" value="list">
                            <button class="small" type="submit"><?= $label ?></button>
                        </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php page_footer();
