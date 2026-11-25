<?php
/**
 * File:   medicare/ajax/cart.php
 * Role:   Add-to-cart endpoint used by every "Add to Cart" button (js/main.js).
 * POST:   action=add, product_id, quantity
 */
require_once __DIR__ . '/_init.php';

$action    = $_POST['action'] ?? '';
$productId = (int)($_POST['product_id'] ?? 0);
$quantity  = (int)($_POST['quantity'] ?? 1);

if ($action !== 'add' || $productId < 1) {
    json_response(['success' => false, 'message' => 'Invalid request.'], 422);
}

[$ok, $msg] = cart_add($productId, $quantity);
json_response(['success' => $ok, 'message' => $msg, 'cart_count' => cart_count()], $ok ? 200 : 422);
