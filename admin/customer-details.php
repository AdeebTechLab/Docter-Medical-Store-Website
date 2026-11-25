<?php
/**
 * File:   medicare/admin/customer-details.php
 * Role:   One customer: profile details, lifetime stats, order history and
 *         account activation toggle.
 */
require_once __DIR__ . '/includes/auth.php';

$id = (int)get_str('id');
if ($id < 1) {
    admin_flash('danger', 'No customer was selected.');
    admin_redirect('customers.php');
}

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if (in_array($action, ['activate', 'block'], true)) {
        $new = $action === 'activate' ? 'active' : 'blocked';
        db()->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$new, $id]);
        admin_flash('success', 'Customer account ' . ($new === 'active' ? 'activated' : 'blocked') . '.');
    }
    admin_redirect('customer-details.php?id=' . $id);
}

$st = db()->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
$st->execute([$id]);
$customer = $st->fetch();
if (!$customer) {
    admin_flash('danger', 'Customer not found.');
    admin_redirect('customers.php');
}

$statsStmt = db()->prepare("SELECT COUNT(*) AS orders,
        COALESCE(SUM(CASE WHEN order_status <> 'cancelled' THEN total_amount ELSE 0 END),0) AS spent,
        MAX(created_at) AS last_order
    FROM orders WHERE user_id = ?");
$statsStmt->execute([$id]);
$stats = $statsStmt->fetch();

$ordersStmt = db()->prepare('SELECT o.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
                             FROM orders o WHERE o.user_id = ?
                             ORDER BY o.created_at DESC, o.order_id DESC');
$ordersStmt->execute([$id]);
$orders = $ordersStmt->fetchAll();

$wishCount = db()->prepare('SELECT COUNT(*) FROM wishlist WHERE user_id = ?');
$wishCount->execute([$id]);

$adminTitle    = $customer['full_name'];
$adminSubtitle = 'Customer #' . (int)$customer['user_id'] . ' · joined ' . date('d M Y', strtotime($customer['created_at']));
$adminActive   = 'customers';

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(admin_url('customers.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-arrow-left"></i> All Customers</a>
    <form method="post" data-confirm="<?= $customer['status'] === 'active' ? 'Block' : 'Activate' ?> this customer account?">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $customer['status'] === 'active' ? 'block' : 'activate' ?>">
        <button type="submit" class="<?= $customer['status'] === 'active' ? 'btn-mc-danger' : 'btn-mc' ?> btn-sm-mc">
            <i class="fa-solid <?= $customer['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
            <?= $customer['status'] === 'active' ? 'Block Account' : 'Activate Account' ?>
        </button>
    </form>
</div>

<div class="stat-grid mb-3" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <div class="stat-card">
        <span class="stat-icon stat-navy"><i class="fa-solid fa-bag-shopping"></i></span>
        <div class="stat-body"><div class="stat-label">Total Orders</div><div class="stat-value"><?= (int)$stats['orders'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon stat-green"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Lifetime Spend</div><div class="stat-value" style="font-size:1.05rem"><?= e(money($stats['spent'])) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon stat-teal"><i class="fa-regular fa-heart"></i></span>
        <div class="stat-body"><div class="stat-label">Wishlist Items</div><div class="stat-value"><?= (int)$wishCount->fetchColumn() ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon stat-orange"><i class="fa-solid fa-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Last Order</div><div class="stat-value" style="font-size:.9rem"><?= $stats['last_order'] ? admin_format_date($stats['last_order']) : 'Never' ?></div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-4">
        <div class="mc-card">
            <div class="mc-card-head">
                <h2>Customer Profile</h2>
                <?= $customer['status'] === 'active' ? '<span class="mc-badge mc-badge-delivered">Active</span>' : '<span class="mc-badge mc-badge-cancelled">Blocked</span>' ?>
            </div>
            <div class="mc-card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="admin-avatar" style="width:52px;height:52px;font-size:1rem"><?= e(initials($customer['full_name'])) ?></span>
                    <div>
                        <div class="fw-bold" style="color:var(--mc-navy)"><?= e($customer['full_name']) ?></div>
                        <div class="tbl-sub"><?= e($customer['email']) ?></div>
                    </div>
                </div>
                <dl class="detail-list">
                    <dt>Phone</dt><dd><?= e($customer['phone'] ?: '—') ?></dd>
                    <dt>Address</dt><dd><?= e($customer['address'] ?: '—') ?></dd>
                    <dt>City</dt><dd><?= e($customer['city'] ?: '—') ?></dd>
                    <dt>Postal code</dt><dd><?= e($customer['postal_code'] ?: '—') ?></dd>
                    <dt>Customer since</dt><dd><?= admin_format_date($customer['created_at'], true) ?></dd>
                </dl>
                <a href="mailto:<?= e($customer['email']) ?>" class="btn-mc w-100 mt-3"><i class="fa-solid fa-envelope"></i> Email Customer</a>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="mc-card">
            <div class="mc-card-head"><div><h2>Order History</h2><p>All orders placed by this customer.</p></div></div>
            <?php if ($orders): ?>
                <div class="table-responsive">
                    <table class="table admin-table">
                        <thead><tr><th>Order</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Date</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td><span class="tbl-title"><?= e($o['order_number']) ?></span></td>
                                <td><?= (int)$o['item_count'] ?></td>
                                <td class="fw-semibold"><?= e(money($o['total_amount'])) ?></td>
                                <td><?= admin_payment_badge($o['payment_status']) ?></td>
                                <td><?= admin_status_badge($o['order_status']) ?></td>
                                <td class="tbl-sub"><?= admin_format_date($o['created_at'], true) ?></td>
                                <td class="text-end"><a class="icon-btn teal" href="<?= e(admin_url('order-details.php?id=' . (int)$o['order_id'])) ?>" title="View order"><i class="fa-regular fa-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="admin-empty"><i class="fa-solid fa-bag-shopping"></i><h4>No orders yet</h4><p>This customer has not placed an order.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
