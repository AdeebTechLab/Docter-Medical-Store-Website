<?php
if (!defined('ADMIN_AUTHENTICATED_AREA')) {
    http_response_code(404);
    exit;
}
/**
 * File:   medicare/admin/includes/sidebar.php
 * Role:   Fixed admin navigation. Set $adminActive on each page to highlight a link.
 */
if (!isset($admin) || !is_array($admin)) {
    http_response_code(403);
    exit('Forbidden.');
}

$adminActive = $adminActive ?? 'index';
$nav = [
    'main' => [
        ['key' => 'index',    'label' => 'Dashboard',   'icon' => 'fa-gauge-high',   'url' => 'index.php'],
    ],
    'Catalog' => [
        ['key' => 'products',   'label' => 'Products',   'icon' => 'fa-capsules',    'url' => 'products.php'],
        ['key' => 'categories', 'label' => 'Categories', 'icon' => 'fa-layer-group', 'url' => 'categories.php'],
    ],
    'Sales' => [
        ['key' => 'orders',        'label' => 'Orders',        'icon' => 'fa-bag-shopping', 'url' => 'orders.php', 'count' => $navCounts['orders'] ?? 0],
    ],
    'People' => [
        ['key' => 'customers', 'label' => 'Customers', 'icon' => 'fa-users', 'url' => 'customers.php'],
    ],
    'Content' => [
        ['key' => 'content',   'label' => 'Homepage Content', 'icon' => 'fa-images', 'url' => 'content.php'],
    ],
    'Communication' => [
        ['key' => 'messages',   'label' => 'Messages',   'icon' => 'fa-envelope-open-text', 'url' => 'messages.php', 'count' => $navCounts['messages'] ?? 0],
    ],
    'System' => [
        ['key' => 'settings', 'label' => 'Store Settings', 'icon' => 'fa-gear', 'url' => 'settings.php'],
        ['key' => 'profile',  'label' => 'My Account',     'icon' => 'fa-user-shield', 'url' => 'profile.php'],
    ],
];
?>
<aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <img src="<?= e(asset('images/logo.webp')) ?>" alt="Adeeb Medical Store" style="height:36px;width:auto;max-width:140px;object-fit:contain;">
        <div>
            <strong>Adeeb</strong>
            <small>Admin Panel</small>
        </div>
        <button type="button" class="sidebar-close d-lg-none" id="sidebarClose" aria-label="Close menu">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($nav as $group => $items): ?>
            <span class="sidebar-label"><?= e($group) ?></span>
            <?php foreach ($items as $item): ?>
                <a class="sidebar-link <?= $adminActive === $item['key'] ? 'active' : '' ?>"
                   href="<?= e(admin_url($item['url'])) ?>">
                    <i class="fa-solid <?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['count'])): ?>
                        <em class="sidebar-count"><?= (int)$item['count'] ?></em>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
        <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener" class="sidebar-store">
            <i class="fa-solid fa-store"></i>
            <span>Visit Storefront</span>
            <i class="fa-solid fa-arrow-up-right-from-square ms-auto small"></i>
        </a>
        <form method="post" action="<?= e(admin_url('logout.php')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="sidebar-logout">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </button>
        </form>
        <p class="sidebar-version">Adeeb Medical Store Admin</p>
    </div>
</aside>
