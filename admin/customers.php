<?php
/**
 * File:   medicare/admin/customers.php
 * Role:   Registered customer list with search, status filter, order totals
 *         and account activation controls.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Customers';
$adminSubtitle = 'Registered storefront accounts and their purchasing history.';
$adminActive   = 'customers';

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $id     = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($id > 0 && in_array($action, ['activate', 'block'], true)) {
        $st = db()->prepare('SELECT full_name FROM users WHERE user_id = ?');
        $st->execute([$id]);
        $name = $st->fetchColumn();
        if ($name === false) {
            admin_flash('danger', 'Customer not found.');
        } else {
            $new = $action === 'activate' ? 'active' : 'blocked';
            db()->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$new, $id]);
            admin_flash('success', $name . ' was ' . ($new === 'active' ? 'activated' : 'blocked') . '.');
        }
    } else {
        admin_flash('danger', 'Invalid customer action.');
    }
    admin_redirect('customers.php' . (!empty($_POST['return_qs']) ? '?' . $_POST['return_qs'] : ''));
}

/* --------------------------------------------------------------- filters */
$q       = mb_substr(get_str('q'), 0, 100);
$status  = in_array(get_str('status'), ['active', 'blocked'], true) ? get_str('status') : '';
$page    = max(1, (int)get_str('page'));
$perPage = 15;

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.city LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') { $where[] = 'u.status = ?'; $params[] = $status; }
$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare("SELECT COUNT(*) FROM users u WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$pages  = max(1, (int)ceil($total / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listStmt = db()->prepare("SELECT u.*,
        (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.user_id) AS order_count,
        (SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.user_id = u.user_id AND o.order_status <> 'cancelled') AS spent,
        (SELECT MAX(o.created_at) FROM orders o WHERE o.user_id = u.user_id) AS last_order
    FROM users u
    WHERE $whereSql
    ORDER BY u.created_at DESC, u.user_id DESC
    LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$customers = $listStmt->fetchAll();

$totals = db()->query("SELECT COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'blocked') AS blocked
    FROM users")->fetch();

$filterParams = array_filter(['q' => $q, 'status' => $status, 'page' => $page > 1 ? $page : ''], fn($v) => $v !== '');
$returnQs = http_build_query($filterParams);

require __DIR__ . '/includes/header.php';
?>

<div class="stat-grid mb-3" style="grid-template-columns:repeat(3,minmax(0,1fr))">
    <div class="stat-card">
        <span class="stat-icon stat-blue"><i class="fa-solid fa-users"></i></span>
        <div class="stat-body"><div class="stat-label">Total Customers</div><div class="stat-value"><?= (int)$totals['total'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon stat-green"><i class="fa-solid fa-user-check"></i></span>
        <div class="stat-body"><div class="stat-label">Active Accounts</div><div class="stat-value"><?= (int)$totals['active'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon stat-red"><i class="fa-solid fa-user-slash"></i></span>
        <div class="stat-body"><div class="stat-label">Blocked Accounts</div><div class="stat-value"><?= (int)$totals['blocked'] ?></div></div>
    </div>
</div>

<div class="mc-card">
    <div class="mc-card-head">
        <div><h2>Customer Accounts <span class="mc-badge mc-badge-soft"><?= number_format($total) ?></span></h2>
            <p>Search by name, email, phone or city.</p></div>
    </div>

    <form method="get" action="<?= e(admin_url('customers.php')) ?>" class="table-toolbar">
        <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" class="mc-input" value="<?= e($q) ?>" maxlength="100" placeholder="Name, email, phone, city...">
        </div>
        <select name="status" class="mc-select" data-autosubmit>
            <option value="">Any status</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="blocked" <?= $status === 'blocked' ? 'selected' : '' ?>>Blocked</option>
        </select>
        <button type="submit" class="btn-mc"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $status !== ''): ?><a href="<?= e(admin_url('customers.php')) ?>" class="btn-mc-outline">Clear</a><?php endif; ?>
    </form>

    <?php if ($customers): ?>
        <div class="table-responsive">
            <table class="table admin-table">
                <thead><tr><th>Customer</th><th>Contact</th><th>City</th><th>Orders</th><th>Total Spent</th><th>Status</th><th>Joined</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="admin-avatar" style="width:34px;height:34px;font-size:.68rem"><?= e(initials($c['full_name'])) ?></span>
                                <div>
                                    <a class="tbl-title" href="<?= e(admin_url('customer-details.php?id=' . (int)$c['user_id'])) ?>"><?= e($c['full_name']) ?></a>
                                    <span class="tbl-sub">#<?= (int)$c['user_id'] ?> · <?= e($c['email']) ?></span>
                                </div>
                            </div>
                        </td>
                        <td class="tbl-sub"><?= e($c['phone'] ?: '—') ?></td>
                        <td><?= e($c['city'] ?: '—') ?></td>
                        <td><span class="mc-badge mc-badge-soft"><?= (int)$c['order_count'] ?></span></td>
                        <td class="fw-semibold"><?= e(money($c['spent'])) ?></td>
                        <td><?= $c['status'] === 'active' ? '<span class="mc-badge mc-badge-delivered">Active</span>' : '<span class="mc-badge mc-badge-cancelled">Blocked</span>' ?></td>
                        <td class="tbl-sub"><?= admin_format_date($c['created_at']) ?></td>
                        <td>
                            <div class="tbl-actions">
                                <a class="icon-btn teal" href="<?= e(admin_url('customer-details.php?id=' . (int)$c['user_id'])) ?>" title="View customer"><i class="fa-regular fa-eye"></i></a>
                                <form method="post" class="m-0" data-confirm="<?= $c['status'] === 'active' ? 'Block' : 'Activate' ?> &quot;<?= e($c['full_name']) ?>&quot;?">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$c['user_id'] ?>">
                                    <input type="hidden" name="return_qs" value="<?= e($returnQs) ?>">
                                    <input type="hidden" name="action" value="<?= $c['status'] === 'active' ? 'block' : 'activate' ?>">
                                    <button type="submit" class="icon-btn <?= $c['status'] === 'active' ? 'danger' : '' ?>" title="<?= $c['status'] === 'active' ? 'Block account' : 'Activate account' ?>">
                                        <i class="fa-solid <?= $c['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3">
            <span class="tbl-sub">Showing <?= $offset + 1 ?>–<?= $offset + count($customers) ?> of <?= number_format($total) ?></span>
            <?= admin_pager($total, $perPage, $page, admin_url('customers.php'), $filterParams) ?>
        </div>
    <?php else: ?>
        <div class="admin-empty">
            <i class="fa-solid fa-users"></i>
            <h4>No customers found</h4>
            <p>Customer accounts created on the storefront will appear here.</p>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
