<?php
/**
 * File:   medicare/admin/order-details.php
 * Role:   Full order view: customer + shipping info, line items, totals,
 *         status/payment updates, timeline and automatic stock adjustments.
 */
require_once __DIR__ . '/includes/auth.php';

$orderId = (int)get_str('id');
if ($orderId < 1) {
    admin_flash('danger', 'No order was selected.');
    admin_redirect('orders.php');
}

/* ------------------------------------------------------------------ POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_status') {
        $newStatus = (string)($_POST['order_status'] ?? '');
        $newPay    = (string)($_POST['payment_status'] ?? '');
        $note      = mb_substr(post_str('note'), 0, 255);

        if (!in_array($newStatus, order_statuses(), true)) {
            admin_flash('danger', 'Invalid order status.');
            admin_redirect('order-details.php?id=' . $orderId);
        }
        if (!in_array($newPay, ['unpaid', 'paid', 'refunded'], true)) {
            admin_flash('danger', 'Invalid payment status.');
            admin_redirect('order-details.php?id=' . $orderId);
        }

        try {
            db()->beginTransaction();

            /* Lock the order row while stock movements are calculated. */
            $lock = db()->prepare('SELECT order_status, order_number FROM orders WHERE order_id = ? FOR UPDATE');
            $lock->execute([$orderId]);
            $current = $lock->fetch();
            if (!$current) {
                throw new RuntimeException('Order not found.');
            }
            $oldStatus = $current['order_status'];

            $orderItems = db()->prepare('SELECT product_id, product_name, quantity FROM order_items WHERE order_id = ?');
            $orderItems->execute([$orderId]);
            $orderItems = $orderItems->fetchAll();

            /* Cancelling restores stock once. Un-cancelling re-deducts after a stock check. */
            if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                foreach ($orderItems as $it) {
                    db()->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE product_id = ?')
                        ->execute([(int)$it['quantity'], (int)$it['product_id']]);
                    $after = db()->prepare('SELECT stock_quantity FROM products WHERE product_id = ?');
                    $after->execute([(int)$it['product_id']]);
                    admin_log_inventory((int)$it['product_id'], 'cancelled_order', (int)$it['quantity'],
                        (int)$after->fetchColumn(), $current['order_number'], 'Order cancelled by admin');
                }
            } elseif ($oldStatus === 'cancelled' && $newStatus !== 'cancelled') {
                foreach ($orderItems as $it) {
                    $stockStmt = db()->prepare('SELECT stock_quantity FROM products WHERE product_id = ? FOR UPDATE');
                    $stockStmt->execute([(int)$it['product_id']]);
                    $stock = (int)$stockStmt->fetchColumn();
                    if ($stock < (int)$it['quantity']) {
                        throw new RuntimeException('Not enough stock to reopen this order: ' . $it['product_name']
                            . ' needs ' . (int)$it['quantity'] . ' unit(s), only ' . $stock . ' available.');
                    }
                    db()->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE product_id = ?')
                        ->execute([(int)$it['quantity'], (int)$it['product_id']]);
                    admin_log_inventory((int)$it['product_id'], 'adjustment', -(int)$it['quantity'],
                        $stock - (int)$it['quantity'], $current['order_number'], 'Order reopened by admin');
                }
            }

            $up = db()->prepare('UPDATE orders SET order_status = ?, payment_status = ? WHERE order_id = ?');
            $up->execute([$newStatus, $newPay, $orderId]);

            if ($newStatus !== $oldStatus || $note !== '') {
                $defaultNotes = [
                    'pending' => 'Order placed',
                    'confirmed' => 'Order confirmed',
                    'processing' => 'Order is being prepared',
                    'shipped' => 'Dispatched to courier',
                    'delivered' => 'Delivered to customer',
                    'cancelled' => 'Order cancelled',
                ];
                $historyNote = $note !== '' ? $note : ($defaultNotes[$newStatus] ?? 'Status updated');
                $hist = db()->prepare('INSERT INTO order_status_history (order_id, status, note, changed_by)
                                       VALUES (?, ?, ?, ?)');
                $hist->execute([$orderId, $newStatus, $historyNote, (int)$_SESSION['admin_id']]);
            }

            db()->commit();
            admin_flash('success', 'Order status updated to "' . ucfirst($newStatus) . '".');
        } catch (RuntimeException $e) {
            if (db()->inTransaction()) db()->rollBack();
            admin_flash('warning', $e->getMessage());
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            admin_flash('danger', 'Could not update the order. Please try again.');
        }
        admin_redirect('order-details.php?id=' . $orderId);
    }

    admin_flash('danger', 'Unknown action.');
    admin_redirect('order-details.php?id=' . $orderId);
}

