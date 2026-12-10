<?php
/**
 * AJAX handler for cart operations.
 * Receives POST requests with 'action' and relevant data,
 * routes to the appropriate cart function.
 */

require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/products.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, must-revalidate');

// Ensure CSRF token is valid for state-changing requests
if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'DELETE'])) {
    // Check for CSRF token - for AJAX requests we accept via X-CSRF-Token header
    $csrf_ok = false;
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $csrf_ok = hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN']);
    }
    // If no header, also check form field for backwards compat
    if (!$csrf_ok && !empty($_POST['csrf'] ?? '')) {
        $csrf_ok = hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']);
    }

    if (!$csrf_ok) {
        http_response_code(403);
        echo json_encode(['error' => 'CSRF token mismatch.']);
        exit;
    }
}

$action = $_POST['action'] ?? '';

try {
    switch ($action) {
        case 'add':
            $product_id = $_POST['product_id'] ?? '';
            $qty = ($_POST['qty'] ?? 1);
            // Cast qty to int, default 1 if invalid
            $qty = is_numeric($qty) && $qty > 0 ? (int)$qty : 1;
            cart_add($product_id, $qty);
            break;

        case 'update_qty':
            $product_id = $_POST['product_id'] ?? '';
            $qty = ($_POST['qty'] ?? 1);
            $qty = is_numeric($qty) && $qty >= 0 && $qty <= 50 ? (int)$qty : 1;
            cart_update_qty($product_id, $qty);
            break;

        case 'remove':
            $product_id = $_POST['product_id'] ?? '';
            cart_remove($product_id);
            break;

        case 'get':
            cart_get();
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
            break;
    }
} catch (Throwable $t) {
    error_log('JMK cart AJAX error: ' . $t->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error. Please try again.']);
}