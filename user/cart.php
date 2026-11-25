<?php
/**
 * File:   medicare/user/cart.php
 * Role:   Shopping cart: view, update quantities, remove items and clear.
 *         Guests use the session cart; signed-in customers use the cart table.
 */
require_once __DIR__ . '/../includes/init.php';

$pageTitle = 'Shopping Cart';

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('danger', 'Security token expired. Please try again.');
        header('Location: ' . url('user/cart.php'));
        exit;
    }
    $action    = (string)($_POST['action'] ?? '');
    $productId = (int)($_POST['product_id'] ?? 0);

    if ($action === 'clear') {
        if (is_logged_in()) {
            db()->prepare('DELETE FROM cart WHERE user_id = ?')->execute([current_user_id()]);
        }
        unset($_SESSION['cart']);
        flash_set('success', 'Your cart has been cleared.');
        header('Location: ' . url('user/cart.php'));
        exit;
    }

    if ($productId > 0 && in_array($action, ['update', 'remove'], true)) {
        /* Find the item and its stock limit */
        $stock = 0;
        $name  = '';
        foreach (cart_items() as $item) {
            if ((int)$item['product_id'] === $productId) {
                $stock = (int)$item['stock_quantity'];
                $name  = $item['product_name'];
                break;
            }
        }

        if ($name === '') {
            flash_set('danger', 'That item is not in your cart.');
            header('Location: ' . url('user/cart.php'));
            exit;
        }

        if ($action === 'remove') {
            if (is_logged_in()) {
                db()->prepare('DELETE FROM cart WHERE user_id = ? AND product_id = ?')
                    ->execute([current_user_id(), $productId]);
            } else {
                unset($_SESSION['cart'][$productId]);
            }
            flash_set('success', $name . ' was removed from your cart.');
            header('Location: ' . url('user/cart.php'));
            exit;
        }

        $qty = (int)($_POST['quantity'] ?? 1);
        if ($qty < 1) {
            if (is_logged_in()) {
                db()->prepare('DELETE FROM cart WHERE user_id = ? AND product_id = ?')
                    ->execute([current_user_id(), $productId]);
            } else {
                unset($_SESSION['cart'][$productId]);
            }
            flash_set('success', $name . ' was removed from your cart.');
        } else {
            $wanted = $qty;
            if ($stock > 0) {
                $qty = min($qty, $stock);
            }
            $qty = min($qty, 20);
            if ($qty < $wanted) {
                flash_set('warning', 'Only ' . $qty . ' unit(s) of ' . $name . ' can be ordered.');
            } else {
                flash_set('success', 'Cart updated.');
            }
            if (is_logged_in()) {
                db()->prepare('UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?')
                    ->execute([$qty, current_user_id(), $productId]);
            } else {
                $_SESSION['cart'][$productId] = $qty;
            }
        }
        header('Location: ' . url('user/cart.php'));
        exit;
    }

    flash_set('danger', 'Invalid cart action.');
    header('Location: ' . url('user/cart.php'));
    exit;
}

/* ------------------------------------------------------------------ display */
$items = cart_items();
$subtotal = 0.0;
$hasUnavailable = false;
foreach ($items as $item) {
    $reason = cart_unavailable_reason($item);
    if ($reason !== '') {
        $hasUnavailable = true;
    } else {
        $subtotal += cart_line_total($item);
    }
}

$threshold = (float)setting('free_delivery_threshold', 3000);
$delivery  = ($subtotal > 0 && $subtotal < $threshold) ? (float)setting('delivery_charge', 200) : 0.0;
$grand     = $subtotal + $delivery;
$toFree    = max(0, $threshold - $subtotal);

