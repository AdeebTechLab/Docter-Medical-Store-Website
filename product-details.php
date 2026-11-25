<?php
/**
 * File:   medicare/product-details.php
 * Role:   Public product page. Accepts ?id= or ?slug=, shows gallery, pricing,
 *         stock, tabs and related products.
 */
require_once __DIR__ . '/includes/init.php';

$id   = (int)get_str('id');
$slug = get_str('slug');

$sql = 'SELECT p.*, c.category_name, c.slug AS category_slug
        FROM products p JOIN categories c ON c.category_id = p.category_id
        WHERE p.is_active = 1';
$params = [];
if ($id > 0) {
    $sql .= ' AND p.product_id = ?';
    $params[] = $id;
} elseif ($slug !== '') {
    $sql .= ' AND p.slug = ?';
    $params[] = $slug;
} else {
    $sql .= ' AND 1 = 0';
}
$sql .= ' LIMIT 1';
$st = db()->prepare($sql);
$st->execute($params);
$product = $st->fetch();

$notFound = !$product;
if ($product && $product['expiry_date'] && $product['expiry_date'] < date('Y-m-d')) {
    /* Expired products stay visible but cannot be bought. */
    $product['expired'] = true;
}

$gallery = [];
$related = [];
if ($product) {
    $g = db()->prepare('SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order, image_id');
    $g->execute([(int)$product['product_id']]);
    $gallery = $g->fetchAll(PDO::FETCH_COLUMN);

    $r = db()->prepare('SELECT * FROM products
                        WHERE category_id = ? AND product_id <> ? AND is_active = 1
                          AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                        ORDER BY is_featured DESC, product_id DESC LIMIT 4');
    $r->execute([(int)$product['category_id'], (int)$product['product_id']]);
    $related = $r->fetchAll();
}

$pageTitle = $notFound ? 'Product Not Found' : $product['product_name'];
$wishIds   = wishlist_ids();
require __DIR__ . '/includes/header.php';

if ($notFound): ?>
    <div class="container py-5">
        <div class="empty-state">
            <i class="fa-solid fa-pills"></i>
            <h4>Product not found</h4>
            <p>This product may have been removed or is no longer available.</p>
            <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-pills"></i> Browse Products</a>
        </div>
    </div>
<?php require __DIR__ . '/includes/footer.php'; exit; endif;

$price      = effective_price($product);
$pct        = discount_percent($product);
$stock      = (int)$product['stock_quantity'];
$expired    = !empty($product['expired']);
$low        = $stock > 0 && $stock <= (int)$product['low_stock_level'];
$inWish     = in_array((int)$product['product_id'], $wishIds, true);
$mainImage  = product_image($product['main_image']);
$thumbnails = [];
foreach ($gallery as $file) {
    $thumbnails[] = product_image($file);
}
$allImages = array_values(array_unique(array_merge([$mainImage], $thumbnails)));
?>
<section class="page-banner">
    <div class="container">
        <h1><?= e($product['product_name']) ?></h1>
        <div class="crumbs">
            <a href="<?= e(url('index.php')) ?>">Home</a> /
            <a href="<?= e(url('products.php')) ?>">Products</a> /
            <a href="<?= e(url('products.php?category=' . urlencode($product['category_slug']))) ?>"><?= e($product['category_name']) ?></a> /
            <?= e($product['product_name']) ?>
        </div>
    </div>
</section>

<div class="container pb-5">
    <div class="row g-4">
        <!-- ================= GALLERY ================= -->
        <div class="col-lg-5">
            <div class="pd-gallery">
                <div class="pd-main">
                    <?php if ($pct > 0): ?><span class="pc-badge">-<?= $pct ?>%</span><?php endif; ?>
                                        <img id="pdMainImage" src="<?= e($allImages[0]) ?>" alt="<?= e($product['product_name']) ?>">
                </div>
                <?php if (count($allImages) > 1): ?>
                    <div class="pd-thumbs">
                        <?php foreach ($allImages as $i => $img): ?>
                            <button type="button" class="pd-thumb <?= $i === 0 ? 'active' : '' ?>" data-src="<?= e($img) ?>" aria-label="View image <?= $i + 1 ?>">
                                <img src="<?= e($img) ?>" alt="">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="pd-trust">
                <div><i class="fa-solid fa-shield-halved"></i><span>100% Genuine</span></div>
                <div><i class="fa-solid fa-truck-fast"></i><span>Fast Delivery</span></div>
                <div><i class="fa-solid fa-rotate-left"></i><span>Easy Returns</span></div>
            </div>
        </div>

        <!-- ================= INFO ================= -->
        <div class="col-lg-7">
            <div class="pd-info">
                <span class="pd-cat"><i class="fa-solid fa-tag"></i> <?= e($product['category_name']) ?></span>
                <h2 class="pd-name"><?= e($product['product_name']) ?></h2>
                <?php if ($product['manufacturer']): ?>
                    <p class="pd-brand">by <strong><?= e($product['manufacturer']) ?></strong></p>
                <?php endif; ?>

                <div class="pd-rating">
                    <span class="stars"><i class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i></span>
                    <span class="pd-sku">SKU: <?= e($product['sku']) ?></span>
                </div>

                <?php if ($product['short_description']): ?>
                    <p class="pd-short"><?= e($product['short_description']) ?></p>
                <?php endif; ?>

                <div class="pd-price-row">
                    <span class="pd-price"><?= e(money($price)) ?></span>
                    <?php if ($pct > 0): ?>
                        <span class="pd-old"><?= e(money($product['price'])) ?></span>
                        <span class="pd-save">Save <?= e(money((float)$product['price'] - $price)) ?></span>
                    <?php endif; ?>
                </div>

                <div class="pd-meta">
                    <?php if ($product['pack_size']): ?><span><i class="fa-solid fa-box"></i> <?= e($product['pack_size']) ?></span><?php endif; ?>
                    <?php if ($product['expiry_date']): ?><span><i class="fa-regular fa-calendar"></i> Expires <?= date('M Y', strtotime($product['expiry_date'])) ?></span><?php endif; ?>
                    <span>
                        <?php if ($expired): ?><span class="text-danger"><i class="fa-solid fa-ban"></i> Expired</span>
                        <?php elseif ($stock < 1): ?><span class="text-danger"><i class="fa-solid fa-circle-xmark"></i> Out of stock</span>
                        <?php elseif ($low): ?><span class="text-warning"><i class="fa-solid fa-circle-exclamation"></i> Only <?= $stock ?> left</span>
                        <?php else: ?><span class="text-success"><i class="fa-solid fa-circle-check"></i> In stock</span><?php endif; ?>
                    </span>
                </div>

                <?php if (!$expired && $stock > 0): ?>
                    <div class="pd-buy">
                        <div class="pd-qty">
                            <button type="button" class="qty-minus" aria-label="Decrease">−</button>
                            <input type="number" id="pdQty" value="1" min="1" max="<?= min(20, $stock) ?>" aria-label="Quantity">
                            <button type="button" class="qty-plus" aria-label="Increase">+</button>
                        </div>
                        <button class="btn-cart js-add-to-cart pd-add" data-id="<?= (int)$product['product_id'] ?>" data-qty="1">
                            <i class="fa-solid fa-cart-shopping"></i> Add to Cart
                        </button>
                        <button type="button" class="pd-wish js-wishlist <?= $inWish ? 'active' : '' ?>" data-id="<?= (int)$product['product_id'] ?>" aria-label="Wishlist">
                            <i class="<?= $inWish ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                        </button>
                    </div>
                <?php else: ?>
                    <button class="btn-cart pd-add" disabled><i class="fa-solid fa-box-open"></i> Currently Unavailable</button>
                <?php endif; ?>

                <div class="pd-delivery">
                    <div><i class="fa-solid fa-truck-fast"></i><span>Free delivery on orders above <?= e(money(setting('free_delivery_threshold', 3000))) ?></span></div>
                    <div><i class="fa-solid fa-money-bill-wave"></i><span>Cash on Delivery available</span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= TABS ================= -->
    <div class="pd-tabs mt-4">
        <ul class="nav nav-tabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-desc" type="button">Description</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-ing" type="button">Ingredients</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-use" type="button">How to Use</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-del" type="button">Delivery &amp; Returns</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="tab-desc">
                <p><?= nl2br(e($product['description'] ?: $product['short_description'] ?: 'Description coming soon.')) ?></p>
            </div>
            <div class="tab-pane fade" id="tab-ing">
                <p><?= nl2br(e($product['ingredients'] ?: 'Ingredient information is not available for this product.')) ?></p>
            </div>
            <div class="tab-pane fade" id="tab-use">
                <p><?= nl2br(e($product['usage_info'] ?: 'Please follow the advice of your doctor or pharmacist.')) ?></p>
            </div>
            <div class="tab-pane fade" id="tab-del">
                <p>Orders are delivered within 1–3 working days in major cities. Cash on Delivery is available nationwide. Unopened items can be returned within 7 days.</p>
            </div>
        </div>
    </div>

    <?php if ($related): ?>
        <div class="section-title mt-5"><h2>Related Products</h2></div>
        <div class="row g-3 g-md-4">
            <?php foreach ($related as $rp): ?>
                <div class="col-6 col-md-3"><?php render_product_card($rp, $wishIds); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var qty = document.getElementById('pdQty');
    var add = document.querySelector('.pd-add');
    function sync() {
        if (!qty) return;
        var v = parseInt(qty.value, 10) || 1;
        var max = parseInt(qty.max, 10) || 20;
        v = Math.max(1, Math.min(v, max));
        qty.value = v;
        if (add) add.setAttribute('data-qty', v);
    }
    if (qty) {
        qty.addEventListener('input', sync);
        document.querySelector('.qty-minus')?.addEventListener('click', function () { qty.value = (parseInt(qty.value, 10) || 1) - 1; sync(); });
        document.querySelector('.qty-plus')?.addEventListener('click', function () { qty.value = (parseInt(qty.value, 10) || 1) + 1; sync(); });
    }
    document.querySelectorAll('.pd-thumb').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var main = document.getElementById('pdMainImage');
            if (main) main.src = btn.getAttribute('data-src');
            document.querySelectorAll('.pd-thumb').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
        });
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
