<?php

/**
 * File:   medicare/user/register.php
 * Role:   Customer registration with validation and password_hash().
 */
require_once __DIR__ . '/../includes/init.php';

if (is_logged_in()) {
    header('Location: ' . url('user/profile.php'));
    exit;
}

$pageTitle = 'Create Account';
$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone' => '', 'address' => '', 'city' => '', 'postal_code' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    }

    foreach ($old as $k => $v) {
        $old[$k] = post_str($k);
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    if ($old['full_name'] === '' || mb_strlen($old['full_name']) > 100) {
        $errors[] = 'Please enter your full name (max 100 characters).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($old['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $old['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if (strlen($password) < 8 || strlen($password) > 200) {
        $errors[] = 'Your password must be between 8 and 200 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }
    if (empty($_POST['terms'])) {
        $errors[] = 'Please accept the Terms & Conditions to create an account.';
    }

    if (!$errors) {
        $st = db()->prepare('SELECT user_id FROM users WHERE email = ?');
        $st->execute([$old['email']]);
        if ($st->fetchColumn()) {
            $errors[] = 'An account with that email already exists. Please log in instead.';
        }
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = db()->prepare('INSERT INTO users (full_name, email, password, phone, address, city, postal_code, status)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            $old['full_name'],
            $old['email'],
            $hash,
            $old['phone'] !== '' ? $old['phone'] : null,
            $old['address'] !== '' ? $old['address'] : null,
            $old['city'] !== '' ? $old['city'] : null,
            $old['postal_code'] !== '' ? $old['postal_code'] : null,
            'active',
        ]);
        $userId = (int)db()->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['user_id']   = $userId;
        $_SESSION['user_name'] = $old['full_name'];
        unset($_SESSION['csrf']);

        flash_set('success', 'Your Adeeb Medical Store account was created. Start shopping!');
        header('Location: ' . url('index.php'));
        exit;
    }
}

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Create Your Account</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / Register</div>
    </div>
</section>

<div class="container pb-5">
    <div class="auth-card">
        <div class="auth-aside">
            <span class="auth-eyebrow"><i class="fa-solid fa-user-plus"></i> Join Our Community</span>
            <span class="auth-aside-icon"><i class="fa-solid fa-user-plus"></i></span>
            <h2>Join Adeeb Medical Store Today</h2>
            <p>Create a free account and enjoy a faster, smarter way to buy genuine medicines.</p>
            <ul>
                <li><i class="fa-solid fa-circle-check"></i> Cash on Delivery nationwide</li>
                <li><i class="fa-solid fa-circle-check"></i> Genuine products from trusted brands</li>
                <li><i class="fa-solid fa-truck-fast"></i> Free delivery on larger orders</li>
        </div>
        </ul>


        <div class="auth-form">
            <h3>Your details</h3>
            <p class="auth-sub">Already registered? <a href="<?= e(url('user/login.php')) ?>">Sign in</a></p>

            <?php if ($errors): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('user/register.php')) ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="mc-field">
                    <label for="full_name">Full name <span class="req">*</span></label>
                    <input type="text" id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" maxlength="100" required>
                </div>

                <div class="row g-2">
                    <div class="col-sm-6">
                        <div class="mc-field">
                            <label for="email">Email address <span class="req">*</span></label>
                            <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" maxlength="150" required>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="mc-field">
                            <label for="phone">Phone number</label>
                            <input type="text" id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" placeholder="03XX XXXXXXX">
                        </div>
                    </div>
                </div>

                <div class="mc-field">
                    <label for="address">Delivery address</label>
                    <input type="text" id="address" name="address" value="<?= e($old['address']) ?>" maxlength="255">
                </div>

                <div class="row g-2">
                    <div class="col-sm-7">
                        <div class="mc-field">
                            <label for="city">City</label>
                            <input type="text" id="city" name="city" value="<?= e($old['city']) ?>" maxlength="80">
                        </div>
                    </div>
                    <div class="col-sm-5">
                        <div class="mc-field">
                            <label for="postal_code">Postal code</label>
                            <input type="text" id="postal_code" name="postal_code" value="<?= e($old['postal_code']) ?>" maxlength="15">
                        </div>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-sm-6">
                        <div class="mc-field">
                            <label for="password">Password <span class="req">*</span></label>
                            <input type="password" id="password" name="password" minlength="8" maxlength="200" required>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="mc-field">
                            <label for="confirm_password">Confirm password <span class="req">*</span></label>
                            <input type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="200" required>
                        </div>
                    </div>
                </div>
                <div class="mc-help mb-2">Use at least 8 characters.</div>

                <label class="auth-terms">
                    <input type="checkbox" name="terms" value="1" <?= !empty($_POST['terms']) ? 'checked' : '' ?>>
                    <span>I agree to the <a href="<?= e(url('info.php?page=terms')) ?>" target="_blank">Terms &amp; Conditions</a> and <a href="<?= e(url('info.php?page=privacy')) ?>" target="_blank">Privacy Policy</a>.</span>
                </label>

                <button type="submit" class="btn-teal w-100 justify-content-center mt-2">
                    <i class="fa-solid fa-user-plus"></i> Create Account
                </button>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>