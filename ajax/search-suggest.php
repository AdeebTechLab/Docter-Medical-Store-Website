<?php
/**
 * File:   medicare/ajax/search-suggest.php
 * Role:   Live medicine suggestions under the header search bar (GET ?q=...).
 */
require_once __DIR__ . '/../includes/init.php';

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) json_response(['results' => []]);

// escape LIKE wildcards typed by the user
$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';

$stmt = db()->prepare('SELECT product_name, pack_size, slug, price, discount_price, main_image
                       FROM products
                       WHERE is_active = 1 AND (product_name LIKE ? OR manufacturer LIKE ?)
                       ORDER BY product_name LIMIT 6');
$stmt->execute([$like, $like]);

$results = [];
foreach ($stmt->fetchAll() as $p) {
    $results[] = [
        'name'  => $p['product_name'],
        'pack'  => $p['pack_size'],
        'price' => money(effective_price($p)),
        'image' => product_image($p['main_image']),
        'url'   => url('product-details.php?slug=' . urlencode($p['slug'])),
    ];
}
json_response(['results' => $results]);
