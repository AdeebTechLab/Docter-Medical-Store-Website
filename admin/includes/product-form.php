<?php
/**
 * File:   medicare/admin/includes/product-form.php
 * Role:   Shared add/edit product controller + form.
 *         Called by add-product.php ($productId = 0) and
 *         edit-product.php ($productId = <id>).
 */
require_once __DIR__ . '/auth.php';

$isEdit    = !empty($productId);
$adminTitle    = $isEdit ? 'Edit Product' : 'Add Product';
$adminSubtitle = $isEdit ? 'Update the product details, pricing, images and stock.' : 'Create a new product for the storefront.';
$adminActive   = 'products';

$categories = db()->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
if (!$categories) {
    admin_flash('warning', 'Create a category before adding products.');
    admin_redirect('categories.php');
}

$product = [
    'product_id' => 0, 'category_id' => (int)$categories[0]['category_id'],
    'product_name' => '', 'pack_size' => '', 'slug' => '', 'sku' => '', 'manufacturer' => '',
    'short_description' => '', 'description' => '', 'ingredients' => '', 'usage_info' => '',
    'price' => '', 'discount_price' => '', 'stock_quantity' => 0, 'low_stock_level' => 10,
    'expiry_date' => '', 'main_image' => null,
    'is_featured' => 0, 'is_active' => 1,
];
$gallery = [];
$errors  = [];

if ($isEdit) {
    $st = db()->prepare('SELECT * FROM products WHERE product_id = ? LIMIT 1');
    $st->execute([$productId]);
    $found = $st->fetch();
    if (!$found) {
        admin_flash('danger', 'That product does not exist.');
        admin_redirect('products.php');
    }
    $product = $found;
    $product['expiry_date'] = $found['expiry_date'] ?: '';

    $g = db()->prepare('SELECT image_id, image_path FROM product_images WHERE product_id = ? ORDER BY sort_order, image_id');
    $g->execute([$productId]);
    $gallery = $g->fetchAll();
}

/* Forward-declared image error from the upload helper. */
$uploadError = null;

