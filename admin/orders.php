<?php
/**
 * File:   medicare/admin/orders.php
 * Role:   Customer order list with status tabs, search, date filters and
 *         pagination. Full management happens in order-details.php.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Orders';
$adminSubtitle = 'Track, confirm and fulfil every customer order from one place.';
$adminActive   = 'orders';

/* --------------------------------------------------------------- filters */
$q       = mb_substr(get_str('q'), 0, 100);
$status  = in_array(get_str('status'), order_statuses(), true) ? get_str('status') : '';
$payment = in_array(get_str('payment'), ['unpaid', 'paid', 'refunded'], true) ? get_str('payment') : '';
$from    = get_str('from');
$to      = get_str('to');
$page    = max(1, (int)get_str('page'));
$perPage = 15;

$validDate = function (string $d): bool {
    if ($d === '') return true;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
};
if (!$validDate($from)) $from = '';
if (!$validDate($to))   $to = '';
if ($from !== '' && $to !== '' && $from > $to) { [$from, $to] = [$to, $from]; }

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(o.order_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '')  { $where[] = 'o.order_status = ?';  $params[] = $status; }
if ($payment !== '') { $where[] = 'o.payment_status = ?'; $params[] = $payment; }
if ($from !== '')    { $where[] = 'DATE(o.created_at) >= ?'; $params[] = $from; }
if ($to !== '')      { $where[] = 'DATE(o.created_at) <= ?'; $params[] = $to; }
$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare("SELECT COUNT(*), COALESCE(SUM(o.total_amount),0)
                            FROM orders o JOIN users u ON u.user_id = o.user_id
                            WHERE $whereSql");
$countStmt->execute($params);
[$total, $filteredRevenue] = $countStmt->fetch(PDO::FETCH_NUM);
$total = (int)$total;
$filteredRevenue = (float)$filteredRevenue;

$pages  = max(1, (int)ceil($total / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listStmt = db()->prepare("SELECT o.*, u.full_name AS customer, u.email AS customer_email,
                                  (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
                           FROM orders o
                           JOIN users u ON u.user_id = o.user_id
                           WHERE $whereSql
                           ORDER BY o.created_at DESC, o.order_id DESC
                           LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$orders = $listStmt->fetchAll();

/* Status tab counters */
$statusCounts = [];
foreach (db()->query('SELECT order_status, COUNT(*) AS c FROM orders GROUP BY order_status') as $r) {
    $statusCounts[$r['order_status']] = (int)$r['c'];
}
$allOrders = array_sum($statusCounts);

$filterParams = array_filter([
    'q' => $q, 'status' => $status, 'payment' => $payment,
    'from' => $from, 'to' => $to, 'page' => $page > 1 ? $page : '',
], fn($v) => $v !== '');

require __DIR__ . '/includes/header.php';
?>

<div class="mc-card mb-3">
    <div class="table-toolbar border-0">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn-sm-mc <?= $status === '' ? 'btn-mc' : 'btn-mc-outline' ?>" href="<?= e(admin_url('orders.php' . ($q !== '' ? '?q=' . urlencode($q) : ''))) ?>">
                All <span class="opacity-75">(<?= $allOrders ?>)</span>
            </a>
            <?php foreach (order_statuses() as $s): ?>
                <a class="btn-sm-mc <?= $status === $s ? 'btn-mc' : 'btn-mc-outline' ?>" href="<?= e(admin_url('orders.php?status=' . $s . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>">
                    <?= e(ucfirst($s)) ?> <span class="opacity-75">(<?= (int)($statusCounts[$s] ?? 0) ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="mc-card">
    <div class="mc-card-head">
        <div><h2>Order List <span class="mc-badge mc-badge-soft"><?= number_format($total) ?></span></h2>
            <p>Filtered value: <strong><?= e(money($filteredRevenue)) ?></strong></p></div>
    </div>

    <form method="get" action="<?= e(admin_url('orders.php')) ?>" class="table-toolbar">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" class="mc-input" value="<?= e($q) ?>" maxlength="100" placeholder="Order #, customer, email or phone">
        </div>
        <select name="payment" class="mc-select">
            <option value="">Any payment</option>
            <?php foreach (['unpaid', 'paid', 'refunded'] as $p): ?>
                <option value="<?= $p ?>" <?= $payment === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="from" class="mc-select" value="<?= e($from) ?>" title="From date">
        <input type="date" name="to" class="mc-select" value="<?= e($to) ?>" title="To date">
        <button type="submit" class="btn-mc"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $payment !== '' || $from !== '' || $to !== ''): ?>
            <a href="<?= e(admin_url('orders.php' . ($status !== '' ? '?status=' . $status : ''))) ?>" class="btn-mc-outline">Clear</a>
        <?php endif; ?>
    </form>

    <?php if ($orders): ?>
        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Date</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td>
                            <a class="tbl-title" href="<?= e(admin_url('order-details.php?id=' . (int)$o['order_id'])) ?>"><?= e($o['order_number']) ?></a>
                            <span class="tbl-sub">#<?= (int)$o['order_id'] ?></span>
                        </td>
                        <td>
                            <span class="tbl-title"><?= e($o['customer']) ?></span>
                            <span class="tbl-sub"><?= e($o['customer_email']) ?></span>
                        </td>
                        <td><?= (int)$o['item_count'] ?></td>
                        <td class="fw-semibold"><?= e(money($o['total_amount'])) ?></td>
                        <td><?= admin_payment_badge($o['payment_status']) ?></td>
                        <td><?= admin_status_badge($o['order_status']) ?></td>
                        <td class="tbl-sub"><?= admin_format_date($o['created_at'], true) ?></td>
                        <td class="text-end">
                            <a class="btn-mc-outline btn-sm-mc" href="<?= e(admin_url('order-details.php?id=' . (int)$o['order_id'])) ?>">
                                Manage <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3">
            <span class="tbl-sub">Showing <?= $offset + 1 ?>–<?= $offset + count($orders) ?> of <?= number_format($total) ?></span>
            <?= admin_pager($total, $perPage, $page, admin_url('orders.php'), $filterParams) ?>
        </div>
    <?php else: ?>
        <div class="admin-empty">
            <i class="fa-solid fa-bag-shopping"></i>
            <h4>No orders found</h4>
            <p>Orders placed by customers on the storefront will appear here automatically.</p>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
