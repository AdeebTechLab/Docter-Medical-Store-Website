<?php
/**
 * File:   medicare/user/order-details.php
 * Role:   One customer order: items, totals, shipping, timeline
 *         status and customer cancellation (stock is returned automatically).
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$orderId = (int)get_str('id');
if ($orderId < 1) {
    header('Location: ' . url('user/orders.php'));
    exit;
}

/* --------------------------------------------------------- cancel request */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('danger', 'Security token expired. Please try again.');
        header('Location: ' . url('user/order-details.php?id=' . $orderId));
        exit;
    }
    if (post_str('action') === 'cancel') {
        $reason = mb_substr(post_str('reason'), 0, 255);
        try {
            db()->beginTransaction();
            $st = db()->prepare('SELECT order_status, order_number FROM orders WHERE order_id = ? AND user_id = ? FOR UPDATE');
            $st->execute([$orderId, (int)$user['user_id']]);
            $orderRow = $st->fetch();
            if (!$orderRow) {
                throw new RuntimeException('Order not found.');
            }
            if (!in_array($orderRow['order_status'], ['pending', 'confirmed'], true)) {
                throw new RuntimeException('This order can no longer be cancelled. Please contact support.');
            }

            $items = db()->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
            $items->execute([$orderId]);
            $log = db()->prepare('INSERT INTO inventory_logs
                (product_id, change_type, quantity_change, stock_after, reference, note, admin_id)
                VALUES (?, ?, ?, ?, ?, ?, NULL)');
            foreach ($items->fetchAll() as $item) {
                db()->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE product_id = ?')
                    ->execute([(int)$item['quantity'], (int)$item['product_id']]);
                $after = db()->prepare('SELECT stock_quantity FROM products WHERE product_id = ?');
                $after->execute([(int)$item['product_id']]);
                $log->execute([(int)$item['product_id'], 'return', (int)$item['quantity'],
                    (int)$after->fetchColumn(), $orderRow['order_number'], 'Customer cancelled order']);
            }

            db()->prepare("UPDATE orders SET order_status = 'cancelled', cancel_reason = ? WHERE order_id = ?")
                ->execute([$reason !== '' ? $reason : null, $orderId]);
            db()->prepare('INSERT INTO order_status_history (order_id, status, note, changed_by)
                           VALUES (?, ?, ?, NULL)')
                ->execute([$orderId, 'cancelled', $reason !== '' ? 'Customer cancelled: ' . $reason : 'Cancelled by customer']);
            db()->commit();

            flash_set('success', 'Your order has been cancelled and the items were returned to stock.');
        } catch (RuntimeException $e) {
            if (db()->inTransaction()) db()->rollBack();
            flash_set('warning', $e->getMessage());
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            flash_set('danger', 'The order could not be cancelled. Please try again.');
        }
        header('Location: ' . url('user/order-details.php?id=' . $orderId));
        exit;
    }
}

/* ------------------------------------------------------------------- load */
$st = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND user_id = ? LIMIT 1');
$st->execute([$orderId, (int)$user['user_id']]);
$order = $st->fetch();
if (!$order) {
    flash_set('danger', 'Order not found.');
    header('Location: ' . url('user/orders.php'));
    exit;
}

$itemsStmt = db()->prepare('SELECT oi.*, p.slug, p.main_image FROM order_items oi
                            LEFT JOIN products p ON p.product_id = oi.product_id
                            WHERE oi.order_id = ? ORDER BY oi.item_id');
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

$histStmt = db()->prepare('SELECT status, note, created_at FROM order_status_history
                           WHERE order_id = ? ORDER BY history_id');
$histStmt->execute([$orderId]);
$history = $histStmt->fetchAll();

$justPlaced = get_str('placed') === '1';
$statuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
$currentIndex = array_search($order['order_status'], $statuses, true);

$pageTitle = 'Order ' . $order['order_number'];
require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Order Details</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / <a href="<?= e(url('user/orders.php')) ?>">My Orders</a> / <?= e($order['order_number']) ?></div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>

    <?php if ($justPlaced): ?>
        <div class="order-success">
            <span class="os-icon"><i class="fa-solid fa-circle-check"></i></span>
            <div>
                <h2>Thank you! Your order is confirmed.</h2>
                <p>Order <strong><?= e($order['order_number']) ?></strong> was placed successfully. Our team will call you shortly to confirm delivery.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="<?= e(url('user/orders.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-arrow-left"></i> My Orders</a>
        <div class="d-flex align-items-center gap-2">
            <span class="status-pill <?= e(order_status_class($order['order_status'])) ?>">
                <i class="fa-solid fa-circle"></i> <?= e(order_status_label($order['order_status'])) ?>
            </span>
            <span class="status-pill <?= $order['payment_status'] === 'paid' ? 'status-delivered' : 'status-pending' ?>">
                <?= e(ucfirst($order['payment_status'])) ?>
            </span>
        </div>
    </div>

    <?php if ($order['order_status'] !== 'cancelled'): ?>
        <div class="tracker">
            <?php foreach ($statuses as $i => $s): ?>
                <div class="tracker-step <?= $currentIndex !== false && $i <= $currentIndex ? 'done' : '' ?> <?= $currentIndex === $i ? 'current' : '' ?>">
                    <span class="ts-dot"><i class="fa-solid <?= $i === 0 ? 'fa-receipt' : ($i === 1 ? 'fa-circle-check' : ($i === 2 ? 'fa-box-open' : ($i === 3 ? 'fa-truck-fast' : 'fa-house-circle-check'))) ?>"></i></span>
                    <span class="ts-label"><?= e(ucfirst($s)) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="cart-card mb-3">
                <div class="cart-card-head"><h2>Items <span><?= count($items) ?></span></h2></div>
                <?php foreach ($items as $item): ?>
                    <div class="cart-item">
                        <span class="cart-thumb">
                            <img src="<?= e(product_image($item['main_image'] ?? null)) ?>" alt="">
                        </span>
                        <div class="cart-info">
                            <?php if (!empty($item['slug'])): ?>
                                <a class="cart-name" href="<?= e(url('product-details.php?slug=' . urlencode($item['slug']))) ?>"><?= e($item['product_name']) ?></a>
                            <?php else: ?>
                                <span class="cart-name"><?= e($item['product_name']) ?></span>
                            <?php endif; ?>
                            <span class="cart-meta"><?= (int)$item['quantity'] ?> &times; <?= e(money($item['unit_price'])) ?></span>
                        </div>
                        <div class="cart-line"><?= e(money($item['line_total'])) ?></div>
                    </div>
                <?php endforeach; ?>
                <div class="order-totals">
                    <div class="sum-row"><span>Subtotal</span><strong><?= e(money($order['subtotal'])) ?></strong></div>
                    <div class="sum-row"><span>Delivery</span><strong><?= (float)$order['delivery_charge'] > 0 ? e(money($order['delivery_charge'])) : '<span class="text-success">Free</span>' ?></strong></div>
                    <div class="sum-total"><span>Total</span><strong><?= e(money($order['total_amount'])) ?></strong></div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="content-card h-100">
                        <h4 class="mt-0"><i class="fa-solid fa-location-dot text-teal"></i> Delivery Address</h4>
                        <p class="mb-1"><strong><?= e($order['shipping_name']) ?></strong></p>
                        <p class="mb-1"><?= e($order['shipping_address']) ?></p>
                        <p class="mb-0"><?= e($order['shipping_city']) ?> &middot; <?= e($order['shipping_phone']) ?></p>
                        <?php if ($order['notes']): ?><p class="mt-2 mb-0 small text-muted">Note: <?= e($order['notes']) ?></p><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="content-card h-100">
                        <h4 class="mt-0"><i class="fa-solid fa-clock-rotate-left text-teal"></i> Order Timeline</h4>
                        <ul class="timeline">
                            <?php foreach ($history as $h): ?>
                                <li>
                                    <div class="tl-title"><?= e(ucfirst($h['status'])) ?></div>
                                    <div class="tl-time"><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></div>
                                    <?php if ($h['note']): ?><div class="tl-note"><?= e($h['note']) ?></div><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="cart-summary">
                <h3>Order Summary</h3>
                <div class="sum-row"><span>Order number</span><strong style="font-size:.78rem"><?= e($order['order_number']) ?></strong></div>
                <div class="sum-row"><span>Placed</span><strong style="font-size:.78rem"><?= date('d M Y', strtotime($order['created_at'])) ?></strong></div>
                <div class="sum-row"><span>Payment</span><strong><?= e($order['payment_method']) ?> &middot; <?= e(ucfirst($order['payment_status'])) ?></strong></div>
                <div class="sum-total"><span>Total</span><strong><?= e(money($order['total_amount'])) ?></strong></div>

                <?php if (in_array($order['order_status'], ['pending', 'confirmed'], true)): ?>
                    <button type="button" class="btn-mc-outline w-100 justify-content-center mt-2" data-bs-toggle="collapse" data-bs-target="#cancelBox">
                        <i class="fa-solid fa-ban"></i> Cancel Order
                    </button>
                    <div class="collapse mt-2" id="cancelBox">
                        <form method="post" action="<?= e(url('user/order-details.php?id=' . $orderId)) ?>"
                              data-confirm="Cancel this order? Items will be returned to stock.">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="cancel">
                            <label class="mc-label" for="reason">Reason (optional)</label>
                            <input type="text" class="form-control" id="reason" name="reason" maxlength="255" placeholder="Why do you want to cancel?">
                            <button type="submit" class="btn-mc-danger w-100 justify-content-center mt-2">Confirm Cancellation</button>
                        </form>
                    </div>
                <?php endif; ?>

                <a href="<?= e(url('user/orders.php')) ?>" class="sum-edit"><i class="fa-solid fa-arrow-left"></i> Back to all orders</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
