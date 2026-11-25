<?php
/**
 * File:   medicare/user/login.php
 * Role:   Customer sign-in (password_verify + secure session + CSRF).
 */
require_once __DIR__ . '/../includes/init.php';

if (is_logged_in()) {
    header('Location: ' . url('user/profile.php'));
    exit;
}

$pageTitle = 'Customer Login';
$errors = [];
$email  = '';
$next   = get_str('next');
if ($next === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $next = post_str('next');
}

$attempts  = (int)($_SESSION['user_login_attempts'] ?? 0);
$lockUntil = (int)($_SESSION['user_login_lock'] ?? 0);
$lockedFor = max(0, $lockUntil - time());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    } elseif ($lockedFor > 0) {
        $errors[] = 'Too many failed attempts. Please wait a few minutes and try again.';
    } else {
        $email    = strtolower(trim(post_str('email')));
        $password = (string)($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($password === '' || strlen($password) > 200) {
            $errors[] = 'Please enter a valid password.';
        }

        if (!$errors) {
            $st = db()->prepare('SELECT user_id, full_name, password, status FROM users WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $row = $st->fetch();

            if (!$row || !password_verify($password, $row['password'])) {
                $errors[] = 'Incorrect email or password.';
                $_SESSION['user_login_attempts'] = $attempts + 1;
                if ($_SESSION['user_login_attempts'] >= 5) {
                    $_SESSION['user_login_lock'] = time() + 300;
                    $_SESSION['user_login_attempts'] = 0;
                }
            } elseif ($row['status'] !== 'active') {
                $errors[] = 'Your account has been blocked. Please contact Adeeb Medical Store support.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = (int)$row['user_id'];
                $_SESSION['user_name'] = $row['full_name'];
                unset($_SESSION['user_login_attempts'], $_SESSION['user_login_lock'],
                      $_SESSION['csrf']);
                cart_merge_guest((int)$row['user_id']);

                flash_set('success', 'Welcome back, ' . $row['full_name'] . '!');
                header('Location: ' . safe_next_url($next, url('index.php')));
                exit;
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Customer Login</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / Login</div>
    </div>
</section>

<div class="container pb-5">
    <div class="auth-card">
        <div class="auth-aside">
            <span class="auth-eyebrow"><i class="fa-solid fa-shield-heart"></i> Trusted Healthcare</span>
            <span class="auth-aside-icon"><i class="fa-solid fa-heart-pulse"></i></span>
            <h2>Welcome Back to Adeeb Medical Store</h2>
            <p>Sign in to track your orders, save your wishlist and check out faster.</p>
            <ul>
                <li><i class="fa-solid fa-circle-check"></i> View order status &amp; history</li>
                <li><i class="fa-solid fa-circle-check"></i> Save medicines to your wishlist</li>
                <li><i class="fa-solid fa-circle-check"></i> Faster checkout with saved details</li>
                <li><i class="fa-solid fa-lock"></i> Your personal data stays completely private</li>
            </ul>
            
        </div>

        <div class="auth-form">
            <h3>Sign in to your account</h3>
            <p class="auth-sub">New to Adeeb Medical Store? <a href="<?= e(url('user/register.php')) ?>">Create an account</a></p>

            <?= render_flashes() ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('user/login.php')) ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="next" value="<?= e($next) ?>">

                <div class="mc-field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="150"
                           autocomplete="email" required >
                </div>
                <div class="mc-field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" maxlength="200"
                           autocomplete="current-password" required >
                </div>

                <button type="submit" class="btn-teal w-100 justify-content-center mt-5" <?= $lockedFor > 0 ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-right-to-bracket"></i> Sign In
                </button>
            </form>

            
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
