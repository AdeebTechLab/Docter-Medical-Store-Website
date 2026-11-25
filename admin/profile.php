<?php
/**
 * File:   medicare/admin/profile.php
 * Role:   The signed-in admin's own account: update name/email and change
 *         password with password_verify + password_hash.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'My Account';
$adminSubtitle = 'Manage your admin profile and password.';
$adminActive   = 'profile';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'profile') {
        $name  = mb_substr(post_str('full_name'), 0, 100);
        $email = strtolower(mb_substr(post_str('email'), 0, 150));

        if ($name === '') {
            $errors[] = 'Your name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!$errors) {
            $st = db()->prepare('SELECT admin_id FROM admins WHERE email = ? AND admin_id <> ?');
            $st->execute([$email, (int)$admin['admin_id']]);
            if ($st->fetchColumn()) {
                $errors[] = 'Another admin already uses that email address.';
            }
        }
        if (!$errors) {
            db()->prepare('UPDATE admins SET full_name = ?, email = ? WHERE admin_id = ?')
                ->execute([$name, $email, (int)$admin['admin_id']]);
            $_SESSION['admin_name']  = $name;
            $_SESSION['admin_email'] = $email;
            admin_flash('success', 'Your profile was updated.');
            admin_redirect('profile.php');
        }
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($current === '' || strlen($current) > 200) {
            $errors[] = 'Enter a valid current password.';
        } else {
            $st = db()->prepare('SELECT password FROM admins WHERE admin_id = ?');
            $st->execute([(int)$admin['admin_id']]);
            $currentHash = (string)$st->fetchColumn();
            if (!password_verify($current, $currentHash)) {
                $errors[] = 'Your current password is incorrect.';
            }
        }
        if (strlen($new) < 8 || strlen($new) > 200) {
            $errors[] = 'The new password must be between 8 and 200 characters long.';
        }
        if ($new !== $confirm) {
            $errors[] = 'The new password and confirmation do not match.';
        }
        if (!$errors) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare('UPDATE admins SET password = ? WHERE admin_id = ?')
                ->execute([$hash, (int)$admin['admin_id']]);
            admin_flash('success', 'Your password was changed successfully.');
            admin_redirect('profile.php');
        }
    }
}

/* Fresh record with hash excluded from display. */
$st = db()->prepare('SELECT admin_id, full_name, email, role, last_login, created_at FROM admins WHERE admin_id = ?');
$st->execute([(int)$admin['admin_id']]);
$me = $st->fetch();

require __DIR__ . '/includes/header.php';
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="mc-card mb-3">
            <div class="mc-card-body text-center">
                <span class="admin-avatar mx-auto mb-3" style="width:74px;height:74px;font-size:1.4rem"><?= e(initials($me['full_name'])) ?></span>
                <h2 class="mb-1" style="font-size:1.05rem"><?= e($me['full_name']) ?></h2>
                <p class="tbl-sub mb-2"><?= e($me['email']) ?></p>
                <span class="mc-badge mc-badge-delivered"><?= e(ucwords(str_replace('_', ' ', $me['role']))) ?></span>
            </div>
        </div>
        <div class="mc-card">
            <div class="mc-card-head"><h2>Account Details</h2></div>
            <div class="mc-card-body">
                <dl class="detail-list">
                    <dt>Admin ID</dt><dd>#<?= (int)$me['admin_id'] ?></dd>
                    <dt>Last login</dt><dd><?= $me['last_login'] ? admin_format_date($me['last_login'], true) : 'First session' ?></dd>
                    <dt>Account created</dt><dd><?= admin_format_date($me['created_at'], true) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <?php if ($errors): ?>
            <div class="alert alert-danger py-2 px-3 small">
                <?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="mc-card mb-3">
            <div class="mc-card-head"><div><h2>Profile Information</h2><p>Your name and login email.</p></div></div>
            <div class="mc-card-body">
                <form method="post" action="<?= e(admin_url('profile.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="mc-label" for="full_name">Full name</label>
                            <input type="text" class="mc-input" id="full_name" name="full_name" maxlength="100"
                                   value="<?= e($me['full_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="email">Email address</label>
                            <input type="email" class="mc-input" id="email" name="email" maxlength="150"
                                   value="<?= e($me['email']) ?>" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-mc mt-3"><i class="fa-solid fa-floppy-disk"></i> Save Profile</button>
                </form>
            </div>
        </div>

        <div class="mc-card">
            <div class="mc-card-head"><div><h2>Change Password</h2><p>Use at least 8 characters and keep it private.</p></div></div>
            <div class="mc-card-body">
                <form method="post" action="<?= e(admin_url('profile.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">
                    <div class="mb-3">
                        <label class="mc-label" for="current_password">Current password</label>
                        <input type="password" class="mc-input" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="mc-label" for="newPassword">New password</label>
                            <input type="password" class="mc-input" id="newPassword" name="new_password" minlength="8" autocomplete="new-password" required>
                        </div>
                        <div class="col-md-6">
                            <label class="mc-label" for="confirmPassword">Confirm new password</label>
                            <input type="password" class="mc-input" id="confirmPassword" name="confirm_password" minlength="8" autocomplete="new-password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-mc mt-3"><i class="fa-solid fa-key"></i> Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
