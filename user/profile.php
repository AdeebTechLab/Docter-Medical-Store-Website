<?php
/**
 * File:   medicare/user/profile.php
 * Role:   Customer account dashboard: profile details, password change,
 *         quick links and recent orders.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login(true);
$pageTitle = 'My Account';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'profile' && !$errors) {
        $name    = mb_substr(post_str('full_name'), 0, 100);
        $email   = strtolower(mb_substr(post_str('email'), 0, 150));
        $phone   = mb_substr(post_str('phone'), 0, 20);
        $address = mb_substr(post_str('address'), 0, 255);
        $city    = mb_substr(post_str('city'), 0, 80);
        $postal  = mb_substr(post_str('postal_code'), 0, 15);

        if ($name === '') $errors[] = 'Please enter your full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $phone)) $errors[] = 'Please enter a valid phone number.';

        if (!$errors) {
            $st = db()->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ?');
            $st->execute([$email, (int)$user['user_id']]);
            if ($st->fetchColumn()) $errors[] = 'Another account already uses that email address.';
        }
        if (!$errors) {
            db()->prepare('UPDATE users SET full_name=?, email=?, phone=?, address=?, city=?, postal_code=? WHERE user_id=?')
                ->execute([$name, $email, $phone ?: null, $address ?: null, $city ?: null, $postal ?: null, (int)$user['user_id']]);
            $_SESSION['user_name'] = $name;
            flash_set('success', 'Your profile was updated.');
            header('Location: ' . url('user/profile.php'));
            exit;
        }
    } elseif ($action === 'password' && !$errors) {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (strlen($current) > 200 || !password_verify($current, $user['password'])) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || strlen($new) > 200) $errors[] = 'The new password must be between 8 and 200 characters.';
        if ($new !== $confirm) $errors[] = 'The new passwords do not match.';

        if (!$errors) {
            db()->prepare('UPDATE users SET password = ? WHERE user_id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), (int)$user['user_id']]);
            flash_set('success', 'Your password was changed.');
            header('Location: ' . url('user/profile.php'));
            exit;
        }
    }
}

$recentStmt = db()->prepare('SELECT order_id, order_number, total_amount, order_status, created_at
                             FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 4');
$recentStmt->execute([(int)$user['user_id']]);
$recentOrders = $recentStmt->fetchAll();

$countStmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
$countStmt->execute([(int)$user['user_id']]);
$orderCount = (int)$countStmt->fetchColumn();

$spentStmt = db()->prepare("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE user_id = ? AND order_status <> 'cancelled'");
$spentStmt->execute([(int)$user['user_id']]);
$lifetime = (float)$spentStmt->fetchColumn();

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>My Account</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / My Account</div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach (array_unique($errors) as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="account-card">
                <span class="account-avatar"><?= e(initials($user['full_name'])) ?></span>
                <h2><?= e($user['full_name']) ?></h2>
                <p class="account-email"><?= e($user['email']) ?></p>
                <div class="account-stats">
                    <div><strong><?= $orderCount ?></strong><span>Orders</span></div>
                    <div><strong><?= e(money($lifetime)) ?></strong><span>Lifetime Spend</span></div>
                </div>
                <nav class="account-nav">
                    <a class="active" href="<?= e(url('user/profile.php')) ?>"><i class="fa-regular fa-id-card"></i> Profile</a>
                    <a href="<?= e(url('user/orders.php')) ?>"><i class="fa-solid fa-box"></i> My Orders</a>
                    <a href="<?= e(url('user/wishlist.php')) ?>"><i class="fa-regular fa-heart"></i> Wishlist</a>
                    <a href="<?= e(url('user/cart.php')) ?>"><i class="fa-solid fa-cart-shopping"></i> Shopping Cart</a>
                    <form method="post" action="<?= e(url('user/logout.php')) ?>" class="logout-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</button>
                    </form>
                </nav>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="content-card mb-3">
                <h4 class="mt-0 mb-3"><i class="fa-regular fa-id-card text-teal"></i> Profile Information</h4>
                <form method="post" action="<?= e(url('user/profile.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mc-field"><label for="full_name">Full name</label>
                                <input type="text" id="full_name" name="full_name" maxlength="100" value="<?= e($user['full_name']) ?>" required></div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field"><label for="email">Email</label>
                                <input type="email" id="email" name="email" maxlength="150" value="<?= e($user['email']) ?>" required></div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field"><label for="phone">Phone</label>
                                <input type="text" id="phone" name="phone" maxlength="20" value="<?= e($user['phone']) ?>"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field"><label for="city">City</label>
                                <input type="text" id="city" name="city" maxlength="80" value="<?= e($user['city']) ?>"></div>
                        </div>
                        <div class="col-12">
                            <div class="mc-field"><label for="address">Address</label>
                                <input type="text" id="address" name="address" maxlength="255" value="<?= e($user['address']) ?>"></div>
                        </div>
                        <div class="col-md-4">
                            <div class="mc-field"><label for="postal_code">Postal code</label>
                                <input type="text" id="postal_code" name="postal_code" maxlength="15" value="<?= e($user['postal_code']) ?>"></div>
                        </div>
                    </div>
                    <button type="submit" class="btn-teal mt-3"><i class="fa-solid fa-floppy-disk"></i> Save Profile</button>
                </form>
            </div>

            <div class="content-card mb-3">
                <h4 class="mt-0 mb-3"><i class="fa-solid fa-key text-teal"></i> Change Password</h4>
                <form method="post" action="<?= e(url('user/profile.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="mc-field"><label for="current_password">Current password</label>
                                <input type="password" id="current_password" name="current_password" required></div>
                        </div>
                        <div class="col-md-4">
                            <div class="mc-field"><label for="new_password">New password</label>
                                <input type="password" id="new_password" name="new_password" minlength="8" required></div>
                        </div>
                        <div class="col-md-4">
                            <div class="mc-field"><label for="confirm_password">Confirm password</label>
                                <input type="password" id="confirm_password" name="confirm_password" minlength="8" required></div>
                        </div>
                    </div>
                    <button type="submit" class="btn-teal mt-3"><i class="fa-solid fa-key"></i> Update Password</button>
                </form>
            </div>

            <div class="content-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h4 class="mt-0 mb-0"><i class="fa-solid fa-box text-teal"></i> Recent Orders</h4>
                    <a href="<?= e(url('user/orders.php')) ?>" class="btn-mc-outline btn-sm-mc">View All</a>
                </div>
                <?php if ($recentOrders): ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" style="font-size:.83rem">
                            <thead><tr><th>Order</th><th>Date</th><th>Total</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($recentOrders as $o): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($o['order_number']) ?></td>
                                    <td><?= date('d M Y', strtotime($o['created_at'])) ?></td>
                                    <td><?= e(money($o['total_amount'])) ?></td>
                                    <td><span class="status-pill <?= e(order_status_class($o['order_status'])) ?>"><?= e(order_status_label($o['order_status'])) ?></span></td>
                                    <td class="text-end"><a href="<?= e(url('user/order-details.php?id=' . (int)$o['order_id'])) ?>" class="btn-link-mc">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="mb-2">You have not placed an order yet.</p>
                    <a href="<?= e(url('products.php')) ?>" class="btn-teal btn-sm-mc"><i class="fa-solid fa-bag-shopping"></i> Start Shopping</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
