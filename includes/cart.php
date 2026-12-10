<?php
/**
 * Server-side cart operation validation with authentication enforcement.
 *
 * Key design: localStorage cart remains the client-side storage mechanism,
 * but ALL cart modifications must pass through server-side PHP endpoints that
 * validate authentication FIRST. The server is the authoritative source.
 *
 * - Guest users: server returns 401/unauth → frontend shows login dialog
 * - Authenticated users: server validates session, allows the operation
 * - Prices/product data always come from the server database, never from localStorage
 *
 * @package JMK_FR
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
session_start_secure();

/** HTTP header helper for JSON/API responses */
function cart_header_json(): void
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, must-revalidate');
    header('Pragma: no-cache');
}

/**
 * Check if the user is authenticated for cart operations.
 *
 * @return array|false User array if authenticated, false otherwise
 */
function cart_current_user(): mixed
{
    $u = current_user();
    return $u ? $u : false;
}

/**
 * Determine if request is an AJAX request.
 *
 * @return bool True if XHR request
 */
function cart_is_ajax(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Return HTTP 401 unauthenticated response.
 *
 * For AJAX requests: JSON error, 401 status.
 * For form/normal requests: redirect to login page.
 *
 * @param string $message User-friendly message
 * @param string $next Redirect target after login
 * @return void
 */
function cart_unauth_response(string $message, string $next = 'login.php'): never
{
    $is_ajax = cart_is_ajax();

    if ($is_ajax) {
        http_response_code(401);
        cart_header_json();
        echo json_encode([
            'error' => $message,
            'requires_login' => true,
        ]);
    } else {
        cart_header_form();
        $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
        flash_set('error', $message);
        // Validate redirect destination to prevent open redirects
        $allowed = ['cart.php', 'login.php', 'product.php', 'index.php', 'checkout.php'];
        $next = in_array(rawurldecode($next), $allowed, true) ? $next : 'cart.php';
        redirect('login.php?next=' . urlencode($self) . '&cart_redirect=' . urlencode($next));
    }
    exit; // should never reach, but just in case
}

/**
 * Validate that a product ID exists in the known product menu.
 *
 * This is the authoritative source for product data - never trust localStorage prices.
 *
 * @param string $product_id The product ID (e.g., 'c1', 'd2', 's3')
 * @return bool True if valid product ID
 */
function cart_validate_product_id(string $product_id): bool
{
    require_once __DIR__ . '/products.php';
    return isset(PRODUCTS[$product_id]);
}

/**
 * Add a product to the cart for an authenticated user.
 *
 * Server-side validation:
 *   1. User must be authenticated
 *   2. Product ID must exist in the menu
 *   3. Quantity must be valid (1-50)
 *
 * @param string $product_id The product ID
 * @param int $qty Quantity to add (default 1)
 * @return string JSON response
 */
function cart_add_item(string $product_id = '', int $qty = 1): never
{
    // Step 1: Authentication check
    $u = cart_current_user();
    if (!$u) {
        cart_unauth_response(
            'Please log in to your account before adding items to your cart.',
            $_POST['cart_redirect'] ?? 'cart.php'
        );
    }

    // Step 2: Validate product ID (authoritative source)
    if (!cart_validate_product_id($product_id)) {
        http_response_code(400);
        cart_header_json();
        echo json_encode(['error' => 'Invalid product ID.']);
        exit;
    }

    // Step 3: Validate quantity
    if ($qty < 1 || $qty > 50) {
        http_response_code(400);
        cart_header_json();
        echo json_encode(['error' => 'Invalid quantity. Must be between 1 and 50.']);
        exit;
    }

    $pdo = db();

    // Ensure cart_items table exists
    $pdo->prepare('CREATE IF NOT EXISTS TABLE cart_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        product_code VARCHAR(10) NOT NULL,
        quantity INTEGER NOT NULL DEFAULT 1,
        UNIQUE(user_id, product_code)
    )')->execute();

    // Use UPSERT: if item exists for this user, increment qty; otherwise insert new
    $pdo->prepare('INSERT INTO cart_items (user_id, product_code, quantity)
        VALUES (?, ?, ?)
        ON CONFLICT(user_id, product_code) DO UPDATE SET quantity = quantity + ?')
        ->execute([$u['id'], $product_id, $qty, $qty]);

    // Return updated cart count
    $count_st = $pdo->prepare('SELECT SUM(quantity) FROM cart_items WHERE user_id = ?');
    $count_st->execute([$u['id']]);
    $count = (int)($count_st->fetchColumn() ?? 0);

    http_response_code(200);
    cart_header_json();
    echo json_encode([
        'ok' => true,
        'action' => 'added',
        'product_id' => $product_id,
        'qty_added' => $qty,
        'cart_count' => $count,
        'name' => PRODUCTS[$product_id]['name'],
        'price' => PRODUCTS[$product_id]['price'],
    ]);
    exit;
}

/**
 * Update cart item quantity for an authenticated user.
 *
 * Server-side validation:
 *   1. User must be authenticated
 *   2. Product ID must exist in the menu
 *   3. New quantity must be valid (0 means remove, 1-50 means update)
 *
 * @param string $product_id The product ID
 * @param int $qty New quantity (0 = remove, 1-50 = update quantity)
 * @return string JSON response
 */
function cart_update_qty(string $product_id = '', int $qty = 1): never
{
    // Step 1: Authentication check
    $u = cart_current_user();
    if (!$u) {
        cart_unauth_response(
            'Please log in to your account before adding items to your cart.',
            $_POST['cart_redirect'] ?? 'cart.php'
        );
    }

    // Step 2: Validate product ID
    if (!cart_validate_product_id($product_id)) {
        http_response_code(400);
        cart_header_json();
        echo json_encode(['error' => 'Invalid product ID.']);
        exit;
    }

    // Step 3: Validate quantity
    // qty = 0 means remove the item; qty = 1-50 means update quantity
    if ($qty < 0 || $qty > 50) {
        http_response_code(400);
        cart_header_json();
        echo json_encode(['error' => 'Invalid quantity. Must be between 0 and 50.']);
        exit;
    }

    $pdo = db();

    if ($qty > 0) {
        // Update quantity
        $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_code = ?')
            ->execute([$qty, $u['id'], $product_id]);
    } else {
        // Remove item (qty 0 or negative triggers deletion)
        $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_code = ?')
            ->execute([$u['id'], $product_id]);
    }

    // Return updated cart count
    $count_st = $pdo->prepare('SELECT SUM(quantity) FROM cart_items WHERE user_id = ?');
    $count_st->execute([$u['id']]);
    $count = (int)($count_st->fetchColumn() ?? 0);

    http_response_code(200);
    cart_header_json();
    echo json_encode([
        'ok' => true,
        'action' => $qty > 0 ? 'updated' : 'removed',
        'product_id' => $product_id,
        'qty' => max(0, $qty),
        'cart_count' => $count,
        'name' => PRODUCTS[$product_id]['name'],
    ]);
    exit;
}

/**
 * Remove item from cart for an authenticated user.
 *
 * Server-side validation:
 *   1. User must be authenticated
 *   2. Product ID must exist in the menu (authorization check)
 *
 * @param string $product_id The product ID to remove
 * @return string JSON response
 */
function cart_remove_item(string $product_id = ''): never
{
    // Step 1: Authentication check
    $u = cart_current_user();
    if (!$u) {
        cart_unauth_response(
            'Please log in to your account before adding items to your cart.',
            $_POST['cart_redirect'] ?? 'cart.php'
        );
    }

    // Step 2: Validate product ID (authorization - user can only modify their own cart items)
    if (!cart_validate_product_id($product_id)) {
        http_response_code(400);
        cart_header_json();
        echo json_encode(['error' => 'Invalid product ID.']);
        exit;
    }

    $pdo = db();
    $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_code = ?')
        ->execute([$u['id'], $product_id]);

    // Return updated cart count
    $count_st = $pdo->prepare('SELECT SUM(quantity) FROM cart_items WHERE user_id = ?');
    $count_st->execute([$u['id']]);
    $count = (int)($count_st->fetchColumn() ?? 0);

    http_response_code(200);
    cart_header_json();
    echo json_encode([
        'ok' => true,
        'action' => 'removed',
        'product_id' => $product_id,
        'cart_count' => $count,
    ]);
    exit;
}

/**
 * Get the current user's cart items from the server.
 *
 * @return string JSON response with cart items
 */
function cart_get_items(): never
{
    // Step 1: Authentication check
    $u = cart_current_user();
    if (!$u) {
        http_response_code(401);
        cart_header_json();
        echo json_encode([
            'ok' => false,
            'error' => 'Authentication required. Please log in to access cart.',
            'requires_login' => true,
        ]);
        exit;
    }

    $pdo = db();
    $st = $pdo->prepare('SELECT ci.product_code, ci.quantity, p.name, p.price, p.image
                         FROM cart_items ci
                         JOIN products p ON ci.product_code = p.id
                         WHERE ci.user_id = ?');
    $st->execute([$u['id']]);
    $items = [];
    while ($row = $st->fetch()) {
        $items[] = [
            'id' => $row['product_code'],
            'name' => $row['name'],
            'price' => $row['price'],
            'image' => $row['image'],
            'qty' => (int)$row['quantity'],
        ];
    }

    http_response_code(200);
    cart_header_json();
    echo json_encode([
        'ok' => true,
        'items' => $items,
        'cart_count' => array_sum(array_column($items, 'qty')),
    ]);
    exit;
}

/**
 * Clear the user's cart.
 *
 * Requires authentication. Clears cart items for the authenticated user only.
 *
 * @return string JSON response
 */
function cart_clear(): never
{
    // Step 1: Authentication check
    $u = cart_current_user();
    if (!$u) {
        http_response_code(401);
        cart_header_json();
        echo json_encode([
            'ok' => false,
            'error' => 'Authentication required. Please log in to access cart.',
            'requires_login' => true,
        ]);
        exit;
    }

    $pdo = db();
    $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?')
        ->execute([$u['id']]);

    http_response_code(200);
    cart_header_json();
    echo json_encode([
        'ok' => true,
        'cart_count' => 0,
    ]);
    exit;
}