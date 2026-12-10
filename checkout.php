<?php
require_once __DIR__ . '/includes/shop.php';
$u = require_login();
$pdo = must_db();

$errors = [];
$f = ['name' => $u['full_name'], 'contact' => '', 'address' => '', 'notes' => '', 'fulfillment' => 'Delivery', 'method' => 'cod'];
$token = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $_) {
        $v = $_POST[$k] ?? '';
        $f[$k] = is_string($v) ? trim($v) : '';
    }
    $posted = $_POST['checkout_token'] ?? '';
    if (is_string($posted) && preg_match('/^[a-f0-9]{32}$/', $posted)) { $token = $posted; }

    if (!csrf_verify()) { $errors[] = 'Your session expired. Please try again.'; }

    // Already saved? (double click, refresh or Back button)
    $dup = $pdo->prepare('SELECT order_number FROM orders WHERE checkout_token = ? AND user_id = ?');
    $dup->execute([$token, $u['id']]);
    if (!$errors && ($existing = $dup->fetchColumn())) { redirect('order.php?no=' . urlencode($existing)); }

    if (mb_strlen($f['name']) < 2 || mb_strlen($f['name']) > 100) { $errors[] = 'Please enter your name (2-100 characters).'; }
    if (!preg_match('/^(09\d{9}|\+639\d{9})$/', $f['contact'])) { $errors[] = 'Enter a mobile number like 09123456789 or +639123456789.'; }
    if (!in_array($f['fulfillment'], ['Delivery', 'Store Pickup'], true)) { $errors[] = 'Choose Delivery or Store Pickup.'; }
    if ($f['fulfillment'] === 'Store Pickup') { $f['address'] = ''; }
    elseif (mb_strlen($f['address']) < 5 || mb_strlen($f['address']) > 255) { $errors[] = 'Please enter your delivery address.'; }
    if (mb_strlen($f['notes']) > 500) { $errors[] = 'Order instructions must be 500 characters or fewer.'; }
    if (!isset(PAYMENT_METHODS[$f['method']])) { $errors[] = 'Choose a payment method.'; }
    if (($f['method'] === 'cod' && $f['fulfillment'] !== 'Delivery') || ($f['method'] === 'pickup' && $f['fulfillment'] !== 'Store Pickup')) {
        $errors[] = 'That cash option does not match Delivery / Store Pickup.';
    }

    // Rebuild the cart from the server menu. Only product ids and quantities are trusted, after checks.
    $items = [];
    $cents = 0;
    $cart = json_decode((string)($_POST['cart'] ?? ''), true);
    foreach (is_array($cart) ? $cart : [] as $line) {
        $id  = is_array($line) && is_string($line['id'] ?? null) ? $line['id'] : '';
        $qty = is_array($line) ? ($line['qty'] ?? null) : null;
        if (!isset(PRODUCTS[$id]) || isset($items[$id]) || !is_int($qty) || $qty < 1 || $qty > MAX_QTY) {
            $errors[] = 'Your cart has an invalid item or quantity. Please review it.';
            break;
        }
        $items[$id] = $qty;
        $cents += (int)round(PRODUCTS[$id]['price'] * 100) * $qty;
    }
    if (!$items) { $errors[] = 'Your cart is empty.'; }

    if (!$errors) {
        $number = 'JMK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO orders (order_number, user_id, checkout_token, customer_name, contact_number, fulfillment, address, notes, total)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$number, $u['id'], $token, $f['name'], $f['contact'], $f['fulfillment'], $f['address'], $f['notes'], number_format($cents / 100, 2, '.', '')]);
            $orderId = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO order_items (order_id, product_code, product_name, unit_price, quantity) VALUES (?, ?, ?, ?, ?)');
            foreach ($items as $id => $qty) {
                $ins->execute([$orderId, $id, PRODUCTS[$id]['name'], PRODUCTS[$id]['price'], $qty]);
            }
            $demo = in_array($f['method'], ['gcash', 'card'], true);
            $pdo->prepare('INSERT INTO payments (order_id, method, status) VALUES (?, ?, ?)')
                ->execute([$orderId, $f['method'], $demo ? 'Pending' : 'Unpaid']);
            $pdo->commit();
            $_SESSION['clear_cart'] = true;
            redirect(($demo ? 'payment.php?no=' : 'order.php?placed=1&no=') . urlencode($number));
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $dup->execute([$token, $u['id']]);
            if ($existing = $dup->fetchColumn()) { redirect('order.php?no=' . urlencode($existing)); }
            error_log('[JMK FR] checkout: ' . $e->getMessage());
            $errors[] = 'Your order could not be saved. Please try again.';
        }
    }
}

