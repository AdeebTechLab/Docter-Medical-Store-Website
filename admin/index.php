<?php
/**
 * File:   medicare/admin/index.php
 * Role:   Admin dashboard: headline stats, 6-month sales chart, recent orders,
 *         low-stock alerts and quick actions. All data comes from the shared DB.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Dashboard';
$adminSubtitle = 'Welcome back, ' . $admin['full_name'] . '. Here is what is happening in your store.';
$adminActive   = 'index';

/* ------------------------------------------------------------ statistics */
$stats = [
    'products'   => (int)db()->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'active_products' => (int)db()->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn(),
    'categories' => (int)db()->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
    'customers'  => (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'active_customers' => (int)db()->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn(),
    'orders'     => (int)db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'pending'    => (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'")->fetchColumn(),
    'processing' => (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('confirmed','processing','shipped')")->fetchColumn(),
    'delivered'  => (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn(),
    'revenue'    => (float)db()->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE order_status <> 'cancelled'")->fetchColumn(),
    'today_revenue' => (float)db()->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE order_status <> 'cancelled' AND DATE(created_at) = CURDATE()")->fetchColumn(),
    'low_stock'  => (int)db()->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_quantity <= low_stock_level')->fetchColumn(),
    'out_stock'  => (int)db()->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_quantity < 1')->fetchColumn(),
];

/* ------------------------------------------------------- last 6 months chart */
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-$i months"));
    $months[$key] = ['label' => date('M', strtotime("-$i months")), 'total' => 0.0];
}
$chartStmt = db()->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, SUM(total_amount) AS total
                          FROM orders
                          WHERE order_status <> 'cancelled'
                            AND created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                          GROUP BY m");
foreach ($chartStmt as $row) {
    if (isset($months[$row['m']])) {
        $months[$row['m']]['total'] = (float)$row['total'];
    }
}
$chartMax = max(1, ...array_column($months, 'total'));

/* -------------------------------------------------------------- recent data */
$recentOrders = db()->query("SELECT o.order_id, o.order_number, o.total_amount, o.order_status,
                                    o.payment_status, o.created_at, u.full_name AS customer
                             FROM orders o
                             JOIN users u ON u.user_id = o.user_id
                             ORDER BY o.created_at DESC, o.order_id DESC
                             LIMIT 7")->fetchAll();

$lowStock = db()->query('SELECT product_id, product_name, sku, stock_quantity, low_stock_level, main_image
                         FROM products
                         WHERE is_active = 1 AND stock_quantity <= low_stock_level
                         ORDER BY stock_quantity ASC, product_name ASC
                         LIMIT 6')->fetchAll();

$topProducts = db()->query("SELECT oi.product_name, SUM(oi.quantity) AS sold, SUM(oi.line_total) AS revenue
                            FROM order_items oi
                            JOIN orders o ON o.order_id = oi.order_id
                            WHERE o.order_status <> 'cancelled'
                            GROUP BY oi.product_id, oi.product_name
                            ORDER BY sold DESC
                            LIMIT 5")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="welcome-banner">
    <h2>Good <?= (int)date('H') < 12 ? 'morning' : ((int)date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $admin['full_name'])[0]) ?>!</h2>
    <p>You have <strong><?= $stats['pending'] ?></strong> pending order<?= $stats['pending'] === 1 ? '' : 's' ?> and
       <strong><?= $stats['low_stock'] ?></strong> low-stock product<?= $stats['low_stock'] === 1 ? '' : 's' ?> waiting for attention.</p>
    <div class="wb-actions">
        <a href="<?= e(admin_url('add-product.php')) ?>" class="btn-wb"><i class="fa-solid fa-plus"></i> Add Product</a>
        <a href="<?= e(admin_url('orders.php?status=pending')) ?>" class="btn-wb ghost"><i class="fa-solid fa-bag-shopping"></i> Pending Orders</a>
        <a href="<?= e(admin_url('messages.php')) ?>" class="btn-wb ghost"><i class="fa-solid fa-envelope"></i> Messages</a>
    </div>
</div>

<!-- ============ STAT CARDS ============ -->
<div class="stat-grid">
    <a class="stat-card" href="<?= e(admin_url('products.php')) ?>" aria-label="Manage products">
        <span class="stat-icon stat-teal"><i class="fa-solid fa-capsules"></i></span>
        <div class="stat-body">
            <div class="stat-label">Total Products</div>
            <div class="stat-value"><?= number_format($stats['products']) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('categories.php')) ?>" aria-label="Manage categories">
        <span class="stat-icon stat-purple"><i class="fa-solid fa-layer-group"></i></span>
        <div class="stat-body">
            <div class="stat-label">Categories</div>
            <div class="stat-value"><?= number_format($stats['categories']) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('customers.php')) ?>" aria-label="View customers">
        <span class="stat-icon stat-blue"><i class="fa-solid fa-users"></i></span>
        <div class="stat-body">
            <div class="stat-label">Customers</div>
            <div class="stat-value"><?= number_format($stats['customers']) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('orders.php')) ?>" aria-label="View all orders">
        <span class="stat-icon stat-navy"><i class="fa-solid fa-bag-shopping"></i></span>
        <div class="stat-body">
            <div class="stat-label">Total Orders</div>
            <div class="stat-value"><?= number_format($stats['orders']) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('orders.php?status=pending')) ?>" aria-label="View pending orders">
        <span class="stat-icon stat-orange"><i class="fa-solid fa-clock-rotate-left"></i></span>
        <div class="stat-body">
            <div class="stat-label">Pending Orders</div>
            <div class="stat-value"><?= number_format($stats['pending']) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('orders.php')) ?>" aria-label="View revenue in orders">
        <span class="stat-icon stat-green"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body">
            <div class="stat-label">Total Revenue</div>
            <div class="stat-value"><?= e(money($stats['revenue'])) ?></div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(admin_url('products.php?stock=low')) ?>" aria-label="View low stock products">
        <span class="stat-icon stat-red"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <div class="stat-body">
            <div class="stat-label">Low Stock</div>
            <div class="stat-value"><?= number_format($stats['low_stock']) ?></div>
        </div>
    </a>
