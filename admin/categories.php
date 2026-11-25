<?php
/**
 * File:   medicare/admin/categories.php
 * Role:   Category management: list, add, edit, delete, image upload,
 *         sort order and active/inactive status.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Categories';
$adminSubtitle = 'Organise the catalogue into the sections customers browse on the storefront.';
$adminActive   = 'categories';

$errors = [];

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id          = (int)($_POST['category_id'] ?? 0);
        $name        = mb_substr(post_str('category_name'), 0, 100);
        $iconClass   = mb_substr(post_str('icon_class'), 0, 60);
        $description = mb_substr(post_str('description'), 0, 255);
        $sortOrder   = (int)post_str('sort_order');
        $isActive    = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $errors[] = 'Category name is required.';
        }
        if ($iconClass !== '' && !preg_match('/^fa-[a-z0-9- ]+$/', $iconClass)) {
            $errors[] = 'Icon class must look like "fa-pills".';
        }

        /* Unique name */
        if (!$errors) {
            $st = db()->prepare('SELECT category_id FROM categories WHERE category_name = ? AND category_id <> ?');
            $st->execute([$name, $id]);
            if ($st->fetchColumn()) {
                $errors[] = 'Another category already uses that name.';
            }
        }

        /* Unique slug */
        $baseSlug = admin_slugify(post_str('slug') !== '' ? post_str('slug') : $name);
        $slug = $baseSlug ?: 'category';
        $n = 2;
        while (true) {
            $st = db()->prepare('SELECT category_id FROM categories WHERE slug = ? AND category_id <> ?');
            $st->execute([$slug, $id]);
            if (!$st->fetchColumn()) break;
            $slug = ($baseSlug ?: 'category') . '-' . $n++;
        }

        /* Existing image (for edit) */
        $oldImage = null;
        if ($id > 0) {
            $st = db()->prepare('SELECT image FROM categories WHERE category_id = ?');
            $st->execute([$id]);
            $oldImage = $st->fetchColumn();
            if ($oldImage === false) {
                $errors[] = 'Category not found.';
            }
        }

        $uploadError = null;
        $newImage = admin_upload_image('image', 'categories', $uploadError);
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = db()->prepare('UPDATE categories
                        SET category_name = ?, slug = ?, icon_class = ?, image = ?, description = ?, sort_order = ?, is_active = ?
                        WHERE category_id = ?');
                    $st->execute([
                        $name, $slug, $iconClass !== '' ? $iconClass : null,
                        $newImage ?? $oldImage, $description !== '' ? $description : null,
                        $sortOrder, $isActive, $id,
                    ]);
                    if ($newImage && $oldImage) {
                        admin_delete_upload('categories', $oldImage);
                    }
                    admin_flash('success', '"' . $name . '" was updated.');
                } else {
                    $st = db()->prepare('INSERT INTO categories
                        (category_name, slug, icon_class, image, description, sort_order, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $st->execute([
                        $name, $slug, $iconClass !== '' ? $iconClass : null,
                        $newImage, $description !== '' ? $description : null,
                        $sortOrder, $isActive,
                    ]);
                    admin_flash('success', '"' . $name . '" was added. It is now available on the storefront.');
                }
                admin_redirect('categories.php');
            } catch (PDOException $e) {
                if ($newImage) admin_delete_upload('categories', $newImage);
                $errors[] = 'The category could not be saved. Please try again.';
            }
        } else {
            if ($newImage) admin_delete_upload('categories', $newImage);
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['category_id'] ?? 0);
        $st = db()->prepare('SELECT category_name, image FROM categories WHERE category_id = ?');
        $st->execute([$id]);
        $cat = $st->fetch();

        if (!$cat) {
            admin_flash('danger', 'Category not found.');
        } else {
            $used = db()->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
            $used->execute([$id]);
            $count = (int)$used->fetchColumn();
            if ($count > 0) {
                admin_flash('warning', '"' . $cat['category_name'] . '" still has ' . $count
                    . ' product(s). Move or delete those products first, or deactivate the category.');
            } else {
                db()->prepare('DELETE FROM categories WHERE category_id = ?')->execute([$id]);
                admin_delete_upload('categories', $cat['image']);
                admin_flash('success', '"' . $cat['category_name'] . '" was deleted.');
            }
        }
        admin_redirect('categories.php');
    }
}

/* ------------------------------------------------------------ edit mode */
$editId = (int)get_str('edit');
$editCategory = [
    'category_id' => 0, 'category_name' => '', 'slug' => '', 'icon_class' => '',
    'image' => null, 'description' => '', 'sort_order' => 0, 'is_active' => 1,
];
if ($editId > 0) {
    $st = db()->prepare('SELECT * FROM categories WHERE category_id = ?');
    $st->execute([$editId]);
    $found = $st->fetch();
    if ($found) {
        $editCategory = $found;
    } else {
        admin_flash('danger', 'Category not found.');
        admin_redirect('categories.php');
    }
}

