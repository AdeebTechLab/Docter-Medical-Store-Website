<?php
if (!defined('ADMIN_AUTHENTICATED_AREA')) {
    http_response_code(404);
    exit;
}
/**
 * File:   medicare/admin/includes/header.php
 * Role:   Opening HTML, sidebar and top bar for every admin page.
 * Needs:  auth.php loaded already. Optional: $adminTitle, $adminSubtitle, $adminActive.
 */
if (!isset($admin) || !is_array($admin)) {
    http_response_code(403);
    exit('Forbidden.');
}

$adminTitle    = $adminTitle ?? 'Dashboard';
$adminSubtitle = $adminSubtitle ?? '';
$adminActive   = $adminActive ?? 'index';

/* Small counters used by the sidebar. Missing tables never break the panel. */
$navCounts = ['orders' => 0, 'messages' => 0];
try {
    $navCounts['orders']        = (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'")->fetchColumn();
    $navCounts['messages']      = (int)db()->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
} catch (PDOException $e) {
    /* keep the zeros */
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($adminTitle) ?> | Adeeb Medical Store Admin</title>
    <link rel="icon" type="image/png" href="<?= e(asset('images/favicon-32.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin-body">

<div class="admin-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-overlay" id="adminOverlay"></div>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn-sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div>
                    <h1 class="admin-page-title"><?= e($adminTitle) ?></h1>
                    <?php if ($adminSubtitle !== ''): ?><p class="admin-page-sub"><?= e($adminSubtitle) ?></p><?php endif; ?>
                </div>
            </div>

            <div class="admin-top-actions">
                <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener" class="btn-store-link">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i><span>View Store</span>
                </a>
                <div class="dropdown">
                    <button class="admin-user dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="admin-avatar"><?= e(initials($admin['full_name'])) ?></span>
                        <span class="admin-user-meta">
                            <strong><?= e($admin['full_name']) ?></strong>
                            <small><?= e(ucwords(str_replace('_', ' ', $admin['role']))) ?></small>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item" href="<?= e(admin_url('profile.php')) ?>"><i class="fa-regular fa-user me-2"></i>My Account</a></li>
                        <li><a class="dropdown-item" href="<?= e(admin_url('settings.php')) ?>"><i class="fa-solid fa-gear me-2"></i>Store Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="<?= e(admin_url('logout.php')) ?>" class="m-0">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-right-from-bracket me-2"></i>Logout</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="admin-content">
            <?php foreach (admin_take_flashes() as $f):
                $type = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info';
                $icon = ['success' => 'fa-circle-check', 'danger' => 'fa-circle-exclamation',
                         'warning' => 'fa-triangle-exclamation', 'info' => 'fa-circle-info'][$type]; ?>
                <div class="alert admin-alert alert-<?= e($type) ?> alert-dismissible fade show" role="alert">
                    <i class="fa-solid <?= e($icon) ?>"></i>
                    <span><?= e($f['message']) ?></span>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
