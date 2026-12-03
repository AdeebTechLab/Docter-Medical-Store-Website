<?php

/**
 * File:   medicare/index.php
 * Role:   Homepage. Loads hero slides, categories, featured products and
 *         testimonials from MySQL and renders sections 4-10 of the design.
 *         Sections 1-3 (top bar, header, menu) come from includes/header.php,
 *         section 11 (footer) from includes/footer.php.
 */
require_once __DIR__ . '/includes/init.php';

$pageTitle    = 'Home';
$bodyClass    = 'home-page';
$slides       = get_hero_slides();
$categories   = get_categories();
$featured     = get_featured_products(HOME_FEATURED_LIMIT);
$latest       = get_latest_products(8);
$testimonials = get_testimonials();
$wishIds      = wishlist_ids();
$freeFrom     = setting('free_delivery_threshold', 3000);
$storePhone   = setting('store_phone', '+92 300 1234567');
$storeEmail   = setting('store_email', 'support@adeebmedicalstore.com');
$storeAddress = setting('store_address', 'Lahore, Pakistan');

// Safety net so the hero never renders empty if the table has no active slides.
if (!$slides) {
    $slides = [[
        'tagline' => 'Your Health. Our Priority.',
        'headline' => 'Feel Better. Live',
        'highlight' => 'Healthier.',
        'subtitle' => 'Get genuine medicines and wellness products from the comfort of your home.',
        'image' => 'hero-1.jpg',
        'button_text' => 'Shop Now',
        'button_link' => 'products.php',
    ]];
}