/* Preserve submitted values after a validation error. */
if ($errors && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $editCategory = array_merge($editCategory, [
        'category_id' => (int)($_POST['category_id'] ?? 0),
        'category_name' => post_str('category_name'),
        'slug' => post_str('slug'),
        'icon_class' => post_str('icon_class'),
        'description' => post_str('description'),
        'sort_order' => (int)post_str('sort_order'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ]);
}

$categories = db()->query('SELECT c.*, COUNT(p.product_id) AS product_count
                           FROM categories c
                           LEFT JOIN products p ON p.category_id = c.category_id
                           GROUP BY c.category_id
                           ORDER BY c.sort_order, c.category_name')->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="row g-3">
    <!-- ============ CATEGORY LIST ============ -->
    <div class="col-xl-7">
        <div class="mc-card">
            <div class="mc-card-head">
                <div><h2>All Categories <span class="mc-badge mc-badge-soft"><?= count($categories) ?></span></h2><p>Sort order controls the homepage category strip.</p></div>
                <a href="<?= e(admin_url('categories.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-plus"></i> New</a>
            </div>
            <div class="table-responsive">
                <table class="table admin-table">
                    <thead><tr><th>Category</th><th>Products</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="tbl-thumb d-flex align-items-center justify-content-center" style="font-size:1rem;color:#0c948c">
                                        <?php $cimg = category_image($c); ?>
                                        <?php if ($cimg): ?><img src="<?= e($cimg) ?>" alt="" style="max-width:100%;max-height:100%;object-fit:contain"><?php else: ?><i class="fa-solid <?= e($c['icon_class'] ?: 'fa-capsules') ?>"></i><?php endif; ?>
                                    </span>
                                    <div>
                                        <span class="tbl-title"><?= e($c['category_name']) ?></span>
                                        <span class="tbl-sub"><?= e($c['slug']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><span class="mc-badge mc-badge-soft"><?= (int)$c['product_count'] ?></span></td>
                            <td><?= (int)$c['sort_order'] ?></td>
                            <td><?= admin_active_badge($c['is_active']) ?></td>
                            <td>
                                <div class="tbl-actions">
                                    <a class="icon-btn teal" href="<?= e(admin_url('categories.php?edit=' . (int)$c['category_id'])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" class="m-0" data-confirm="Delete category &quot;<?= e($c['category_name']) ?>&quot;?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
                                        <button type="submit" class="icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$categories): ?>
                        <tr><td colspan="5"><div class="admin-empty"><i class="fa-solid fa-layer-group"></i><p class="mb-0">No categories yet.</p></div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ============ ADD / EDIT FORM ============ -->
    <div class="col-xl-5">
        <div class="mc-card">
            <div class="mc-card-head">
                <div>
                    <h2><?= $editCategory['category_id'] ? 'Edit Category' : 'Add New Category' ?></h2>
                    <p><?= $editCategory['category_id'] ? 'Update this category and its artwork.' : 'Create a new section for the storefront.' ?></p>
                </div>
                <?php if ($editCategory['category_id']): ?>
                    <a href="<?= e(admin_url('categories.php')) ?>" class="icon-btn" title="Cancel edit"><i class="fa-solid fa-xmark"></i></a>
                <?php endif; ?>
            </div>
            <div class="mc-card-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 px-3 small">
                        <?php foreach (array_unique($errors) as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(admin_url('categories.php')) ?>" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="category_id" value="<?= (int)$editCategory['category_id'] ?>">

                    <label class="mc-label" for="category_name">Category name <span class="req">*</span></label>
                    <input type="text" class="mc-input" id="category_name" name="category_name" maxlength="100"
                           value="<?= e($editCategory['category_name']) ?>" required placeholder="e.g. Vitamins & Supplements">

                    <label class="mc-label mt-3" for="slug">URL slug</label>
                    <input type="text" class="mc-input" id="slug" name="slug" maxlength="120"
                           value="<?= e($editCategory['slug']) ?>" placeholder="Auto-generated from name">

                    <label class="mc-label mt-3" for="icon_class">Font Awesome icon class</label>
                    <input type="text" class="mc-input" id="icon_class" name="icon_class" maxlength="60"
                           value="<?= e($editCategory['icon_class']) ?>" placeholder="fa-pills">
                    <div class="mc-help">Used when no image is uploaded. Example: fa-pills, fa-baby, fa-stethoscope.</div>

                    <label class="mc-label mt-3" for="description">Short description</label>
                    <input type="text" class="mc-input" id="description" name="description" maxlength="255"
                           value="<?= e($editCategory['description']) ?>">

                    <label class="mc-label mt-3">Category image</label>
                    <div class="d-flex gap-3 align-items-start">
                        <img id="catPreview" class="image-preview" style="max-width:100px;height:90px"
                             src="<?= e(category_image($editCategory) ?: asset('images/placeholder.svg')) ?>" alt="">
                        <div class="flex-grow-1">
                            <input type="file" class="mc-input" name="image" accept="image/jpeg,image/png,image/webp,image/gif"
                                   data-preview="#catPreview">
                            <div class="mc-help">Square image works best. Max 3 MB.</div>
                        </div>
                    </div>

                    <div class="row g-2 mt-1">
                        <div class="col-6">
                            <label class="mc-label" for="sort_order">Sort order</label>
                            <input type="number" class="mc-input" id="sort_order" name="sort_order" step="1"
                                   value="<?= (int)$editCategory['sort_order'] ?>">
                        </div>
                        <div class="col-6 d-flex align-items-end">
                            <label class="mc-check">
                                <input type="checkbox" name="is_active" value="1" <?= $editCategory['is_active'] ? 'checked' : '' ?>>
                                Active
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn-mc w-100 mt-3">
                        <i class="fa-solid fa-floppy-disk"></i> <?= $editCategory['category_id'] ? 'Save Changes' : 'Add Category' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
