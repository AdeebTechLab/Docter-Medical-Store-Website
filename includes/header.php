<?php
/**
 * File:   medicare/includes/header.php
 * Role:   Opening HTML, top announcement bar, main header (logo, search, account,
 *         wishlist, cart) and the navigation menu. Included at the top of every page.
 * Needs:  includes/init.php already loaded. Optional: $pageTitle.
 */
$categories  = get_categories();
$catBySlug   = [];
foreach ($categories as $c) $catBySlug[$c['slug']] = $c;

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$currentCat  = $_GET['category'] ?? '';
$cartCount   = cart_count();
$wishCount   = wishlist_count();
$freeFrom    = setting('free_delivery_threshold', 3000);
$searchValue = trim($_GET['search'] ?? '');

// Dropdown groups in the menu: label => [category slugs]
$navGroups = [
    'Health & Wellness' => ['vitamins-supplements', 'wellness', 'first-aid'],
    'Personal Care'     => ['personal-care', 'baby-care'],
    'Medical Devices'   => ['medical-devices', 'health-equipment'],
];
function nav_group_active(array $slugs, string $page, string $cat): bool
{
    return $page === 'products.php' && in_array($cat, $slugs, true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle ?? 'Home') ?> | <?= e(SITE_NAME) ?></title>
    <meta name="description" content="Adeeb Medical Store - genuine medicines and wellness products delivered to your home.">
    <link rel="icon" type="image/png" href="<?= e(asset('images/favicon-32.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('images/favicon-180.png')) ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Caveat:wght@600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/pages.css')) ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">

<!-- ===================== 1. TOP ANNOUNCEMENT BAR ===================== -->
<div class="topbar">
    <div class="container d-flex justify-content-between align-items-center">
        <div class="topbar-items">
            <span class="topbar-item"><i class="fa-solid fa-truck-fast"></i> Free Delivery on orders above <?= e(money($freeFrom)) ?></span>
            <span class="topbar-item d-none d-md-inline-flex"><i class="fa-solid fa-shield-halved"></i> 100% Genuine Products</span>
            <span class="topbar-item d-none d-lg-inline-flex"><i class="fa-solid fa-headset"></i> 24/7 Customer Support</span>
        </div>
        <div class="topbar-social">
            <span class="d-none d-sm-inline">Follow Us:</span>
            <a href="https://facebook.com" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook"></i></a>
            <a href="https://instagram.com" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
            <a href="https://youtube.com" target="_blank" rel="noopener" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
            <a href="https://linkedin.com" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fa-brands fa-linkedin"></i></a>
        </div>
    </div>
</div>

<!-- ===================== 2. MAIN HEADER ===================== -->
<header class="header-main">
    <div class="container">
        <div class="row align-items-center g-3">
            <div class="col-6 col-lg-3 order-1">
                <a href="<?= e(url('index.php')) ?>" class="brand">
                    <img src="<?= e(asset('images/logo.webp')) ?>" alt="Adeeb Medical Store" class="brand-logo" style="height:48px;width:auto;max-width:220px;object-fit:contain;">
                </a>
            </div>

            <div class="col-12 col-lg-5 order-3 order-lg-2">
                <form action="<?= e(url('products.php')) ?>" method="get" class="search-form" id="searchForm" autocomplete="off" role="search">
                    <input type="text" name="search" id="searchInput" value="<?= e($searchValue) ?>"
                           placeholder="Search for medicines, wellness products..." maxlength="100" aria-label="Search medicines">
                    <button type="submit" aria-label="Search"><i class="fa-solid fa-magnifying-glass"></i></button>
                    <div id="searchSuggest" class="search-suggest d-none"></div>
                </form>
            </div>

            <div class="col-6 col-lg-4 order-2 order-lg-3">
                <div class="header-actions">
                    <?php if (is_logged_in()): ?>
                        <div class="dropdown header-auth-dropdown">
                            <a href="#" class="h-action" data-bs-toggle="dropdown" aria-expanded="false"
                               id="accountDropdownBtn" aria-label="My account">
                                <i class="fa-regular fa-user"></i>
                                <span class="d-none d-xl-block">Hello,<br><b><?= e(explode(' ', $_SESSION['user_name'] ?? 'Account')[0]) ?></b></span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end account-dropdown-menu" aria-labelledby="accountDropdownBtn">
                                <li>
                                    <a class="dropdown-item" href="<?= e(url('user/profile.php')) ?>">
                                        <i class="fa-regular fa-id-card" aria-hidden="true"></i>
                                        <span>My Profile</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?= e(url('user/orders.php')) ?>">
                                        <i class="fa-solid fa-box" aria-hidden="true"></i>
                                        <span>My Orders</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?= e(url('user/wishlist.php')) ?>">
                                        <i class="fa-regular fa-heart" aria-hidden="true"></i>
                                        <span>Wishlist</span>
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="post" action="<?= e(url('user/logout.php')) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <button type="submit" class="dropdown-item logout-item">
                                            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                                            <span>Logout</span>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <div class="dropdown header-auth-dropdown">
                            <a href="#" class="h-action" data-bs-toggle="dropdown" aria-expanded="false" id="authDropdownBtn">
                                <i class="fa-regular fa-user"></i>
                                <span class="d-none d-xl-block">Login<br>/ Register</span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm header-auth-menu" aria-labelledby="authDropdownBtn">
                                <li><a class="dropdown-item" href="<?= e(url('user/login.php')) ?>"><i class="fa-solid fa-right-to-bracket me-2"></i>Login</a></li>
                                <li><a class="dropdown-item" href="<?= e(url('user/register.php')) ?>"><i class="fa-solid fa-user-plus me-2"></i>Register</a></li>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <a href="<?= e(url('user/wishlist.php')) ?>" class="h-action">
                        <i class="fa-regular fa-heart"></i>
                        <span class="d-none d-xl-block">Wishlist<br>(<span class="js-wish-count"><?= $wishCount ?></span>)</span>
                        <span class="h-badge d-xl-none js-wish-count"><?= $wishCount ?></span>
                    </a>

                    <a href="<?= e(url('user/cart.php')) ?>" class="h-action">
                        <i class="fa-solid fa-cart-shopping"></i>
                        <span class="d-none d-xl-block">Cart<br>(<span class="js-cart-count"><?= $cartCount ?></span>)</span>
                        <span class="h-badge d-xl-none js-cart-count"><?= $cartCount ?></span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- ===================== 3. NAVIGATION MENU ===================== -->
<nav class="navbar navbar-expand-xl main-nav">
    <div class="container">
        <div class="dropdown">
            <button class="btn-allcat dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-bars"></i> All Categories
            </button>
            <ul class="dropdown-menu allcat-menu shadow">
                <?php foreach ($categories as $c): ?>
                    <li><a class="dropdown-item" href="<?= e(url('products.php?category=' . urlencode($c['slug']))) ?>">
                        <i class="fa-solid <?= e($c['icon_class'] ?: 'fa-capsules') ?> me-2"></i><?= e($c['category_name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <button class="navbar-toggler ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#mainMenu"
                aria-controls="mainMenu" aria-expanded="false" aria-label="Toggle navigation">
            <i class="fa-solid fa-bars-staggered"></i>
        </button>

        <div class="collapse navbar-collapse" id="mainMenu">
            <ul class="navbar-nav main-menu">
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">Home</a></li>

                <!-- Medicines dropdown -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= ($currentPage === 'products.php' && $currentCat === 'medicines') ? 'active' : '' ?>"
                       href="#" data-bs-toggle="dropdown" aria-expanded="false">Medicines</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= e(url('products.php?category=medicines')) ?>">All Medicines</a></li>
                    </ul>
                </li>

                <?php foreach ($navGroups as $label => $slugs): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle <?= nav_group_active($slugs, $currentPage, $currentCat) ? 'active' : '' ?>"
                           href="#" data-bs-toggle="dropdown" aria-expanded="false"><?= e($label) ?></a>
                        <ul class="dropdown-menu">
                            <?php foreach ($slugs as $slug): if (!isset($catBySlug[$slug])) continue; ?>
                                <li><a class="dropdown-item" href="<?= e(url('products.php?category=' . urlencode($slug))) ?>"><?= e($catBySlug[$slug]['category_name']) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php endforeach; ?>

                <li class="nav-item"><a class="nav-link <?= (isset($_GET['offers']) && $currentPage === 'products.php') ? 'active' : '' ?>" href="<?= e(url('products.php?offers=1')) ?>">Offers</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'about.php' ? 'active' : '' ?>" href="<?= e(url('about.php')) ?>">About Us</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'contact.php' ? 'active' : '' ?>" href="<?= e(url('contact.php')) ?>">Contact</a></li>
            </ul>
        </div>
    </div>
</nav>