/** "Feel Better. Live" + "Healthier." -> Feel Better.<br>Live <span>Healthier.</span> */
function hero_headline(string $headline, string $highlight): string
{
    $h = e($headline);
    $h = preg_replace('/\.\s+/', '.<br>', $h, 1);
    return $h . ' <span>' . e($highlight) . '</span>';
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- ===================== 4. HERO BANNER (carousel) ===================== -->
<section class="hero-section">
    <div id="heroCarousel" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-interval="6000">
        <?php if (count($slides) > 1): ?>
            <div class="carousel-indicators">
                <?php foreach ($slides as $i => $s): ?>
                    <button type="button" data-bs-target="#heroCarousel" data-bs-slide-to="<?= $i ?>"
                        class="<?= $i === 0 ? 'active' : '' ?>" aria-label="Slide <?= $i + 1 ?>"></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="carousel-inner">
            <?php foreach ($slides as $i => $s):
                $img  = hero_image($s['image']);
                $link = preg_match('#^https?://#', $s['button_link']) ? $s['button_link'] : url($s['button_link']);
            ?>
                <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                    <div class="container hero-inner">
                        <div class="row align-items-center">
                            <div class="col-lg-6 order-2 order-lg-1">
                                <span class="hero-pill"><?= e($s['tagline']) ?> <i class="fa-regular fa-heart"></i></span>
                                <h1 class="hero-title"><?= hero_headline($s['headline'], $s['highlight']) ?></h1>
                                <p class="hero-sub"><?= e($s['subtitle']) ?></p>
                                <a href="<?= e($link) ?>" class="btn-hero"><?= e($s['button_text']) ?> <i class="fa-solid fa-arrow-right"></i></a>

                                <div class="hero-trust">
                                    <div><i class="fa-solid fa-shield-heart"></i><span>100% Genuine<br>Products</span></div>
                                    <div><i class="fa-solid fa-truck-fast"></i><span>Fast &amp; Reliable<br>Delivery</span></div>
                                    <div><i class="fa-solid fa-headset"></i><span>Expert<br>Support</span></div>
                                </div>
                            </div>
                            <div class="col-lg-6 order-1 order-lg-2">
                                <div class="hero-visual">
                                    <svg class="hero-teal-wave" viewBox="0 0 640 520" aria-hidden="true">
                                        <path d="M120 390c70-150 210-210 360-160 70 24 120 10 160-30 10 90-20 180-110 230-120 66-290 80-410 10 20-20 20-36 0-50z" fill="#c9f0ea" />
                                        <path d="M180 400c60-90 180-130 300-90 50 16 90 8 120-16-10 70-50 130-130 160-100 38-230 30-290-20 8-14 8-24 0-34z" fill="#7fd9d0" opacity=".85" />
                                    </svg>
                                    <?php if ($i === 0): ?>
                                        <div class="hero-script d-none d-md-block">Because<br>your health<br><span>matters <i class="fa-regular fa-heart"></i></span></div>
                                    <?php endif; ?>
                                    <?php if ($img): ?>
                                        <?php $framePhoto = $i > 0 && preg_match('/\.(jpe?g)$/i', $img); ?>
                                        <div class="hero-photo<?= $framePhoto ? ' hero-photo--framed' : '' ?>">
                                            <img src="<?= e($img) ?>" alt="<?= e($s['headline'] . ' ' . $s['highlight']) ?>"
                                                <?= $i === 0 ? '' : 'loading="lazy"' ?>>
                                        </div>
                                    <?php else: ?>
                                        <div class="hero-placeholder"><i class="fa-solid fa-user-doctor"></i><i class="fa-solid fa-heart"></i></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (count($slides) > 1): ?>
            <button class="hero-ctrl prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
            <button class="hero-ctrl next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== 5. SHOP BY CATEGORY ===================== -->
<section class="category-panel container">
    <div class="panel-card">
        <div class="section-title">
            <h2>Shop by Category</h2>
            <a href="<?= e(url('products.php')) ?>" class="view-all d-none d-sm-inline">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <?php if ($categories): ?>
            <div class="category-carousel">
                <button class="cat-nav prev" id="catPrev" type="button" aria-label="Scroll categories left">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <div class="category-grid" id="categoryGrid">
                    <?php foreach ($categories as $c):
                        $cimg = category_image($c); ?>
                        <a class="cat-card" href="<?= e(url('products.php?category=' . urlencode($c['slug']))) ?>">
                            <span class="cat-icon">
                                <?php if ($cimg): ?><img src="<?= e($cimg) ?>" alt="<?= e($c['category_name']) ?>">
                                <?php else: ?><i class="fa-solid <?= e($c['icon_class'] ?: 'fa-capsules') ?>"></i><?php endif; ?>
                            </span>
                            <?= e($c['category_name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <button class="cat-nav next" id="catNext" type="button" aria-label="Scroll categories right">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
        <?php else: ?>
            <p class="text-center mb-0">No categories available yet.</p>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== 6. FEATURED PRODUCTS ===================== -->
<section class="home-section home-featured">
    <div class="container">
        <div class="section-head">
            <div class="section-title">
                <h2>Featured Products</h2>
                <a href="<?= e(url('products.php?featured=1')) ?>" class="view-all d-none d-sm-inline">View All <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <p class="section-sub">Hand-picked healthcare essentials trusted by our customers.</p>
        </div>
        <?php if ($featured): ?>
            <div class="row g-4">
                <?php foreach ($featured as $p): ?>
                    <div class="col-6 col-lg-3"><?php render_product_card($p, $wishIds); ?></div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-center">No featured products available right now.</p>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== 6b. LATEST PRODUCTS ===================== -->
<section class="home-section home-latest">
    <div class="container">
        <div class="section-head">
            <div class="section-title">
                <h2>Latest Products</h2>
                <a href="<?= e(url('products.php')) ?>" class="view-all d-none d-sm-inline">View All <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <p class="section-sub">Fresh arrivals and newly stocked wellness products for your family.</p>
        </div>
        <?php if ($latest): ?>
            <div class="row g-4">
                <?php foreach ($latest as $p): ?>
                    <div class="col-6 col-lg-3"><?php render_product_card($p, $wishIds); ?></div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-center">No products available right now.</p>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== 7. BENEFITS & SERVICES ===================== -->
<section class="home-section home-services">
    <div class="container">
        <div class="section-head">
            <div class="section-title">
                <h2>Why Shop With Us</h2>
            </div>
            <p class="section-sub">Reliable service and genuine products at every step of your order.</p>
        </div>
        <div class="services-strip">
            <div class="row g-2">
                <div class="col-6 col-lg-3 service-col">
                    <div class="service-item">
                        <i class="fa-solid fa-truck-fast"></i>
                        <div>
                            <h6>Free Delivery</h6>
                            <p>On orders above <?= e(money($freeFrom)) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 service-col">
                    <div class="service-item">
                        <i class="fa-solid fa-shield-halved"></i>
                        <div>
                            <h6>Secure Payments</h6>
                            <p>Your transactions are safe</p>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 service-col">
                    <div class="service-item">
                        <i class="fa-solid fa-headset"></i>
                        <div>
                            <h6>Expert Support</h6>
                            <p>We're here to help</p>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3 service-col">
                    <div class="service-item">
                        <i class="fa-solid fa-arrows-rotate"></i>
                        <div>
                            <h6>Easy Returns</h6>
                            <p>Hassle-free returns</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===================== 8. ABOUT ADEEB MEDICAL STORE ===================== -->
<section class="home-section home-about" id="about">
    <div class="container">
        <div class="about-panel">
        <div class="row align-items-center g-4">
            <div class="col-lg-4">
                <div class="about-img">
                    <?php if ($aboutImg = (static_image_url('.', 'about.webp') ?: static_image_url('.', 'about.jpg') ?: static_image_url('.', 'about.svg'))): ?>
                        <img src="<?= e($aboutImg) ?>" alt="Adeeb Medical Store healthcare products">
                    <?php else: ?>
                        <div class="about-fallback">
                            <i class="fa-solid fa-shield-halved"></i><i class="fa-solid fa-plus"></i>
                            <i class="fa-solid fa-pills"></i><i class="fa-solid fa-leaf"></i>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5">
                <span class="pill-tag">About Us</span>
                <h2 class="about-title">More Than Just a Medical Store</h2>
                <p>At Adeeb Medical Store, we are committed to quality healthcare and trusted medical products. We provide genuine medicines, wellness essentials, and reliable service &mdash; all in one place. Your health is our priority.</p>
                <a href="<?= e(url('about.php')) ?>" class="btn-teal">Learn More <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="col-lg-3">
                <ul class="about-trust mb-0 ps-lg-4">
                    <li><i class="fa-solid fa-heart"></i><span>Trusted Healthcare<br>Products</span></li>
                    <li><i class="fa-solid fa-star"></i><span>Quality You Can Rely On</span></li>
                    <li><i class="fa-solid fa-users"></i><span>Dedicated Customer<br>Support</span></li>
                </ul>
            </div>
        </div>
        </div>
    </div>
</section>

<!-- ===================== 9. CUSTOMER TESTIMONIALS ===================== -->
<section class="home-section home-testimonials">
    <div class="container">
        <div class="section-head">
            <div class="section-title">
                <h2>What Our Customers Say</h2>
            </div>
            <p class="section-sub">Real feedback from customers who trust us with their everyday health needs.</p>
        </div>
        <?php if ($testimonials): ?>
            <div class="testi-wrap">
                <button class="testi-nav prev" id="testiPrev" type="button" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
                <div class="testi-track" id="testiTrack">
                    <?php foreach ($testimonials as $t):
                        $av = testimonial_image($t['profile_image']);
                        $rating = max(1, min(5, (int)$t['rating'])); ?>
                        <div class="testi-card">
                            <?php if ($av): ?><img class="testi-avatar" src="<?= e($av) ?>" alt="<?= e($t['customer_name']) ?>" loading="lazy">
                            <?php else: ?><span class="testi-initials"><?= e(initials($t['customer_name'])) ?></span><?php endif; ?>
                            <div>
                                <div class="stars" aria-label="<?= $rating ?> out of 5 stars">
                                    <?php for ($i = 1; $i <= 5; $i++): ?><i class="fa-solid fa-star <?= $i > $rating ? 'off' : '' ?>"></i><?php endfor; ?>
                                </div>
                                <p class="testi-text">&ldquo;<?= e($t['review']) ?>&rdquo;</p>
                                <span class="testi-name">&mdash; <?= e($t['customer_name']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button class="testi-nav next" id="testiNext" type="button" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== 10. CONTACT US ===================== -->
<section class="home-section home-contact" id="contact">
    <div class="container">
        <div class="section-head">
            <div class="section-title">
                <h2>Contact Us</h2>
            </div>
            <p class="section-sub">Have a question about products or your order? Our team is ready to help.</p>
        </div>
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="home-contact-info h-100">
                    <h4 class="mb-3">Get in Touch</h4>
                    <p class="mb-4">Have a question about products or your order? Reach out and our team will respond promptly.</p>
                    <ul class="list-unstyled mb-0">
                        <li class="d-flex align-items-start gap-3 mb-3">
                            <i class="fa-solid fa-phone mt-1"></i>
                            <div><strong>Phone</strong><br><a href="tel:<?= e(preg_replace('/[^+\d]/', '', $storePhone)) ?>"><?= e($storePhone) ?></a></div>
                        </li>
                        <li class="d-flex align-items-start gap-3 mb-3">
                            <i class="fa-solid fa-envelope mt-1"></i>
                            <div><strong>Email</strong><br><a href="mailto:<?= e($storeEmail) ?>"><?= e($storeEmail) ?></a></div>
                        </li>
                        <li class="d-flex align-items-start gap-3">
                            <i class="fa-solid fa-location-dot mt-1"></i>
                            <div><strong>Address</strong><br><?= e($storeAddress) ?></div>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="home-contact-form h-100">
                    <h4 class="mb-3">Send a Message</h4>
                    <form action="<?= e(url('contact.php')) ?>" method="post" class="row g-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="col-md-6">
                            <label class="form-label" for="hc_name">Full Name</label>
                            <input type="text" class="form-control" id="hc_name" name="name" required maxlength="100" placeholder="Your name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="hc_email">Email</label>
                            <input type="email" class="form-control" id="hc_email" name="email" required maxlength="150" placeholder="you@example.com">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="hc_subject">Subject</label>
                            <input type="text" class="form-control" id="hc_subject" name="subject" required maxlength="150" placeholder="How can we help?">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="hc_message">Message</label>
                            <textarea class="form-control" id="hc_message" name="message" rows="4" required maxlength="2000" placeholder="Write your message..."></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn-teal">
                                <i class="fa-solid fa-paper-plane me-2"></i>
                                Send Message
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/includes/footer.php';
