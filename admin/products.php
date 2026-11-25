<?php
/**
 * File:   medicare/admin/products.php
 * Role:   Product list with search, category/status/stock filters, sorting,
 *         pagination, quick activate toggle and safe delete.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Products';
$adminSubtitle = 'Add, edit, price and stock control for the whole catalogue.';
$adminActive   = 'products';

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    if ($id > 0 && in_array($action, ['delete', 'toggle_active', 'toggle_featured'], true)) {
        $st = db()->prepare('SELECT product_id, product_name, main_image, is_active, is_featured FROM products WHERE product_id = ?');
        $st->execute([$id]);
        $product = $st->fetch();

        if (!$product) {
            admin_flash('danger', 'Product not found.');
        } elseif ($action === 'delete') {
            try {
                $gallery = db()->prepare('SELECT image_path FROM product_images WHERE product_id = ?');
                $gallery->execute([$id]);
                $galleryFiles = $gallery->fetchAll(PDO::FETCH_COLUMN);

                db()->prepare('DELETE FROM products WHERE product_id = ?')->execute([$id]);
                admin_delete_upload('products', $product['main_image']);
                foreach ($galleryFiles as $img) {
                    admin_delete_upload('products', $img);
                }
                admin_flash('success', '"' . $product['product_name'] . '" was deleted.');
            } catch (PDOException $e) {
                /* Ordered products cannot be deleted (FK RESTRICT): deactivate instead. */
                db()->prepare('UPDATE products SET is_active = 0 WHERE product_id = ?')->execute([$id]);
                admin_flash('warning', '"' . $product['product_name'] . '" appears in past orders, so it was deactivated instead of deleted.');
            }
        } elseif ($action === 'toggle_active') {
            $new = $product['is_active'] ? 0 : 1;
            db()->prepare('UPDATE products SET is_active = ? WHERE product_id = ?')->execute([$new, $id]);
            admin_flash('success', '"' . $product['product_name'] . '" is now ' . ($new ? 'active' : 'inactive') . '.');
        } elseif ($action === 'toggle_featured') {
            $new = $product['is_featured'] ? 0 : 1;
            db()->prepare('UPDATE products SET is_featured = ? WHERE product_id = ?')->execute([$new, $id]);
            admin_flash('success', '"' . $product['product_name'] . '" ' . ($new ? 'added to' : 'removed from') . ' the homepage featured list.');
        }
    } else {
        admin_flash('danger', 'Invalid product action.');
    }
    admin_redirect('products.php' . (!empty($_POST['return_qs']) ? '?' . $_POST['return_qs'] : ''));
}

