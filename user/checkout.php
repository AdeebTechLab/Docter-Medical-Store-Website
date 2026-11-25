<?php
/**
 * File:   medicare/user/checkout.php
 * Role:   Cash-on-delivery checkout. Validates the cart and address, creates
 *         the order + items + timeline, reduces stock and
 *         clears the cart inside one database transaction.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$pageTitle = 'Checkout';

$items = cart_items();
if (!$items) {
    flash_set('warning', 'Your cart is empty. Add a product before checking out.');
    header('Location: ' . url('user/cart.php'));
    exit;
}

/* Block checkout while any line is unavailable. */
foreach ($items as $item) {
    $reason = cart_unavailable_reason($item);
    if ($reason !== '') {
        flash_set('warning', $item['product_name'] . ': ' . $reason . '. Please update your cart.');
        header('Location: ' . url('user/cart.php'));
        exit;
    }
}

$subtotal  = 0.0;
foreach ($items as $item) {
    $subtotal += cart_line_total($item);
}
$threshold = (float)setting('free_delivery_threshold', 3000);
$delivery  = $subtotal < $threshold ? (float)setting('delivery_charge', 200) : 0.0;
$grand     = $subtotal + $delivery;

$form = [
    'shipping_name'    => $user['full_name'],
    'shipping_phone'   => $user['phone'] ?? '',
    'shipping_address' => $user['address'] ?? '',
    'shipping_city'    => $user['city'] ?? '',
    'notes'            => '',
];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    }

    foreach ($form as $k => $v) {
        if ($k !== 'notes') {
            $form[$k] = post_str($k);
        }
    }
    $notes = mb_substr(post_str('notes'), 0, 255);
    $form['notes'] = $notes;

    if (mb_strlen($form['shipping_name']) < 2 || mb_strlen($form['shipping_name']) > 100) {
        $errors[] = 'Please enter the recipient name (2–100 characters).';
    }
    if (!preg_match('/^[0-9+\-\s()]{6,20}$/', $form['shipping_phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if (mb_strlen($form['shipping_address']) < 5 || mb_strlen($form['shipping_address']) > 255) {
        $errors[] = 'Please enter a complete delivery address.';
    }
    if (mb_strlen($form['shipping_city']) < 2 || mb_strlen($form['shipping_city']) > 80) {
        $errors[] = 'Please enter your city.';
    }
    if (!$errors) {
        try {
            db()->beginTransaction();

            /* Re-check every line against live stock while holding row locks. */
            $freshItems = [];
            $freshSubtotal = 0.0;
            $stockStmt = db()->prepare('SELECT product_id, product_name, price, discount_price, stock_quantity,
                                               is_active, expiry_date
                                        FROM products WHERE product_id = ? FOR UPDATE');
            foreach ($items as $item) {
                $stockStmt->execute([(int)$item['product_id']]);
                $p = $stockStmt->fetch();
                $qty = (int)$item['cart_quantity'];
                if (!$p) {
                    throw new RuntimeException($item['product_name'] . ' is no longer available.');
                }
                if (!(int)$p['is_active']) {
                    throw new RuntimeException($p['product_name'] . ' has been deactivated. Please remove it from your cart.');
                }
                if (!empty($p['expiry_date']) && $p['expiry_date'] < date('Y-m-d')) {
                    throw new RuntimeException($p['product_name'] . ' has expired. Please remove it from your cart.');
                }
                if ((int)$p['stock_quantity'] < $qty) {
                    throw new RuntimeException('Only ' . (int)$p['stock_quantity'] . ' unit(s) of '
                        . $p['product_name'] . ' remain in stock. Please update your cart.');
                }
                $unit = effective_price($p);
                $p['cart_quantity'] = $qty;
                $p['unit_price'] = $unit;
                $p['line_total'] = $unit * $qty;
                $freshSubtotal += $p['line_total'];
                $freshItems[] = $p;
            }

            $freshDelivery = $freshSubtotal < $threshold ? (float)setting('delivery_charge', 200) : 0.0;
            $freshTotal    = $freshSubtotal + $freshDelivery;

            /* Unique human-friendly order number */
            $orderNumber = '';
            for ($try = 0; $try < 5; $try++) {
                $candidate = 'MC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
                $check = db()->prepare('SELECT order_id FROM orders WHERE order_number = ?');
                $check->execute([$candidate]);
                if (!$check->fetchColumn()) { $orderNumber = $candidate; break; }
            }
            if ($orderNumber === '') {
                throw new RuntimeException('Could not create an order number. Please try again.');
            }

            $insOrder = db()->prepare('INSERT INTO orders
                (order_number, user_id, subtotal, delivery_charge, total_amount, payment_method,
                 payment_status, order_status, shipping_name, shipping_phone, shipping_address, shipping_city, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insOrder->execute([
                $orderNumber, (int)$user['user_id'],
                number_format($freshSubtotal, 2, '.', ''),
                number_format($freshDelivery, 2, '.', ''),
                number_format($freshTotal, 2, '.', ''),
                'COD', 'unpaid', 'pending',
                $form['shipping_name'], $form['shipping_phone'], $form['shipping_address'],
                $form['shipping_city'], $notes !== '' ? $notes : null,
            ]);
            $orderId = (int)db()->lastInsertId();

            $insItem = db()->prepare('INSERT INTO order_items
                (order_id, product_id, product_name, unit_price, quantity, line_total)
                VALUES (?, ?, ?, ?, ?, ?)');
            $updateStock = db()->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE product_id = ?');
            $logStock = db()->prepare('INSERT INTO inventory_logs
                (product_id, change_type, quantity_change, stock_after, reference, note, admin_id)
                VALUES (?, ?, ?, ?, ?, ?, NULL)');

            foreach ($freshItems as $p) {
                $insItem->execute([
                    $orderId, (int)$p['product_id'], $p['product_name'],
                    number_format($p['unit_price'], 2, '.', ''),
                    (int)$p['cart_quantity'], number_format($p['line_total'], 2, '.', ''),
                ]);
                $updateStock->execute([(int)$p['cart_quantity'], (int)$p['product_id']]);
                $after = (int)$p['stock_quantity'] - (int)$p['cart_quantity'];
                $logStock->execute([
                    (int)$p['product_id'], 'sale', -(int)$p['cart_quantity'], $after,
                    $orderNumber, 'Customer order placed', 
                ]);
            }

            db()->prepare('INSERT INTO order_status_history (order_id, status, note, changed_by)
                           VALUES (?, ?, ?, NULL)')
                ->execute([$orderId, 'pending', 'Order placed by customer']);

            db()->prepare('DELETE FROM cart WHERE user_id = ?')->execute([(int)$user['user_id']]);

            db()->commit();

            flash_set('success', 'Your order ' . $orderNumber . ' has been placed successfully. We will contact you to confirm it.');
            header('Location: ' . url('user/order-details.php?id=' . $orderId . '&placed=1'));
            exit;
        } catch (RuntimeException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $errors[] = 'Your order could not be placed. Please try again.';
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Checkout</h1>
        <div class="crumbs"><a href="<?= e(url('user/cart.php')) ?>">Cart</a> / Checkout</div>
    </div>
</section>

<div class="container pb-5">
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1"><i class="fa-solid fa-circle-exclamation me-1"></i>Please check the following:</div>
            <ul class="mb-0 ps-3">
                <?php foreach (array_unique($errors) as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('user/checkout.php')) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="checkout-card">
                    <h2><i class="fa-solid fa-location-dot"></i> Delivery Details</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mc-field">
                                <label for="shipping_name">Recipient name <span class="req">*</span></label>
                                <input type="text" id="shipping_name" name="shipping_name" maxlength="100"
                                       value="<?= e($form['shipping_name']) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field">
                                <label for="shipping_phone">Phone number <span class="req">*</span></label>
                                <input type="text" id="shipping_phone" name="shipping_phone" maxlength="20"
                                       value="<?= e($form['shipping_phone']) ?>" required placeholder="03xx xxxxxxx">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="mc-field">
                                <label for="shipping_address">Complete address <span class="req">*</span></label>
                                <textarea id="shipping_address" name="shipping_address" rows="2" maxlength="255" required
                                          placeholder="House / street / area"><?= e($form['shipping_address']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field">
                                <label for="shipping_city">City <span class="req">*</span></label>
                                <input type="text" id="shipping_city" name="shipping_city" maxlength="80"
                                       value="<?= e($form['shipping_city']) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field">
                                <label for="notes">Order notes (optional)</label>
                                <input type="text" id="notes" name="notes" maxlength="255" value="<?= e($form['notes']) ?>"
                                       placeholder="Delivery instructions, landmark...">
                            </div>
                        </div>
                    </div>

                    <h2 class="mt-4"><i class="fa-solid fa-money-bill-wave"></i> Payment Method</h2>
                    <div class="payment-option active">
                        <span class="pay-icon"><i class="fa-solid fa-truck"></i></span>
                        <div>
                            <strong>Cash on Delivery</strong>
                            <p>Pay the courier when your order arrives. No online payment needed.</p>
                        </div>
                        <i class="fa-solid fa-circle-check ms-auto text-success"></i>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="cart-summary">
                    <h3>Your Order</h3>
                    <div class="checkout-items">
                        <?php foreach ($items as $item): ?>
                            <div class="checkout-item">
                                <img src="<?= e(product_image($item['main_image'])) ?>" alt="">
                                <div>
                                    <span class="ci-name"><?= e($item['product_name']) ?></span>
                                    <span class="ci-qty"><?= (int)$item['cart_quantity'] ?> &times; <?= e(money(effective_price($item))) ?></span>
                                </div>
                                <span class="ci-total"><?= e(money(cart_line_total($item))) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="sum-row"><span>Subtotal</span><strong><?= e(money($subtotal)) ?></strong></div>
                    <div class="sum-row"><span>Delivery</span><strong><?= $delivery > 0 ? e(money($delivery)) : '<span class="text-success">Free</span>' ?></strong></div>
                    <div class="sum-total"><span>Total</span><strong><?= e(money($grand)) ?></strong></div>
                    <button type="submit" class="btn-teal w-100 justify-content-center mt-2">
                        <i class="fa-solid fa-bag-shopping"></i> Place Order
                    </button>
                    <p class="sum-note">By placing this order you agree to our <a href="<?= e(url('info.php?page=terms')) ?>">Terms</a>.</p>
                    <a href="<?= e(url('user/cart.php')) ?>" class="sum-edit"><i class="fa-solid fa-pen"></i> Edit cart</a>
                </div>
            </div>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
