<?php
/**
 * File:   medicare/products.php
 * Role:   Product listing with search, category / price / availability /
 *         offers filters, sorting and pagination.
 *
 * URL parameters (all optional, all validated below):
 *   search, category (slug), min_price, max_price, availability=in_stock,
 *   sort = newest | price_asc | price_desc | popular | name,  page
 *
 * Uses: includes/init.php (db(), helpers), render_product_card(), wishlist_ids(),
 *       get_categories(). Tables read: products, categories, order_items, orders.
 */
require_once __DIR__ . '/includes/init.php';

const PRODUCTS_PER_PAGE = 12;

/* ------------------------------------------------------------------ 1. read + validate input */
function clean_price(string $v): string
{
    if ($v === '' || !is_numeric($v)) return '';
    $f = (float)$v;
    if ($f < 0 || $f > 9999999) return '';
    return rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
}

$search   = mb_substr(get_str('search'), 0, 100);
$catSlug  = get_str('category');
$minPrice = clean_price(get_str('min_price'));
$maxPrice = clean_price(get_str('max_price'));
if ($minPrice !== '' && $maxPrice !== '' && (float)$minPrice > (float)$maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
}
$inStock  = get_str('availability') === 'in_stock' ? 'in_stock' : '';
$offers   = get_str('offers') !== '' && get_str('offers') !== '0' ? '1' : '';
$featured = get_str('featured') !== '' && get_str('featured') !== '0' ? '1' : '';
$page     = max(1, (int)get_str('page'));

$sortOptions = [
    'newest'     => 'Newest First',
    'price_asc'  => 'Price: Low to High',
    'price_desc' => 'Price: High to Low',
    'popular'    => 'Most Popular',
    'name'       => 'Name: A to Z',
];
$sort = get_str('sort');
if (!isset($sortOptions[$sort])) $sort = 'newest';

$categories = get_categories();
$catBySlug  = [];
foreach ($categories as $c) $catBySlug[$c['slug']] = $c;
$activeCat  = ($catSlug !== '' && isset($catBySlug[$catSlug])) ? $catBySlug[$catSlug] : null;
$catInvalid = ($catSlug !== '' && !$activeCat);

/* ------------------------------------------------------------------ 2. build the SQL (prepared) */
// Price the customer actually pays (discount only counts when it is a real reduction)
$priceExpr = 'CASE WHEN p.discount_price IS NOT NULL AND p.discount_price > 0 AND p.discount_price < p.price
                   THEN p.discount_price ELSE p.price END';

$where  = ['p.is_active = 1', '(p.expiry_date IS NULL OR p.expiry_date >= CURDATE())'];
$params = [];

// Search: every word must appear in name, manufacturer, description or short description
if ($search !== '') {
    $words = array_slice(preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY), 0, 5);
    foreach ($words as $i => $w) {
        $like  = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%';
        $parts = [];
        foreach (['product_name', 'manufacturer', 'description', 'short_description'] as $j => $col) {
            $key = ":s{$i}_{$j}";                       // unique name per use (native prepares)
            $parts[]      = "p.$col LIKE $key";
            $params[$key] = $like;
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }
}
if ($catInvalid)  { $where[] = '1 = 0'; }
if ($activeCat)   { $where[] = 'p.category_id = :cat';  $params[':cat'] = (int)$activeCat['category_id']; }
if ($minPrice !== '') { $where[] = "($priceExpr) >= :minp"; $params[':minp'] = $minPrice; }
if ($maxPrice !== '') { $where[] = "($priceExpr) <= :maxp"; $params[':maxp'] = $maxPrice; }
if ($inStock !== '')  { $where[] = 'p.stock_quantity > 0'; }
if ($offers !== '')   { $where[] = 'p.discount_price IS NOT NULL AND p.discount_price > 0 AND p.discount_price < p.price'; }
if ($featured !== '') { $where[] = 'p.is_featured = 1'; }
$whereSql = implode(' AND ', $where);

// Popularity = units sold in non-cancelled orders
$popularExpr = "(SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi
                 JOIN orders o ON o.order_id = oi.order_id
                 WHERE oi.product_id = p.product_id AND o.order_status <> 'cancelled')";
$orderMap = [
    'newest'     => 'p.created_at DESC, p.product_id DESC',
    'price_asc'  => "$priceExpr ASC, p.product_id ASC",
    'price_desc' => "$priceExpr DESC, p.product_id ASC",
    'popular'    => "$popularExpr DESC, p.product_id DESC",
    'name'       => 'p.product_name ASC',
];
$orderSql = $orderMap[$sort];

function bind_all(PDOStatement $st, array $params): void
{
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
}