/* ------------------------------------------------------------------ load */
$st = db()->prepare('SELECT o.*, u.full_name AS customer, u.email AS customer_email,
                            u.phone AS customer_phone, u.address AS customer_address,
                            u.city AS customer_city, u.postal_code AS customer_postal,
                            u.status AS customer_status, u.created_at AS customer_since
                     FROM orders o
                     JOIN users u ON u.user_id = o.user_id
                     WHERE o.order_id = ? LIMIT 1');
$st->execute([$orderId]);
$order = $st->fetch();
if (!$order) {
    admin_flash('danger', 'Order not found.');
    admin_redirect('orders.php');
}

$orderItemsStmt = db()->prepare('SELECT oi.*, p.slug, p.main_image, p.stock_quantity AS current_stock
                            FROM order_items oi
                            LEFT JOIN products p ON p.product_id = oi.product_id
                            WHERE oi.order_id = ? ORDER BY oi.item_id');
$orderItemsStmt->execute([$orderId]);
$orderItems = $orderItemsStmt->fetchAll();

$histStmt = db()->prepare('SELECT h.*, a.full_name AS admin_name
                           FROM order_status_history h
                           LEFT JOIN admins a ON a.admin_id = h.changed_by
                           WHERE h.order_id = ? ORDER BY h.history_id ASC');
$histStmt->execute([$orderId]);
$history = $histStmt->fetchAll();

$adminTitle    = 'Order ' . $order['order_number'];
$adminSubtitle = 'Placed ' . date('d M Y, h:i A', strtotime($order['created_at'])) . ' by ' . $order['customer'];
$adminActive   = 'orders';

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(admin_url('orders.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-arrow-left"></i> Back to Orders</a>
    <div class="d-flex align-items-center gap-2">
        <?= admin_status_badge($order['order_status']) ?>
        <?= admin_payment_badge($order['payment_status']) ?>
        <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-store"></i> Storefront</a>
    </div>
</div>

<div class="row g-3">
    <!-- ============ ORDER ITEMS ============ -->
    <div class="col-xl-8">
        <div class="mc-card mb-3">
            <div class="mc-card-head">
                <div><h2>Items in this Order</h2><p><?= count($orderItems) ?> line item<?= count($orderItems) === 1 ? '' : 's' ?></p></div>
                <span class="mc-badge mc-badge-soft"><?= e($order['order_number']) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table admin-table">
                    <thead><tr><th>Product</th><th>Unit Price</th><th>Qty</th><th>Line Total</th><th>Current Stock</th></tr></thead>
                    <tbody>
                    <?php foreach ($orderItems as $it): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img class="tbl-thumb" src="<?= e(product_image($it['main_image'] ?? null)) ?>" alt="">
                                    <div>
                                        <?php if (!empty($it['slug'])): ?>
                                            <a class="tbl-title" href="<?= e(url('product-details.php?slug=' . urlencode($it['slug']))) ?>" target="_blank" rel="noopener"><?= e($it['product_name']) ?></a>
                                        <?php else: ?>
                                            <span class="tbl-title"><?= e($it['product_name']) ?></span>
                                        <?php endif; ?>
                                        <span class="tbl-sub">Product #<?= (int)$it['product_id'] ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?= e(money($it['unit_price'])) ?></td>
                            <td><?= (int)$it['quantity'] ?></td>
                            <td class="fw-semibold"><?= e(money($it['line_total'])) ?></td>
                            <td>
                                <?php $cs = (int)($it['current_stock'] ?? 0); ?>
                                <span class="<?= $cs < 1 ? 'text-danger fw-bold' : '' ?>"><?= $cs ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mc-card-body border-top">
                <div class="row justify-content-end">
                    <div class="col-md-6 col-lg-5">
                        <div class="d-flex justify-content-between py-1"><span class="tbl-sub">Subtotal</span><strong><?= e(money($order['subtotal'])) ?></strong></div>
                        <div class="d-flex justify-content-between py-1"><span class="tbl-sub">Delivery charge</span><strong><?= e(money($order['delivery_charge'])) ?></strong></div>
                        <div class="d-flex justify-content-between py-2 border-top mt-1">
                            <span class="fw-semibold">Total</span>
                            <span class="fw-bold fs-6" style="color:var(--mc-teal-dark)"><?= e(money($order['total_amount'])) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <div class="mc-card h-100">
                    <div class="mc-card-head"><h2>Shipping Address</h2></div>
                    <div class="mc-card-body">
                        <dl class="detail-list">
                            <dt>Recipient</dt><dd><?= e($order['shipping_name']) ?></dd>
                            <dt>Phone</dt><dd><?= e($order['shipping_phone']) ?></dd>
                            <dt>Address</dt><dd><?= e($order['shipping_address']) ?></dd>
                            <dt>City</dt><dd><?= e($order['shipping_city']) ?></dd>
                            <?php if ($order['notes']): ?><dt>Customer note</dt><dd><?= e($order['notes']) ?></dd><?php endif; ?>
                            <?php if ($order['cancel_reason']): ?><dt>Cancel reason</dt><dd><?= e($order['cancel_reason']) ?></dd><?php endif; ?>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="mc-card h-100">
                    <div class="mc-card-head">
                        <h2>Customer</h2>
                        <a class="icon-btn" href="<?= e(admin_url('customer-details.php?id=' . (int)$order['user_id'])) ?>" title="Open customer"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                    </div>
                    <div class="mc-card-body">
                        <dl class="detail-list">
                            <dt>Name</dt><dd><?= e($order['customer']) ?></dd>
                            <dt>Email</dt><dd><?= e($order['customer_email']) ?></dd>
                            <dt>Account phone</dt><dd><?= e($order['customer_phone'] ?: '—') ?></dd>
                            <dt>City</dt><dd><?= e($order['customer_city'] ?: '—') ?></dd>
                            <dt>Customer since</dt><dd><?= admin_format_date($order['customer_since']) ?></dd>
                            <dt>Account status</dt><dd><?= admin_active_badge($order['customer_status'] === 'active') ?></dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ STATUS + TIMELINE ============ -->
    <div class="col-xl-4">
        <div class="mc-card mb-3">
            <div class="mc-card-head"><h2>Update Order</h2></div>
            <div class="mc-card-body">
                <form method="post" action="<?= e(admin_url('order-details.php?id=' . $orderId)) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_status">

                    <label class="mc-label" for="order_status">Order status</label>
                    <select class="mc-select" id="order_status" name="order_status" required>
                        <?php foreach (order_statuses() as $s): ?>
                            <option value="<?= e($s) ?>" <?= $order['order_status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="mc-help">Cancelling an order returns its items to stock automatically.</div>

                    <label class="mc-label mt-3" for="payment_status">Payment status</label>
                    <select class="mc-select" id="payment_status" name="payment_status">
                        <?php foreach (['unpaid', 'paid', 'refunded'] as $p): ?>
                            <option value="<?= $p ?>" <?= $order['payment_status'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="mc-label mt-3" for="note">Note for the timeline <span class="mc-help d-inline">(optional)</span></label>
                    <textarea class="mc-textarea" id="note" name="note" rows="2" maxlength="255"
                              placeholder="e.g. Courier: TCS, tracking #1234"></textarea>

                    <button type="submit" class="btn-mc w-100 mt-3"><i class="fa-solid fa-check"></i> Save Update</button>
                </form>
            </div>
        </div>

        <div class="mc-card">
            <div class="mc-card-head"><h2>Order Timeline</h2></div>
            <div class="mc-card-body">
                <ul class="timeline">
                    <?php foreach ($history as $h): ?>
                        <li>
                            <div class="tl-title"><?= e(ucfirst($h['status'])) ?></div>
                            <div class="tl-time"><?= admin_format_date($h['created_at'], true) ?></div>
                            <?php if ($h['note']): ?><div class="tl-note"><?= e($h['note']) ?></div><?php endif; ?>
                            <div class="tl-time"><?= $h['admin_name'] ? 'by ' . e($h['admin_name']) : 'System / customer' ?></div>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$history): ?>
                        <li><div class="tl-time">No timeline entries yet.</div></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
