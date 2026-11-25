<?php
/**
 * File:   medicare/user/orders.php
 * Role:   The signed-in customer's order history.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$pageTitle = 'My Orders';

$status = in_array(get_str('status'), ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)
    ? get_str('status') : '';

$sql = 'SELECT o.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
        FROM orders o WHERE o.user_id = ?';
$params = [(int)$user['user_id']];
if ($status !== '') {
    $sql .= ' AND o.order_status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY o.created_at DESC, o.order_id DESC';
$st = db()->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>My Orders</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / <a href="<?= e(url('user/profile.php')) ?>">My Account</a> / Orders</div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="order-tabs">
            <a class="order-tab <?= $status === '' ? 'active' : '' ?>" href="<?= e(url('user/orders.php')) ?>">All</a>
            <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                <a class="order-tab <?= $status === $s ? 'active' : '' ?>" href="<?= e(url('user/orders.php?status=' . $s)) ?>"><?= e(ucfirst($s)) ?></a>
            <?php endforeach; ?>
        </div>
        <a href="<?= e(url('products.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-pills"></i> Shop More</a>
    </div>

    <?php if (!$orders): ?>
        <div class="empty-state">
            <i class="fa-solid fa-box-open"></i>
            <h4>No orders <?= $status ? 'with this status ' : '' ?>yet</h4>
            <p>When you place an order it will appear here with live status updates.</p>
            <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-bag-shopping"></i> Start Shopping</a>
        </div>
    <?php else: ?>
        <div class="order-list">
            <?php foreach ($orders as $o): ?>
                <div class="order-card">
                    <div class="order-card-head">
                        <div>
                            <span class="order-no"><?= e($o['order_number']) ?></span>
                            <span class="order-date">Placed <?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></span>
                        </div>
                        <span class="status-pill <?= e(order_status_class($o['order_status'])) ?>">
                            <i class="fa-solid fa-circle"></i> <?= e(order_status_label($o['order_status'])) ?>
                        </span>
                    </div>
                    <div class="order-card-body">
                        <div class="order-meta">
                            <span><i class="fa-solid fa-box"></i> <?= (int)$o['item_count'] ?> item<?= (int)$o['item_count'] === 1 ? '' : 's' ?></span>
                            <span><i class="fa-solid fa-money-bill-wave"></i> <?= e(ucfirst($o['payment_status'])) ?> &middot; <?= e($o['payment_method']) ?></span>
                            <span><i class="fa-solid fa-location-dot"></i> <?= e($o['shipping_city']) ?></span>
                        </div>
                        <div class="order-total"><?= e(money($o['total_amount'])) ?></div>
                    </div>
                    <div class="order-card-foot">
                        <a href="<?= e(url('user/order-details.php?id=' . (int)$o['order_id'])) ?>" class="btn-teal btn-sm-mc">
                            <i class="fa-solid fa-receipt"></i> View Details
                        </a>
                        <?php if (in_array($o['order_status'], ['pending', 'confirmed'], true)): ?>
                            <span class="order-hint"><i class="fa-solid fa-circle-info"></i> You can cancel this order from the details page.</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