/* ------------------------------------------------------------------- POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();

    $oldStock = (int)($product['stock_quantity'] ?? 0);
    $oldImage = $product['main_image'] ?? null;

    /* Text fields */
    $product['product_name']     = mb_substr(post_str('product_name'), 0, 150);
    $product['category_id']      = (int)post_str('category_id');
    $product['pack_size']        = mb_substr(post_str('pack_size'), 0, 60);
    $product['manufacturer']     = mb_substr(post_str('manufacturer'), 0, 120);
    $product['sku']              = mb_substr(strtoupper(post_str('sku')), 0, 40);
    $product['short_description']= mb_substr(post_str('short_description'), 0, 255);
    $product['description']      = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 5000);
    $product['ingredients']      = mb_substr(trim((string)($_POST['ingredients'] ?? '')), 0, 3000);
    $product['usage_info']       = mb_substr(trim((string)($_POST['usage_info'] ?? '')), 0, 3000);
    $product['price']            = post_str('price');
    $product['discount_price']   = post_str('discount_price');
    $product['stock_quantity']   = post_str('stock_quantity');
    $product['low_stock_level']  = post_str('low_stock_level');
    $product['expiry_date']      = post_str('expiry_date');
    $product['is_featured']      = isset($_POST['is_featured']) ? 1 : 0;
    $product['is_active']        = isset($_POST['is_active']) ? 1 : 0;

    /* Validation */
    if ($product['product_name'] === '') {
        $errors[] = 'Product name is required.';
    }
    $catExists = false;
    foreach ($categories as $c) {
        if ((int)$c['category_id'] === (int)$product['category_id']) { $catExists = true; break; }
    }
    if (!$catExists) {
        $errors[] = 'Please choose a valid category.';
    }
    if ($product['sku'] === '') {
        $errors[] = 'SKU is required.';
    } elseif (!preg_match('/^[A-Z0-9_-]{2,40}$/', $product['sku'])) {
        $errors[] = 'SKU may only contain letters, numbers, hyphens and underscores.';
    }
    if (!is_numeric($product['price']) || (float)$product['price'] < 0) {
        $errors[] = 'Enter a valid product price.';
    }
    if ($product['discount_price'] !== '') {
        if (!is_numeric($product['discount_price']) || (float)$product['discount_price'] <= 0) {
            $errors[] = 'The discount price must be a positive number or left empty.';
        } elseif (is_numeric($product['price']) && (float)$product['discount_price'] >= (float)$product['price']) {
            $errors[] = 'The discount price must be lower than the regular price.';
        }
    }
    if (!preg_match('/^\d+$/', (string)$product['stock_quantity'])) {
        $errors[] = 'Stock quantity must be a whole number (0 or more).';
    }
    if (!preg_match('/^\d+$/', (string)$product['low_stock_level'])) {
        $errors[] = 'Low-stock alert level must be a whole number (0 or more).';
    }
    if ($product['expiry_date'] !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $product['expiry_date']);
        if (!$d || $d->format('Y-m-d') !== $product['expiry_date']) {
            $errors[] = 'Expiry date must be a valid date.';
            $product['expiry_date'] = '';
        }
    }

    /* Unique SKU */
    if (!$errors) {
        $st = db()->prepare('SELECT product_id FROM products WHERE sku = ? AND product_id <> ?');
        $st->execute([$product['sku'], (int)$product['product_id']]);
        if ($st->fetchColumn()) {
            $errors[] = 'That SKU is already used by another product.';
        }
    }

    /* Slug (auto from name, always unique) */
    $baseSlug = admin_slugify(post_str('slug') !== '' ? post_str('slug') : $product['product_name']);
    if ($baseSlug === '') {
        $baseSlug = 'product';
    }
    $slug = $baseSlug;
    $n    = 2;
    while (true) {
        $st = db()->prepare('SELECT product_id FROM products WHERE slug = ? AND product_id <> ?');
        $st->execute([$slug, (int)$product['product_id']]);
        if (!$st->fetchColumn()) break;
        $slug = $baseSlug . '-' . $n++;
    }
    $product['slug'] = $slug;

    /* Main image upload */
    $newImage = admin_upload_image('main_image', 'products', $uploadError);
    if ($uploadError !== null) {
        $errors[] = $uploadError;
    }
    if ($newImage !== null) {
        $product['main_image'] = $newImage;
    }

    /* Gallery uploads */
    $galleryErrors = [];
    $newGallery = admin_upload_gallery('gallery', 'products', $galleryErrors);
    if ($galleryErrors) {
        $errors = array_merge($errors, $galleryErrors);
    }

    if (!$errors) {
        try {
            db()->beginTransaction();

            $fields = [
                'category_id' => (int)$product['category_id'],
                'product_name' => $product['product_name'],
                'pack_size' => $product['pack_size'] !== '' ? $product['pack_size'] : null,
                'slug' => $product['slug'],
                'sku' => $product['sku'],
                'manufacturer' => $product['manufacturer'] !== '' ? $product['manufacturer'] : null,
                'short_description' => $product['short_description'] !== '' ? $product['short_description'] : null,
                'description' => $product['description'] !== '' ? $product['description'] : null,
                'ingredients' => $product['ingredients'] !== '' ? $product['ingredients'] : null,
                'usage_info' => $product['usage_info'] !== '' ? $product['usage_info'] : null,
                'price' => number_format((float)$product['price'], 2, '.', ''),
                'discount_price' => $product['discount_price'] !== '' ? number_format((float)$product['discount_price'], 2, '.', '') : null,
                'stock_quantity' => (int)$product['stock_quantity'],
                'low_stock_level' => (int)$product['low_stock_level'],
                'expiry_date' => $product['expiry_date'] !== '' ? $product['expiry_date'] : null,
                'main_image' => $product['main_image'],
                'is_featured' => (int)$product['is_featured'],
                'is_active' => (int)$product['is_active'],
            ];

            if ($isEdit) {
                $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
                $st = db()->prepare("UPDATE products SET $set WHERE product_id = :pid");
                $fields['pid'] = (int)$product['product_id'];
                $st->execute($fields);
                $savedId = (int)$product['product_id'];
                if ((int)$product['stock_quantity'] !== $oldStock) {
                    $diff = (int)$product['stock_quantity'] - $oldStock;
                    admin_log_inventory($savedId, 'adjustment', $diff, (int)$product['stock_quantity'],
                        'ADMIN-EDIT', 'Stock updated from the product form');
                }
            } else {
                $cols = implode(', ', array_keys($fields));
                $ph   = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $st = db()->prepare("INSERT INTO products ($cols) VALUES ($ph)");
                $st->execute($fields);
                $savedId = (int)db()->lastInsertId();
                if ((int)$product['stock_quantity'] > 0) {
                    admin_log_inventory($savedId, 'purchase', (int)$product['stock_quantity'],
                        (int)$product['stock_quantity'], 'NEW-PRODUCT', 'Initial stock on product creation');
                }
            }

            /* Remove selected gallery images */
            $removeIds = array_map('intval', (array)($_POST['remove_gallery'] ?? []));
            if ($removeIds) {
                foreach ($gallery as $g) {
                    if (in_array((int)$g['image_id'], $removeIds, true)) {
                        db()->prepare('DELETE FROM product_images WHERE image_id = ? AND product_id = ?')
                            ->execute([(int)$g['image_id'], $savedId]);
                        admin_delete_upload('products', $g['image_path']);
                    }
                }
            }

            /* New gallery rows */
            if ($newGallery) {
                $maxSort = (int)db()->query("SELECT COALESCE(MAX(sort_order),0) FROM product_images WHERE product_id = " . $savedId)->fetchColumn();
                $ins = db()->prepare('INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)');
                foreach ($newGallery as $i => $img) {
                    $ins->execute([$savedId, $img, $maxSort + $i + 1]);
                }
            }

            db()->commit();

            /* Old main image replaced: remove file only after the DB commit. */
            if ($newImage !== null && $oldImage && $oldImage !== $newImage) {
                admin_delete_upload('products', $oldImage);
            }

            admin_flash('success', $isEdit
                ? '"' . $product['product_name'] . '" was updated. Storefront changes are live.'
                : '"' . $product['product_name'] . '" was added to the catalogue.');
            admin_redirect('products.php');
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            if ($newImage) admin_delete_upload('products', $newImage);
            foreach ($newGallery as $img) admin_delete_upload('products', $img);
            $errors[] = 'The product could not be saved. Please check the SKU/slug and try again.';
        }
    } else {
        /* Discard files uploaded during a failed validation attempt. */
        if ($newImage) admin_delete_upload('products', $newImage);
        foreach ($newGallery as $img) admin_delete_upload('products', $img);
        $product['main_image'] = $oldImage;
    }
}