$st = db()->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
bind_all($st, $params);
$st->execute();
$total = (int)$st->fetchColumn();

$totalPages = max(1, (int)ceil($total / PRODUCTS_PER_PAGE));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * PRODUCTS_PER_PAGE;

$st = db()->prepare("SELECT p.* FROM products p WHERE $whereSql ORDER BY $orderSql LIMIT :lim OFFSET :off");
bind_all($st, $params);
$st->bindValue(':lim', PRODUCTS_PER_PAGE, PDO::PARAM_INT);
$st->bindValue(':off', $offset, PDO::PARAM_INT);
$st->execute();
$products = $st->fetchAll();

// Product counts per category for the sidebar (all purchasable products)
$catCounts = [];
foreach (db()->query('SELECT category_id, COUNT(*) AS c FROM products
                      WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                      GROUP BY category_id') as $r) {
    $catCounts[(int)$r['category_id']] = (int)$r['c'];
}
$allCount = array_sum($catCounts);
$wishIds  = wishlist_ids();

/* ------------------------------------------------------------------ 3. URL helper + headings */
$state = [
    'search' => $search, 'category' => $activeCat ? $catSlug : '', 'min_price' => $minPrice,
    'max_price' => $maxPrice, 'availability' => $inStock, 'offers' => $offers,
    'featured' => $featured, 'sort' => ($sort !== 'newest' ? $sort : ''),
];
/** Builds products.php?... from the current state, with overrides. Empty values are dropped. */
$qs = function (array $override = []) use ($state): string {
    $q = array_merge($state, ['page' => ''], $override);
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null);
    return url('products.php') . ($q ? '?' . http_build_query($q) : '');
};

if ($search !== '')      $heading = 'Search results for "' . $search . '"';
elseif ($activeCat)      $heading = $activeCat['category_name'];
elseif ($offers !== '')  $heading = 'Special Offers';
elseif ($featured !== '')$heading = 'Featured Products';
elseif ($catInvalid)     $heading = 'Category not found';
else                     $heading = 'All Products';

// Removable "chips" for the active filters
$chips = [];
if ($search !== '')        $chips[] = ['Search: ' . $search, $qs(['search' => ''])];
if ($activeCat)            $chips[] = [$activeCat['category_name'], $qs(['category' => ''])];
if ($minPrice !== '' || $maxPrice !== '') {
    $label = $minPrice !== '' && $maxPrice !== '' ? money($minPrice) . ' - ' . money($maxPrice)
           : ($minPrice !== '' ? 'From ' . money($minPrice) : 'Up to ' . money($maxPrice));
    $chips[] = [$label, $qs(['min_price' => '', 'max_price' => ''])];
}
if ($inStock !== '')       $chips[] = ['In stock only', $qs(['availability' => ''])];
if ($offers !== '')        $chips[] = ['On offer', $qs(['offers' => ''])];
if ($featured !== '')      $chips[] = ['Featured', $qs(['featured' => ''])];

$pageTitle = $heading;
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <h1><?= e($heading) ?></h1>
        <div class="crumbs">
            <a href="<?= e(url('index.php')) ?>">Home</a> /
            <?php if ($activeCat): ?><a href="<?= e(url('products.php')) ?>">Products</a> / <?= e($activeCat['category_name']) ?>
            <?php else: ?>Products<?php endif; ?>
        </div>
    </div>
</section>

