<?php
require_once __DIR__ . '/includes/shop.php';
require_admin();
$pdo = must_db();
$s = $pdo->query("SELECT COUNT(*) AS total,
        COALESCE(SUM(o.order_status = 'Pending'), 0)   AS pending,
        COALESCE(SUM(o.order_status = 'Completed'), 0) AS completed,
        COALESCE(SUM(CASE WHEN p.status = 'Paid' AND o.order_status <> 'Cancelled' THEN o.total ELSE 0 END), 0) AS sales
    FROM orders o JOIN payments p ON p.order_id = o.id")->fetch();
page_header('Admin Dashboard');
?>
<div class="stats">
    <div class="panel"><span>Total Orders</span><strong><?= (int)$s['total'] ?></strong></div>
    <div class="panel"><span>Pending Orders</span><strong><?= (int)$s['pending'] ?></strong></div>
    <div class="panel"><span>Completed Orders</span><strong><?= (int)$s['completed'] ?></strong></div>
    <div class="panel"><span>Total Sales</span><strong><?= peso($s['sales']) ?></strong></div>
</div>
<p class="note">Total Sales counts paid orders that are not cancelled (demo payments included).</p>
<p class="actions"><a class="btn" href="admin_orders.php">Manage Orders</a></p>
<?php page_footer();