page_header('Checkout');
?>
<?php foreach ($errors as $msg): ?><div class="alert alert-error" role="alert"><?= e($msg) ?></div><?php endforeach; ?>
<div id="empty" class="panel" hidden><p>Your cart is empty. <a class="link" href="product.php">Browse products</a></p></div>
<form method="post" action="checkout.php" id="checkout">
    <?= csrf_field() ?>
    <input type="hidden" name="checkout_token" value="<?= e($token) ?>">
    <input type="hidden" name="cart" id="cart-data">

    <div class="panel table-wrap">
        <h3>Your items</h3>
        <table>
            <thead><tr><th>Product</th><th>Price</th><th>Quantity</th><th>Subtotal</th><th></th></tr></thead>
            <tbody id="items"></tbody>
            <tfoot>
                <tr><td colspan="3">Subtotal</td><td id="subtotal" colspan="2"></td></tr>
                <tr><th colspan="3">Total</th><th id="total" colspan="2"></th></tr>
            </tfoot>
        </table>
    </div>

    <div class="panel">
        <h3>Your details</h3>
        <label>Name <input name="name" required maxlength="100" value="<?= e($f['name']) ?>"></label>
        <label>Contact number <input name="contact" type="tel" required placeholder="09123456789" value="<?= e($f['contact']) ?>"></label>
        <fieldset><legend>How will you get your order?</legend>
            <?php foreach (['Delivery', 'Store Pickup'] as $o): ?>
                <label class="choice"><input type="radio" name="fulfillment" value="<?= $o ?>" <?= $f['fulfillment'] === $o ? 'checked' : '' ?>> <?= $o ?></label>
            <?php endforeach; ?>
        </fieldset>
        <label id="address-field">Delivery address <input name="address" maxlength="255" value="<?= e($f['address']) ?>"></label>
        <label>Order instructions (optional) <textarea name="notes" maxlength="500" rows="3"><?= e($f['notes']) ?></textarea></label>
    </div>

    <div class="panel">
        <h3>Payment method</h3>
        <?php foreach (PAYMENT_METHODS as $key => $label): ?>
            <label class="choice" data-method="<?= $key ?>"><input type="radio" name="method" value="<?= $key ?>" <?= $f['method'] === $key ? 'checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
        <p class="note">DEMO PAYMENT options are for testing only. No money is transferred and no account or card details are asked for.</p>
        <button class="btn btn-block" type="submit" id="place">Place Order</button>
    </div>
</form>
<script>
(function () {
    var MENU = <?= json_encode(PRODUCTS, JSON_HEX_TAG | JSON_HEX_AMP) ?>, MAX = <?= MAX_QTY ?>;
    var form = document.getElementById('checkout'), body = document.getElementById('items');

    function cart() { return Cart.get().filter(function (i) { return Object.prototype.hasOwnProperty.call(MENU, i.id); }); }
    function cell(tr, content) {
        var td = document.createElement('td');
        if (typeof content === 'string') { td.textContent = content; } else { td.appendChild(content); }
        tr.appendChild(td);
    }
    function button(text, label, fn) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'small'; b.textContent = text;
        b.setAttribute('aria-label', label);
        b.onclick = function () { fn(); render(); };
        return b;
    }
    function render() {
        var list = cart(), total = 0;
        body.textContent = '';
        list.forEach(function (i) {
            var p = MENU[i.id], tr = document.createElement('tr'), q = document.createElement('span');
            q.className = 'qty';
            q.appendChild(button('−', 'Decrease quantity of ' + p.name, function () { Cart.changeQty(i.id, -1); }));
            q.appendChild(document.createTextNode(String(i.qty)));
            q.appendChild(button('+', 'Increase quantity of ' + p.name, function () { if (i.qty < MAX) { Cart.changeQty(i.id, 1); } }));
            total += p.price * i.qty;
            cell(tr, p.name); cell(tr, Cart.formatPeso(p.price)); cell(tr, q); cell(tr, Cart.formatPeso(p.price * i.qty));
            cell(tr, button('Remove', 'Remove ' + p.name, function () { Cart.remove(i.id); }));
            body.appendChild(tr);
        });
        document.getElementById('subtotal').textContent = Cart.formatPeso(total);
        document.getElementById('total').textContent = Cart.formatPeso(total);
        document.getElementById('empty').hidden = list.length > 0;
        form.hidden = list.length === 0;
    }
    function sync() {
        var pickup = form.elements.fulfillment.value === 'Store Pickup';
        document.getElementById('address-field').hidden = pickup;
        form.elements.address.required = !pickup;
        var hide = pickup ? 'cod' : 'pickup';
        form.querySelectorAll('[data-method]').forEach(function (l) { l.hidden = l.dataset.method === hide; });
        if (form.elements.method.value === hide) { form.elements.method.value = pickup ? 'pickup' : 'cod'; }
    }
    form.querySelectorAll('[name="fulfillment"]').forEach(function (r) { r.addEventListener('change', sync); });
    form.addEventListener('submit', function () {
        document.getElementById('cart-data').value = JSON.stringify(cart().map(function (i) { return { id: i.id, qty: i.qty }; }));
        var b = document.getElementById('place');
        b.disabled = true; b.textContent = 'Placing order...';
    });
    window.addEventListener('pageshow', function () {
        var b = document.getElementById('place');
        b.disabled = false; b.textContent = 'Place Order';
        render(); sync();
    });
    render(); sync();
})();
</script>
<?php page_footer();
