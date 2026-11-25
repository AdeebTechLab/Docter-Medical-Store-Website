<?php
/**
 * File:   medicare/user/wishlist.php
 * Role:   Saved products for the signed-in customer.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$pageTitle = 'My Wishlist';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('danger', 'Security token expired. Please try again.');
    } else {
        $productId = (int)($_POST['product_id'] ?? 0);
        $action    = post_str('action');
        if ($action === 'remove' && $productId > 0) {
            db()->prepare('DELETE FROM wishlist WHERE user_id = ? AND product_id = ?')
                ->execute([(int)$user['user_id'], $productId]);
            flash_set('success', 'Item removed from your wishlist.');
        } elseif ($action === 'clear') {
            db()->prepare('DELETE FROM wishlist WHERE user_id = ?')->execute([(int)$user['user_id']]);
            flash_set('success', 'Your wishlist has been cleared.');
        }
    }
    header('Location: ' . url('user/wishlist.php'));
    exit;
}

$st = db()->prepare('SELECT p.* FROM wishlist w
                     JOIN products p ON p.product_id = w.product_id
                     WHERE w.user_id = ?
                     ORDER BY w.added_at DESC');
$st->execute([(int)$user['user_id']]);
$products = $st->fetchAll();
$wishIds  = wishlist_ids();

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>My Wishlist</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / <a href="<?= e(url('user/profile.php')) ?>">My Account</a> / Wishlist</div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="mb-0"><?= count($products) ?> saved item<?= count($products) === 1 ? '' : 's' ?></p>
        <?php if ($products): ?>
            <form method="post" action="<?= e(url('user/wishlist.php')) ?>" data-confirm="Clear your entire wishlist?">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="clear">
                <button type="submit" class="btn-mc-outline btn-sm-mc"><i class="fa-regular fa-trash-can"></i> Clear Wishlist</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($products): ?>
        <div class="row g-3 g-md-4">
            <?php foreach ($products as $p): ?>
                <div class="col-6 col-md-4 col-xl-3">
                    <?php render_product_card($p, $wishIds, true); ?>
                    <form method="post" action="<?= e(url('user/wishlist.php')) ?>" class="wish-remove-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
                        <button type="submit"><i class="fa-solid fa-heart-crack"></i> Remove from wishlist</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <i class="fa-regular fa-heart"></i>
            <h4>Your wishlist is empty</h4>
            <p>Tap the heart on any product to save it here for later.</p>
            <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-pills"></i> Browse Products</a>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
