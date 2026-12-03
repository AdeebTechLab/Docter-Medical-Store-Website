<?php
/**
 * File:   medicare/admin/login.php
 * Role:   Secure admin sign-in (email + password, password_verify, sessions,
 *         CSRF token, basic brute-force throttling).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/includes/functions.php';

/* Login pages must never be served from cache. */
admin_no_cache();

/* Already signed in? Go straight to the dashboard. */
if (!empty($_SESSION['admin_id']) && is_numeric($_SESSION['admin_id'])) {
    $existing = db()->prepare('SELECT is_active FROM admins WHERE admin_id = ? LIMIT 1');
    $existing->execute([(int)$_SESSION['admin_id']]);
    if ((int)$existing->fetchColumn() === 1) {
        header('Location: ' . admin_url('index.php'));
        exit;
    }
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'], $_SESSION['admin_role']);
    session_regenerate_id(true);
}

$errors = [];
$email  = '';

/* ------------------------------------------------------- brute-force guard */
$attempts  = (int)($_SESSION['admin_login_attempts'] ?? 0);
$lockUntil = (int)($_SESSION['admin_login_lock'] ?? 0);
$lockedFor = max(0, $lockUntil - time());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    } elseif ($lockedFor > 0) {
        $errors[] = 'Too many failed attempts. Please wait ' . (int)ceil($lockedFor / 60) . ' minute(s) and try again.';
    } else {
        $email    = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($password === '' || strlen($password) > 200) {
            $errors[] = 'Please enter a valid password.';
        }

        if (!$errors) {
            $stmt = db()->prepare('SELECT admin_id, full_name, email, password, role, is_active
                                   FROM admins WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();

            /* Same generic message for unknown email, wrong password and inactive account. */
            if (!$row || !password_verify($password, $row['password'])) {
                $errors[] = 'Invalid email or password.';
                $_SESSION['admin_login_attempts'] = $attempts + 1;
                if ($_SESSION['admin_login_attempts'] >= 5) {
                    $_SESSION['admin_login_lock'] = time() + 300; // 5 minutes
                    $_SESSION['admin_login_attempts'] = 0;
                }
            } elseif (!$row['is_active']) {
                $errors[] = 'This admin account is deactivated. Contact the store owner.';
            } else {
                /* Success: new session ID, store admin keys, clear throttle. */
                session_regenerate_id(true);
                $_SESSION['admin_id']    = (int)$row['admin_id'];
                $_SESSION['admin_name']  = $row['full_name'];
                $_SESSION['admin_email'] = $row['email'];
                $_SESSION['admin_role']  = $row['role'];
                unset($_SESSION['admin_login_attempts'], $_SESSION['admin_login_lock'],
                      $_SESSION['csrf']); // fresh CSRF token for the new session

                $up = db()->prepare('UPDATE admins SET last_login = NOW() WHERE admin_id = ?');
                $up->execute([(int)$row['admin_id']]);

                /* Safe internal redirect only. */
                $intended = $_SESSION['admin_intended'] ?? '';
                unset($_SESSION['admin_intended']);
                if (is_string($intended) && str_starts_with($intended, BASE_URL . 'admin/')) {
                    header('Location: ' . $intended);
                } else {
                    header('Location: ' . admin_url('index.php'));
                }
                exit;
            }
        }
    }
}

$flashes = admin_take_flashes();
if (isset($_GET['logged_out'])) {
    array_unshift($flashes, ['type' => 'success', 'message' => 'You have been logged out safely.']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login | Adeeb Medical Store</title>
    <link rel="icon" type="image/png" href="<?= e(asset('images/favicon-32.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin-login-body">

<div class="admin-login-card">
    <div class="admin-login-visual">
        <div>
            <div class="login-logo">
                <img src="<?= e(asset('images/logo.webp')) ?>" alt="Adeeb Medical Store" style="height:48px;width:auto;max-width:200px;object-fit:contain;">
            </div>
            <h2>Store Administration<br>Made Simple.</h2>
            <p>Sign in to manage products, orders, customers and everything your medical store needs.</p>
            <ul class="login-points">
                <li><i class="fa-solid fa-circle-check"></i> Real-time orders &amp; stock overview</li>
                <li><i class="fa-solid fa-circle-check"></i> Product, category &amp; image management</li>
                <li><i class="fa-solid fa-circle-check"></i> Customer &amp; message tools</li>
            </ul>
        </div>
        <div class="login-visual-foot">Secure area &middot; Authorised staff only</div>
    </div>

    <div class="admin-login-form">
        <h1>Admin Panel Login</h1>
        <p class="sub">Enter your admin email and password to continue.</p>

        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?> py-2 px-3 small rounded-3"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger py-2 px-3 small rounded-3">
                <?php foreach ($errors as $err): ?>
                    <div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($lockedFor > 0): ?>
            <div class="alert alert-warning py-2 px-3 small rounded-3">
                Login temporarily locked. Try again in <?= (int)ceil($lockedFor / 60) ?> minute(s).
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(admin_url('login.php')) ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="login-field">
                <label class="mc-label" for="email">Email address <span class="req">*</span></label>
                <input type="email" class="mc-input" id="email" name="email" value="<?= e($email) ?>"
                       maxlength="150" autocomplete="username" required autofocus placeholder="admin@medicare.com">
            </div>

            <div class="login-field">
                <label class="mc-label" for="password">Password <span class="req">*</span></label>
                <input type="password" class="mc-input" id="password" name="password"
                       maxlength="200" autocomplete="current-password" required placeholder="Your password">
                <button type="button" class="toggle-pass" data-target="password" aria-label="Show password">
                    <i class="fa-solid fa-eye"></i>
                </button>
            </div>

            <button type="submit" class="btn-mc" <?= $lockedFor > 0 ? 'disabled' : '' ?>>
                <i class="fa-solid fa-lock-open"></i> Sign in to Dashboard
            </button>
        </form>

        <a href="<?= e(url('index.php')) ?>" class="login-back"><i class="fa-solid fa-arrow-left me-1"></i> Back to Adeeb Medical Store</a>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
</body>
</html>
