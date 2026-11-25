<?php
/**
 * File:   medicare/admin/settings.php
 * Role:   Store-wide settings stored in the existing `settings` table:
 *         currency, delivery charges, contact details.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Store Settings';
$adminSubtitle = 'These values are used across the storefront and checkout.';
$adminActive   = 'settings';

$fields = [
    'currency_symbol'         => ['label' => 'Currency symbol', 'type' => 'text', 'help' => 'Shown with all prices, e.g. PKR.'],
    'delivery_charge'         => ['label' => 'Delivery charge', 'type' => 'number', 'help' => 'Charged when the order is below the free-delivery threshold.'],
    'free_delivery_threshold' => ['label' => 'Free delivery threshold', 'type' => 'number', 'help' => 'Orders at or above this amount ship free.'],
    'store_phone'             => ['label' => 'Store phone', 'type' => 'text', 'help' => 'Displayed in the footer and contact page.'],
    'store_email'             => ['label' => 'Store email', 'type' => 'email', 'help' => 'Support email shown on the website.'],
    'store_address'           => ['label' => 'Store address', 'type' => 'text', 'help' => 'Shown on the contact page.'],
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();

    $values = [];
    foreach ($fields as $key => $cfg) {
        $values[$key] = mb_substr(post_str($key), 0, 255);
    }

    if ($values['currency_symbol'] === '') {
        $errors[] = 'Currency symbol is required.';
    }
    if (!is_numeric($values['delivery_charge']) || (float)$values['delivery_charge'] < 0) {
        $errors[] = 'Delivery charge must be zero or a positive number.';
    }
    if (!is_numeric($values['free_delivery_threshold']) || (float)$values['free_delivery_threshold'] < 0) {
        $errors[] = 'Free delivery threshold must be zero or a positive number.';
    }
    if ($values['store_email'] !== '' && !filter_var($values['store_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Store email is not a valid email address.';
    }

    if (!$errors) {
        try {
            $up = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach ($values as $key => $val) {
                $up->execute([$key, $val]);
            }
            admin_flash('success', 'Store settings saved. The storefront now uses the new values.');
            admin_redirect('settings.php');
        } catch (PDOException $e) {
            $errors[] = 'Settings could not be saved. Please try again.';
        }
    }
}

/* Current values (posted values win after a validation error). */
$current = [];
foreach (array_keys($fields) as $key) {
    $current[$key] = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_str($key) : setting($key, '');
}

require __DIR__ . '/includes/header.php';
?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="mc-card">
            <div class="mc-card-head"><div><h2>Store Configuration</h2><p>Changes apply immediately to the customer website.</p></div></div>
            <div class="mc-card-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 px-3 small">
                        <?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(admin_url('settings.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <div class="row g-3">
                        <?php foreach ($fields as $key => $cfg): ?>
                            <div class="col-md-6">
                                <label class="mc-label" for="<?= e($key) ?>"><?= e($cfg['label']) ?></label>
                                <input type="<?= e($cfg['type']) ?>" class="mc-input" id="<?= e($key) ?>" name="<?= e($key) ?>"
                                       value="<?= e($current[$key]) ?>"
                                       <?= in_array($cfg['type'], ['number'], true) ? 'step="0.01" min="0"' : '' ?>
                                       maxlength="255">
                                <div class="mc-help"><?= e($cfg['help']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn-mc mt-3"><i class="fa-solid fa-floppy-disk"></i> Save Settings</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="mc-card mb-3">
            <div class="mc-card-head"><h2>Website</h2></div>
            <div class="mc-card-body">
                <dl class="detail-list">
                    <dt>Site name</dt><dd><?= e(SITE_NAME) ?></dd>
                    <dt>Tagline</dt><dd><?= e(SITE_TAGLINE) ?></dd>
                    <dt>Base URL</dt><dd style="word-break:break-all"><?= e(BASE_URL) ?></dd>
                    <dt>Database</dt><dd><?= e(DB_NAME) ?> @ <?= e(DB_HOST) ?></dd>
                    <dt>Timezone</dt><dd><?= e(date_default_timezone_get()) ?></dd>
                </dl>
                <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener" class="btn-mc-outline w-100 mt-3"><i class="fa-solid fa-store"></i> Open Storefront</a>
            </div>
        </div>
        <div class="mc-card">
            <div class="mc-card-head"><h2>Security Tips</h2></div>
            <div class="mc-card-body">
                <ul class="mb-0 ps-3" style="font-size:.78rem;line-height:1.9">
                    <li>Change the default admin password now.</li>
                    <li>Keep XAMPP MySQL running only on your local machine.</li>
                    <li>Before going live, turn off PHP error display in <code>config/config.php</code>.</li>
                    <li>Back up <code>medicare_db</code> from phpMyAdmin regularly.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