require __DIR__ . '/header.php';
?>

<form method="post" action="" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1"><i class="fa-solid fa-circle-exclamation me-1"></i>Please fix the following:</div>
            <ul class="mb-0 ps-3">
                <?php foreach (array_unique($errors) as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- ============ MAIN COLUMN ============ -->
        <div class="col-lg-8">
            <div class="mc-card mb-3">
                <div class="mc-card-head"><h2>Basic Information</h2></div>
                <div class="mc-card-body">
                    <div class="mb-3">
                        <label class="mc-label" for="product_name">Product name <span class="req">*</span></label>
                        <input type="text" class="mc-input" id="product_name" name="product_name" maxlength="150"
                               value="<?= e($product['product_name']) ?>" required placeholder="e.g. Paracetamol 500mg">
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="mc-label" for="sku">SKU / Product code <span class="req">*</span></label>
                            <input type="text" class="mc-input" id="sku" name="sku" maxlength="40"
                                   value="<?= e($product['sku']) ?>" required placeholder="MED-001">
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="manufacturer">Brand / Manufacturer</label>
                            <input type="text" class="mc-input" id="manufacturer" name="manufacturer" maxlength="120"
                                   value="<?= e($product['manufacturer']) ?>" placeholder="e.g. GSK Pakistan">
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="pack_size">Pack size</label>
                            <input type="text" class="mc-input" id="pack_size" name="pack_size" maxlength="60"
                                   value="<?= e($product['pack_size']) ?>" placeholder="e.g. 20 Tablets">
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="slug">URL slug <span class="mc-help d-inline">(auto if empty)</span></label>
                            <input type="text" class="mc-input" id="slug" name="slug" maxlength="170"
                                   value="<?= e($product['slug']) ?>" placeholder="paracetamol-500mg">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="mc-label" for="short_description">Short description <span class="mc-help d-inline">(shown on cards, max 255)</span></label>
                        <input type="text" class="mc-input" id="short_description" name="short_description" maxlength="255"
                               value="<?= e($product['short_description']) ?>">
                    </div>

                    <div class="mt-3">
                        <label class="mc-label" for="description">Full description</label>
                        <textarea class="mc-textarea" id="description" name="description" rows="5"><?= e($product['description']) ?></textarea>
                    </div>

                    <div class="row g-3 mt-0">
                        <div class="col-md-6">
                            <label class="mc-label" for="ingredients">Ingredients / composition</label>
                            <textarea class="mc-textarea" id="ingredients" name="ingredients" rows="4"><?= e($product['ingredients']) ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="usage_info">Dosage / usage instructions</label>
                            <textarea class="mc-textarea" id="usage_info" name="usage_info" rows="4"><?= e($product['usage_info']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mc-card">
                <div class="mc-card-head">
                    <div><h2>Product Images</h2><p>JPG, PNG, WEBP or GIF &middot; max 3 MB each</p></div>
                </div>
                <div class="mc-card-body">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <label class="mc-label">Main image</label>
                            <img id="mainPreview" class="image-preview mb-2"
                                 src="<?= e(product_image($product['main_image'])) ?>" alt="Main image preview">
                            <input type="file" class="mc-input" name="main_image" accept="image/jpeg,image/png,image/webp,image/gif"
                                   data-preview="#mainPreview">
                            <div class="mc-help">Replacing this image deletes the old upload.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="mc-label">Gallery images (multiple allowed)</label>
                            <input type="file" class="mc-input" name="gallery[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                            <?php if ($gallery): ?>
                                <div class="d-flex flex-wrap gap-3 mt-3">
                                    <?php foreach ($gallery as $g): ?>
                                        <div class="text-center" style="width:88px">
                                            <img class="image-preview" style="height:72px;max-width:88px"
                                                 src="<?= e(product_image($g['image_path'])) ?>" alt="">
                                            <label class="mc-check justify-content-center mt-1" style="font-size:.66rem">
                                                <input type="checkbox" name="remove_gallery[]" value="<?= (int)$g['image_id'] ?>"> Remove
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ SIDEBAR COLUMN ============ -->
        <div class="col-lg-4">
            <div class="mc-card mb-3">
                <div class="mc-card-head"><h2>Publish</h2></div>
                <div class="mc-card-body">
                    <div class="mb-3">
                        <label class="mc-label" for="is_active">Visibility</label>
                        <label class="mc-check">
                            <input type="checkbox" name="is_active" value="1" <?= $product['is_active'] ? 'checked' : '' ?>>
                            Active (visible on the website)
                        </label>
                    </div>
                    <label class="mc-check mb-2">
                        <input type="checkbox" name="is_featured" value="1" <?= $product['is_featured'] ? 'checked' : '' ?>>
                        Featured on the homepage
                    </label>
                    <hr>
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn-mc"><i class="fa-solid fa-floppy-disk"></i> <?= $isEdit ? 'Save Changes' : 'Create Product' ?></button>
                        <a href="<?= e(admin_url('products.php')) ?>" class="btn-mc-outline">Cancel</a>
                    </div>
                </div>
            </div>

            <div class="mc-card mb-3">
                <div class="mc-card-head"><h2>Organisation</h2></div>
                <div class="mc-card-body">
                    <label class="mc-label" for="category_id">Category <span class="req">*</span></label>
                    <select class="mc-select" id="category_id" name="category_id" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['category_id'] ?>" <?= (int)$product['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="mc-label mt-3" for="expiry_date">Expiry date</label>
                    <input type="date" class="mc-input" id="expiry_date" name="expiry_date" value="<?= e($product['expiry_date']) ?>">
                    <div class="mc-help">Expired products are hidden from customers.</div>
                </div>
            </div>

            <div class="mc-card">
                <div class="mc-card-head"><h2>Pricing &amp; Stock</h2></div>
                <div class="mc-card-body">
                    <label class="mc-label" for="price">Regular price (<?= e(setting('currency_symbol', 'PKR')) ?>) <span class="req">*</span></label>
                    <input type="number" class="mc-input" id="price" name="price" min="0" step="0.01"
                           value="<?= e($product['price']) ?>" required>

                    <label class="mc-label mt-3" for="discount_price">Discount price <span class="mc-help d-inline">(optional)</span></label>
                    <input type="number" class="mc-input" id="discount_price" name="discount_price" min="0" step="0.01"
                           value="<?= e($product['discount_price']) ?>" placeholder="Leave empty for no discount">

                    <div class="row g-2 mt-1">
                        <div class="col-6">
                            <label class="mc-label" for="stock_quantity">Stock qty <span class="req">*</span></label>
                            <input type="number" class="mc-input" id="stock_quantity" name="stock_quantity" min="0" step="1"
                                   value="<?= e($product['stock_quantity']) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="mc-label" for="low_stock_level">Low alert at</label>
                            <input type="number" class="mc-input" id="low_stock_level" name="low_stock_level" min="0" step="1"
                                   value="<?= e($product['low_stock_level']) ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<?php require __DIR__ . '/footer.php'; ?>
