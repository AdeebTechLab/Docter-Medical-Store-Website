<?php
/**
 * File:   medicare/ajax/wishlist.php
 * Role:   Heart-icon toggle. Guests are told to log in first.
 * POST:   product_id
 */
require_once __DIR__ . '/_init.php';

if (!is_logged_in()) {
    json_response([
        'success'        => false,
        'login_required' => true,
        'message'        => 'Please log in to use your wishlist.',
        'redirect'       => url('user/login.php'),
    ], 401);
}

$productId = (int)($_POST['product_id'] ?? 0);
if ($productId < 1) json_response(['success' => false, 'message' => 'Invalid product.'], 422);

[$ok, $added, $msg] = wishlist_toggle($productId);
json_response(['success' => $ok, 'added' => $added, 'message' => $msg, 'wishlist_count' => wishlist_count()], $ok ? 200 : 422);