<div class="container pb-4">
    <div class="row g-4">

        <!-- ============ FILTER SIDEBAR ============ -->
        <aside class="col-lg-3">
            <button class="btn-filter-toggle d-lg-none" type="button" data-bs-toggle="collapse"
                    data-bs-target="#filterPanel" aria-expanded="false" aria-controls="filterPanel">
                <i class="fa-solid fa-sliders"></i> Filters<?= $chips ? ' (' . count($chips) . ')' : '' ?>
            </button>

            <div class="collapse d-lg-block" id="filterPanel">
                <form method="get" action="<?= e(url('products.php')) ?>" id="filterForm" class="filter-card">
                    <?php if ($featured !== ''): ?><input type="hidden" name="featured" value="1"><?php endif; ?>

                    <div class="filter-group">
                        <h6 class="filter-title">Search</h6>
                        <input type="text" name="search" value="<?= e($search) ?>" maxlength="100"
                               class="form-control filter-input" placeholder="Name, manufacturer...">
                    </div>

                    <div class="filter-group">
                        <h6 class="filter-title">Categories</h6>
                        <label class="filter-option">
                            <input type="radio" name="category" value="" <?= !$activeCat ? 'checked' : '' ?>>
                            <span>All Categories</span><em><?= $allCount ?></em>
                        </label>
                        <?php foreach ($categories as $c): ?>
                            <label class="filter-option">
                                <input type="radio" name="category" value="<?= e($c['slug']) ?>"
                                       <?= ($activeCat && $activeCat['slug'] === $c['slug']) ? 'checked' : '' ?>>
                                <span><?= e($c['category_name']) ?></span>
                                <em><?= (int)($catCounts[(int)$c['category_id']] ?? 0) ?></em>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="filter-group">
                        <h6 class="filter-title">Price Range (<?= e(setting('currency_symbol', 'PKR')) ?>)</h6>
                        <div class="d-flex align-items-center gap-2">
                            <input type="number" name="min_price" min="0" step="any" value="<?= e($minPrice) ?>" class="form-control filter-input" placeholder="Min">
                            <span>&ndash;</span>
                            <input type="number" name="max_price" min="0" step="any" value="<?= e($maxPrice) ?>" class="form-control filter-input" placeholder="Max">
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6 class="filter-title">Availability</h6>
                        <label class="filter-option">
                            <input type="checkbox" name="availability" value="in_stock" <?= $inStock ? 'checked' : '' ?>>
                            <span>In stock only</span>
                        </label>
                        <label class="filter-option">
                            <input type="checkbox" name="offers" value="1" <?= $offers ? 'checked' : '' ?>>
                            <span>On offer / discounted</span>
                        </label>
                    </div>

                    <button type="submit" class="btn-apply"><i class="fa-solid fa-filter"></i> Apply Filters</button>
                    <a href="<?= e(url('products.php')) ?>" class="btn-clear">Clear all</a>
                </form>
            </div>
        </aside>

        <!-- ============ PRODUCT AREA ============ -->
        <div class="col-lg-9">
            <div class="shop-toolbar">
                <div class="result-count">
                    <?php if ($total > 0): ?>
                        Showing <b><?= $offset + 1 ?>&ndash;<?= $offset + count($products) ?></b> of <b><?= $total ?></b> product<?= $total === 1 ? '' : 's' ?>
                    <?php else: ?>0 products found<?php endif; ?>
                </div>
                <div class="sort-wrap">
                    <label for="sortSelect">Sort by</label>
                    <select id="sortSelect" name="sort" form="filterForm" class="form-select sort-select" onchange="this.form.submit()">
                        <?php foreach ($sortOptions as $val => $label): ?>
                            <option value="<?= e($val) ?>" <?= $sort === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($chips): ?>
                <div class="chip-row">
                    <?php foreach ($chips as [$label, $removeUrl]): ?>
                        <a class="chip" href="<?= e($removeUrl) ?>"><?= e($label) ?> <i class="fa-solid fa-xmark"></i></a>
                    <?php endforeach; ?>
                    <a class="chip-clear" href="<?= e(url('products.php')) ?>">Clear all</a>
                </div>
            <?php endif; ?>

            <?php if ($products): ?>
                <div class="row g-3 g-md-4">
                    <?php foreach ($products as $p): ?>
                        <div class="col-6 col-md-4 col-xl-3"><?php render_product_card($p, $wishIds, true); ?></div>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1):
                    $from = max(1, $page - 2);
                    $to   = min($totalPages, $page + 2); ?>
                    <nav class="mt-4" aria-label="Product pages">
                        <ul class="pagination mc-pagination justify-content-center flex-wrap">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e($qs(['page' => $page - 1 > 1 ? $page - 1 : ''])) ?>" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></a>
                            </li>
                            <?php if ($from > 1): ?>
                                <li class="page-item"><a class="page-link" href="<?= e($qs()) ?>">1</a></li>
                                <?php if ($from > 2): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                            <?php endif; ?>
                            <?php for ($i = $from; $i <= $to; $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e($qs(['page' => $i > 1 ? $i : ''])) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($to < $totalPages): ?>
                                <?php if ($to < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                                <li class="page-item"><a class="page-link" href="<?= e($qs(['page' => $totalPages])) ?>"><?= $totalPages ?></a></li>
                            <?php endif; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e($qs(['page' => $page + 1])) ?>" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>

            <?php else: ?>
                <div class="empty-state">
                    <i class="fa-solid fa-magnifying-glass-minus"></i>
                    <h4><?= $catInvalid ? 'That category does not exist' : 'No products found' ?></h4>
                    <p>
                        <?= $catInvalid
                            ? 'Please choose a category from the list on the left.'
                            : 'We could not find anything matching your search or filters. Try different keywords, widen the price range or clear the filters.' ?>
                    </p>
                    <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-rotate-left"></i> Clear filters</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
