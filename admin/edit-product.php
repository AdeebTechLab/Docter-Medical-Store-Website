<?php
/**
 * File:   medicare/admin/edit-product.php
 * Role:   Thin wrapper for the shared product form in edit mode.
 */
$productId = (int)($_GET['id'] ?? 0);
if ($productId < 1) {
    require_once __DIR__ . '/includes/auth.php';
    admin_flash('danger', 'No product was selected.');
    admin_redirect('products.php');
}
require __DIR__ . '/includes/product-form.php';