</div>

<div class="dash-grid">
    <!-- ============ SALES CHART ============ -->
    <div class="mc-card">
        <div class="mc-card-head">
            <div>
                <h2>Sales Overview</h2>
                <p>Revenue for the last six months (cancelled orders excluded)</p>
            </div>
            <span class="mc-badge mc-badge-delivered"><?= e(money(array_sum(array_column($months, 'total')))) ?></span>
        </div>
        <div class="mc-card-body">
            <div class="chart-bars">
                <?php foreach ($months as $m):
                    $height = max(4, (int)round(($m['total'] / $chartMax) * 100)); ?>
                    <div class="chart-bar" title="<?= e($m['label'] . ': ' . money($m['total'])) ?>">
                        <span class="bar-value"><?= $m['total'] > 0 ? e(number_format($m['total'] / 1000, 1)) . 'k' : '' ?></span>
                        <div class="bar" style="height: <?= $height ?>%"></div>
                        <small><?= e($m['label']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ============ QUICK ACTIONS ============ -->
    <div class="mc-card">
        <div class="mc-card-head"><h2>Quick Actions</h2></div>
        <div class="mc-card-body">
            <div class="quick-actions">
                <a class="quick-link" href="<?= e(admin_url('add-product.php')) ?>"><i class="fa-solid fa-plus"></i>New Product</a>
                <a class="quick-link" href="<?= e(admin_url('categories.php')) ?>"><i class="fa-solid fa-layer-group"></i>Categories</a>
                <a class="quick-link" href="<?= e(admin_url('orders.php')) ?>"><i class="fa-solid fa-bag-shopping"></i>Orders</a>
                <a class="quick-link" href="<?= e(admin_url('customers.php')) ?>"><i class="fa-solid fa-users"></i>Customers</a>
                <a class="quick-link" href="<?= e(admin_url('messages.php')) ?>"><i class="fa-solid fa-envelope"></i>Messages</a>
                <a class="quick-link" href="<?= e(admin_url('content.php')) ?>"><i class="fa-solid fa-images"></i>Homepage Content</a>
                <a class="quick-link" href="<?= e(admin_url('settings.php')) ?>"><i class="fa-solid fa-gear"></i>Store Settings</a>
            </div>
        </div>
    </div>
</div>

<div class="dash-grid mt-3">
    <!-- ============ RECENT ORDERS ============ -->
    <div class="mc-card">
        <div class="mc-card-head">
            <div><h2>Recent Orders</h2><p>Latest customer activity</p></div>
            <a href="<?= e(admin_url('orders.php')) ?>" class="btn-mc-outline btn-sm-mc">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Placed</th><th></th></tr>
                </thead>
                <tbody>
                <?php if ($recentOrders): foreach ($recentOrders as $o): ?>
                    <tr>
                        <td><span class="tbl-title"><?= e($o['order_number']) ?></span><span class="tbl-sub">#<?= (int)$o['order_id'] ?></span></td>
                        <td><?= e($o['customer']) ?></td>
                        <td class="fw-semibold"><?= e(money($o['total_amount'])) ?></td>
                        <td><?= admin_status_badge($o['order_status']) ?></td>
                        <td class="tbl-sub"><?= admin_format_date($o['created_at'], true) ?></td>
                        <td class="text-end"><a class="icon-btn teal" href="<?= e(admin_url('order-details.php?id=' . (int)$o['order_id'])) ?>" title="View order"><i class="fa-regular fa-eye"></i></a></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6"><div class="admin-empty py-4"><i class="fa-solid fa-bag-shopping"></i><p class="mb-0">No orders yet.</p></div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============ LOW STOCK + TOP PRODUCTS ============ -->
    <div class="d-flex flex-column gap-3">
        <div class="mc-card">
            <div class="mc-card-head">
                <div><h2>Low Stock Alerts</h2><p>Products at or below their alert level</p></div>
                <a href="<?= e(admin_url('products.php?stock=low')) ?>" class="icon-btn" title="See all"><i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="mc-card-body py-2">
                <?php if ($lowStock): foreach ($lowStock as $p): ?>
                    <div class="low-stock-item">
                        <img src="<?= e(product_image($p['main_image'])) ?>" alt="">
                        <div class="min-w-0">
                            <a class="ls-name d-block text-truncate" href="<?= e(admin_url('edit-product.php?id=' . (int)$p['product_id'])) ?>"><?= e($p['product_name']) ?></a>
                            <span class="ls-sub">Alert at <?= (int)$p['low_stock_level'] ?></span>
                        </div>
                        <span class="ls-qty"><?= (int)$p['stock_quantity'] ?> left</span>
                    </div>
                <?php endforeach; else: ?>
                    <div class="admin-empty py-3"><i class="fa-solid fa-circle-check"></i><p class="mb-0">All products are well stocked.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="mc-card">
            <div class="mc-card-head"><h2>Best Sellers</h2></div>
            <div class="mc-card-body py-2">
                <?php if ($topProducts): foreach ($topProducts as $i => $p): ?>
                    <div class="low-stock-item">
                        <span class="stat-icon <?= $i === 0 ? 'stat-teal' : 'stat-navy' ?>" style="width:34px;height:34px;font-size:.72rem;border-radius:9px"><?= $i + 1 ?></span>
                        <div class="min-w-0">
                            <span class="ls-name d-block text-truncate"><?= e($p['product_name']) ?></span>
                            <span class="ls-sub"><?= (int)$p['sold'] ?> sold</span>
                        </div>
                        <span class="ls-qty" style="background:#e8f8f6;color:#0b6e68"><?= e(money($p['revenue'])) ?></span>
                    </div>
                <?php endforeach; else: ?>
                    <div class="admin-empty py-3"><p class="mb-0">No sales recorded yet.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


<?php require __DIR__ . '/includes/footer.php'; ?>