/* --------------------------------------------------------------- filters */
$q        = mb_substr(get_str('q'), 0, 100);
$catId    = (int)get_str('category');
$status   = in_array(get_str('status'), ['active', 'inactive'], true) ? get_str('status') : '';
$stock    = in_array(get_str('stock'), ['low', 'out'], true) ? get_str('stock') : '';
$sort     = in_array(get_str('sort'), ['newest', 'name', 'price_asc', 'price_desc', 'stock_asc'], true) ? get_str('sort') : 'newest';
$page     = max(1, (int)get_str('page'));
$perPage  = 15;

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(p.product_name LIKE ? OR p.sku LIKE ? OR p.manufacturer LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($catId > 0)  { $where[] = 'p.category_id = ?'; $params[] = $catId; }
if ($status === 'active')   { $where[] = 'p.is_active = 1'; }
if ($status === 'inactive') { $where[] = 'p.is_active = 0'; }
if ($stock === 'low')       { $where[] = 'p.stock_quantity <= p.low_stock_level'; }
if ($stock === 'out')       { $where[] = 'p.stock_quantity < 1'; }

$whereSql = implode(' AND ', $where);
$orderMap = [
    'newest'     => 'p.created_at DESC, p.product_id DESC',
    'name'       => 'p.product_name ASC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'stock_asc'  => 'p.stock_quantity ASC',
];
$orderSql = $orderMap[$sort];

$countStmt = db()->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listStmt = db()->prepare("SELECT p.*, c.category_name
                           FROM products p
                           JOIN categories c ON c.category_id = p.category_id
                           WHERE $whereSql
                           ORDER BY $orderSql
                           LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$products = $listStmt->fetchAll();

$categories = db()->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();

/* Keep the current filters when returning from a POST action. */
$returnParams = array_filter([
    'q' => $q, 'category' => $catId ?: '', 'status' => $status,
    'stock' => $stock, 'sort' => $sort !== 'newest' ? $sort : '', 'page' => $page > 1 ? $page : '',
], fn($v) => $v !== '' && $v !== null);
$returnQs = http_build_query($returnParams);
$baseUrl  = admin_url('products.php');

require __DIR__ . '/includes/header.php';
?>

<div class="mc-card">
    <div class="mc-card-head">
        <div>
            <h2>All Products <span class="mc-badge mc-badge-soft"><?= number_format($total) ?></span></h2>
            <p>Only active products appear on the storefront.</p>
        </div>
        <a href="<?= e(admin_url('add-product.php')) ?>" class="btn-mc"><i class="fa-solid fa-plus"></i> Add Product</a>
    </div>

    <form method="get" action="<?= e($baseUrl) ?>" class="table-toolbar">
        <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" value="<?= e($q) ?>" class="mc-input" placeholder="Search name, SKU or brand..." maxlength="100">
        </div>
        <select name="category" class="mc-select">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['category_id'] ?>" <?= $catId === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="mc-select">
            <option value="">Any status</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
        <select name="stock" class="mc-select">
            <option value="">Any stock</option>
            <option value="low" <?= $stock === 'low' ? 'selected' : '' ?>>Low stock</option>
            <option value="out" <?= $stock === 'out' ? 'selected' : '' ?>>Out of stock</option>
        </select>
        <select name="sort" class="mc-select" data-autosubmit>
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
            <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name A–Z</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price low–high</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price high–low</option>
            <option value="stock_asc" <?= $sort === 'stock_asc' ? 'selected' : '' ?>>Stock low–high</option>
        </select>
        <button type="submit" class="btn-mc"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $catId || $status || $stock): ?>
            <a href="<?= e($baseUrl) ?>" class="btn-mc-outline">Clear</a>
        <?php endif; ?>
    </form>

    <?php if ($products): ?>
    <div class="table-responsive">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th>Product</th><th>Category</th><th>Price</th><th>Stock</th>
                    <th>Status</th><th>Featured</th><th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($products as $p):
                $lowStock = (int)$p['stock_quantity'] <= (int)$p['low_stock_level']; ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <img class="tbl-thumb" src="<?= e(product_image($p['main_image'])) ?>" alt="">
                            <div>
                                <a class="tbl-title" href="<?= e(admin_url('edit-product.php?id=' . (int)$p['product_id'])) ?>"><?= e($p['product_name']) ?></a>
                                <span class="tbl-sub"><?= e($p['sku']) ?><?= $p['manufacturer'] ? ' · ' . e($p['manufacturer']) : '' ?></span>
                            </div>
                        </div>
                    </td>
                    <td><?= e($p['category_name']) ?></td>
                    <td>
                        <span class="fw-semibold"><?= e(money(effective_price($p))) ?></span>
                        <?php if (discount_percent($p) > 0): ?>
                            <span class="tbl-sub d-block"><s><?= e(money($p['price'])) ?></s></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="<?= (int)$p['stock_quantity'] < 1 ? 'text-danger fw-bold' : ($lowStock ? 'text-warning fw-semibold' : '') ?>">
                            <?= (int)$p['stock_quantity'] ?>
                        </span>
                        <span class="tbl-sub d-block">alert: <?= (int)$p['low_stock_level'] ?></span>
                    </td>
                    <td><?= admin_active_badge($p['is_active']) ?></td>
                    <td>
                        <form method="post" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle_featured">
                            <input type="hidden" name="id" value="<?= (int)$p['product_id'] ?>">
                            <input type="hidden" name="return_qs" value="<?= e($returnQs) ?>">
                            <button type="submit" class="btn btn-link p-0 border-0 <?= $p['is_featured'] ? 'text-warning' : 'text-secondary opacity-50' ?>"
                                    title="Toggle homepage featured">
                                <i class="<?= $p['is_featured'] ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                            </button>
                        </form>
                    </td>
                    <td>
                        <div class="tbl-actions">
                            <a class="icon-btn" href="<?= e(url('product-details.php?slug=' . urlencode($p['slug']))) ?>" target="_blank" rel="noopener" title="View on store"><i class="fa-regular fa-eye"></i></a>
                            <a class="icon-btn teal" href="<?= e(admin_url('edit-product.php?id=' . (int)$p['product_id'])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                            <form method="post" class="m-0" data-confirm="<?= $p['is_active'] ? 'Deactivate' : 'Activate' ?> &quot;<?= e($p['product_name']) ?>&quot;?">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="id" value="<?= (int)$p['product_id'] ?>">
                                <input type="hidden" name="return_qs" value="<?= e($returnQs) ?>">
                                <button type="submit" class="icon-btn" title="<?= $p['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                    <i class="fa-solid <?= $p['is_active'] ? 'fa-toggle-on text-success' : 'fa-toggle-off' ?>"></i>
                                </button>
                            </form>
                            <form method="post" class="m-0" data-confirm="Permanently delete &quot;<?= e($p['product_name']) ?>&quot;? This cannot be undone.">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$p['product_id'] ?>">
                                <input type="hidden" name="return_qs" value="<?= e($returnQs) ?>">
                                <button type="submit" class="icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3">
        <span class="tbl-sub">Showing <?= $offset + 1 ?>–<?= $offset + count($products) ?> of <?= number_format($total) ?></span>
        <?= admin_pager($total, $perPage, $page, $baseUrl, $returnParams) ?>
    </div>
    <?php else: ?>
        <div class="admin-empty">
            <i class="fa-solid fa-box-open"></i>
            <h4>No products found</h4>
            <p>Try clearing the filters or add your first product to the catalogue.</p>
            <a href="<?= e(admin_url('add-product.php')) ?>" class="btn-mc"><i class="fa-solid fa-plus"></i> Add Product</a>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