$checkoutUrl = is_logged_in()
    ? url('user/checkout.php')
    : url('user/login.php?next=' . urlencode(url('user/checkout.php')));

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Shopping Cart</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / Cart</div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>

    <?php if (!$items): ?>
        <div class="empty-state">
            <i class="fa-solid fa-cart-shopping"></i>
            <h4>Your cart is empty</h4>
            <p>Browse our medicines, vitamins and healthcare essentials and add something to get started.</p>
            <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-pills"></i> Shop Products</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="cart-card">
                    <div class="cart-card-head">
                        <h2>Your Items <span><?= count($items) ?></span></h2>
                        <form method="post" action="<?= e(url('user/cart.php')) ?>" data-confirm="Remove all items from your cart?">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="clear">
                            <button type="submit" class="btn-link-mc"><i class="fa-regular fa-trash-can"></i> Clear cart</button>
                        </form>
                    </div>

                    <?php foreach ($items as $item):
                        $reason = cart_unavailable_reason($item);
                        $line   = cart_line_total($item); ?>
                        <div class="cart-item <?= $reason ? 'is-unavailable' : '' ?>">
                            <a href="<?= e(url('product-details.php?slug=' . urlencode($item['slug']))) ?>" class="cart-thumb">
                                <img src="<?= e(product_image($item['main_image'])) ?>" alt="<?= e($item['product_name']) ?>">
                            </a>
                            <div class="cart-info">
                                <a class="cart-name" href="<?= e(url('product-details.php?slug=' . urlencode($item['slug']))) ?>"><?= e($item['product_name']) ?></a>
                                <span class="cart-meta">
                                    <?php if ($item['pack_size']): ?><?= e($item['pack_size']) ?> &middot; <?php endif; ?>
                                    <?= e(money(effective_price($item))) ?> each
                                </span>
                                <?php if ($reason): ?>
                                    <span class="cart-warn"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($reason) ?> &mdash; please remove this item.</span>
                                <?php elseif ((int)$item['stock_quantity'] <= (int)$item['low_stock_level']): ?>
                                    <span class="cart-low">Only <?= (int)$item['stock_quantity'] ?> left in stock</span>
                                <?php endif; ?>
                            </div>
                            <form method="post" action="<?= e(url('user/cart.php')) ?>" class="cart-qty">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                                <input type="number" name="quantity" min="0" max="<?= max(1, (int)$item['stock_quantity']) ?>"
                                       value="<?= (int)$item['cart_quantity'] ?>" aria-label="Quantity">
                                <button type="submit" aria-label="Update quantity"><i class="fa-solid fa-rotate"></i></button>
                            </form>
                            <div class="cart-line"><?= e(money($line)) ?></div>
                            <form method="post" action="<?= e(url('user/cart.php')) ?>" class="cart-remove">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                                <button type="submit" aria-label="Remove item"><i class="fa-solid fa-xmark"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

                <a href="<?= e(url('products.php')) ?>" class="btn-mc-outline mt-3"><i class="fa-solid fa-arrow-left"></i> Continue Shopping</a>
            </div>

            <div class="col-lg-4">
                <div class="cart-summary">
                    <h3>Order Summary</h3>
                    <div class="sum-row"><span>Subtotal</span><strong><?= e(money($subtotal)) ?></strong></div>
                    <div class="sum-row"><span>Delivery</span><strong><?= $delivery > 0 ? e(money($delivery)) : '<span class="text-success">Free</span>' ?></strong></div>
                    <?php if ($toFree > 0): ?>
                        <div class="free-hint"><i class="fa-solid fa-truck-fast"></i> Add <?= e(money($toFree)) ?> more for free delivery.</div>
                    <?php endif; ?>
                    <div class="sum-total"><span>Total</span><strong><?= e(money($grand)) ?></strong></div>

                    <?php if ($hasUnavailable): ?>
                        <div class="alert alert-warning small py-2 px-3 mt-2">
                            Remove the unavailable item(s) above before checking out.
                        </div>
                        <button class="btn-teal w-100 justify-content-center" disabled>Proceed to Checkout</button>
                    <?php else: ?>
                        <a href="<?= e($checkoutUrl) ?>" class="btn-teal w-100 justify-content-center mt-2">
                            <i class="fa-solid fa-lock"></i> Proceed to Checkout
                        </a>
                        <?php if (!is_logged_in()): ?>
                            <p class="sum-note">You will be asked to sign in or create an account first.</p>
                        <?php endif; ?>
                    <?php endif; ?>

                    <div class="sum-trust">
                        <span><i class="fa-solid fa-shield-halved"></i> Secure</span>
                        <span><i class="fa-solid fa-truck-fast"></i> COD available</span>
                        <span><i class="fa-solid fa-rotate-left"></i> Easy returns</span>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
