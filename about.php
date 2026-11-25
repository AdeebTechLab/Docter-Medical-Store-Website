<?php
/**
 * File:   medicare/about.php
 * Role:   About Adeeb Medical Store: story, values, service promise and call to action.
 */
require_once __DIR__ . '/includes/init.php';
$pageTitle = 'About Us';
$productCount = (int)db()->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())')->fetchColumn();
require __DIR__ . '/includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>About Adeeb Medical Store</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / About Us</div>
    </div>
</section>

<div class="container pb-5">
    <div class="row align-items-center g-4 mb-4">
        <div class="col-lg-6">
            <span class="pill-tag">Our Story</span>
            <h2 class="about-title">More Than Just a Medical Store</h2>
            <p>Adeeb Medical Store was created with one simple belief: quality healthcare should be easy to reach. We bring genuine medicines, trusted wellness products and everyday healthcare essentials together in one friendly online store.</p>
            <p>Every product we list is sourced from authorised manufacturers and distributors. Our team is available to answer general product questions, and every order is packed with care before it leaves our store.</p>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="<?= e(url('products.php')) ?>" class="btn-teal"><i class="fa-solid fa-pills"></i> Shop Products</a>
                <a href="<?= e(url('contact.php')) ?>" class="btn-mc-outline"><i class="fa-regular fa-comments"></i> Contact Us</a>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="about-img about-img-large">
                <?php if ($img = (static_image_url('.', 'about.webp') ?: static_image_url('.', 'about.jpg') ?: static_image_url('.', 'about.svg'))): ?>
                    <img src="<?= e($img) ?>" alt="Adeeb Medical Store healthcare products">
                <?php else: ?>
                    <div class="about-fallback"><i class="fa-solid fa-shield-heart"></i></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="about-stats">
        <div><strong><?= $productCount ?></strong><span>Available products</span></div>
        <div><strong>8</strong><span>Product categories</span></div>
        <div><strong>100%</strong><span>Genuine medicines</span></div>
        <div><strong>1–3</strong><span>Day delivery</span></div>
    </div>

    <div class="section-title mt-5"><h2>Why Customers Choose Us</h2></div>
    <div class="row g-3">
        <div class="col-md-6 col-lg-3">
            <div class="value-card">
                <span class="value-icon"><i class="fa-solid fa-shield-heart"></i></span>
                <h4>Genuine Products</h4>
                <p>Sourced from authorised suppliers with proper storage and expiry checks.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="value-card">
                <span class="value-icon"><i class="fa-solid fa-user-doctor"></i></span>
                <h4>Pharmacist Support</h4>
                <p>Our team answers your medicine and product questions with care.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="value-card">
                <span class="value-icon"><i class="fa-solid fa-truck-fast"></i></span>
                <h4>Fast Delivery</h4>
                <p>Cash on Delivery across the country, with free shipping on larger orders.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="value-card">
                <span class="value-icon"><i class="fa-solid fa-lock"></i></span>
                <h4>Safe &amp; Private</h4>
                <p>Your account details are handled confidentially.</p>
            </div>
        </div>
    </div>

    <div class="about-cta mt-4">
        <div>
            <h3>Ready to look after your health?</h3>
            <p>Browse medicines, vitamins and medical devices, all delivered to your door.</p>
        </div>
        <a href="<?= e(url('products.php')) ?>" class="btn-hero">Start Shopping <i class="fa-solid fa-arrow-right"></i></a>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
