<?php
/**
 * File:   medicare/includes/footer.php
 * Role:   Dark teal footer (4 columns + app download), copyright bar, scroll-to-top
 *         button, toast container and the JS libraries. Included at the bottom of every page.
 */
$supportPhone = setting('store_phone', '+92 300 1234567');
$supportEmail = setting('store_email', 'support@adeebmedicalstore.com');
?>

<!-- ===================== 11. FOOTER ===================== -->
<footer class="site-footer">
    <div class="container">
        <div class="row gy-4">
            <div class="col-lg-3 col-md-6">
                <a href="<?= e(url('index.php')) ?>" class="brand brand-light brand-footer-logo-wrap">
                    <img src="<?= e(asset('images/logo.webp')) ?>" alt="Adeeb Medical Store" class="brand-logo-footer" style="height:42px;width:auto;max-width:200px;object-fit:contain;">
                </a>
                <p class="mt-3 footer-tag"><?= e(SITE_TAGLINE) ?></p>
                <div class="footer-social">
                    <a href="https://facebook.com" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://instagram.com" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://youtube.com" target="_blank" rel="noopener" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
                    <a href="https://linkedin.com" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
                    <a href="https://twitter.com" target="_blank" rel="noopener" aria-label="Twitter"><i class="fa-brands fa-twitter"></i></a>
                </div>
            </div>

            <div class="col-lg-2 col-md-6 col-6">
                <h5>Quick Links</h5>
                <ul class="footer-links">
                    <li><a href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-house"></i> Home</a></li>
                    <li><a href="<?= e(url('products.php?category=medicines')) ?>"><i class="fa-solid fa-pills"></i> Medicines</a></li>
                    <li><a href="<?= e(url('products.php?category=wellness')) ?>"><i class="fa-solid fa-heart"></i> Health &amp; Wellness</a></li>
                    <li><a href="<?= e(url('about.php')) ?>"><i class="fa-solid fa-circle-info"></i> About Us</a></li>
                    <li><a href="<?= e(url('contact.php')) ?>"><i class="fa-solid fa-envelope"></i> Contact Us</a></li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6 col-6">
                <h5>Customer Support</h5>
                <ul class="footer-links">
                    <li><a href="tel:<?= e(preg_replace('/[^+\d]/', '', $supportPhone)) ?>"><i class="fa-solid fa-phone"></i> <?= e($supportPhone) ?></a></li>
                    <li><a href="mailto:<?= e($supportEmail) ?>"><i class="fa-solid fa-envelope"></i> <?= e($supportEmail) ?></a></li>
                    <li><a href="<?= e(url('info.php?page=faq')) ?>"><i class="fa-solid fa-comments"></i> FAQs</a></li>
                    <li><a href="<?= e(url('info.php?page=shipping')) ?>"><i class="fa-solid fa-truck"></i> Shipping Policy</a></li>
                    <li><a href="<?= e(url('info.php?page=returns')) ?>"><i class="fa-solid fa-rotate-left"></i> Return Policy</a></li>
                </ul>
            </div>

            <div class="col-lg-2 col-md-6 col-6">
                <h5>Our Services</h5>
                <ul class="footer-links">
                    <li><a href="<?= e(url('info.php?page=consultation')) ?>"><i class="fa-solid fa-user-doctor"></i> Consultation</a></li>
                    <li><a href="<?= e(url('info.php?page=delivery')) ?>"><i class="fa-solid fa-motorcycle"></i> Medicine Delivery</a></li>
                    <li><a href="<?= e(url('info.php?page=health-tips')) ?>"><i class="fa-solid fa-lightbulb"></i> Health Tips</a></li>
                    <li><a href="<?= e(url('info.php?page=wellness-guide')) ?>"><i class="fa-solid fa-book-medical"></i> Wellness Guide</a></li>
                </ul>
            </div>

            <div class="col-lg-2 col-md-6 col-6">
                <h5>Download Our App</h5>
                <a href="https://play.google.com" target="_blank" rel="noopener" class="app-btn">
                    <i class="fa-brands fa-google-play"></i><span><small>GET IT ON</small>Google Play</span>
                </a>
                <a href="https://apps.apple.com" target="_blank" rel="noopener" class="app-btn">
                    <i class="fa-brands fa-apple"></i><span><small>Download on the</small>App Store</span>
                </a>
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> <a href="<?= e(url('admin/login.php')) ?>" class="footer-store-link">Adeeb Medical Store</a>. All rights reserved.</span>
            <span class="footer-legal">
                <a href="<?= e(url('info.php?page=privacy')) ?>">Privacy Policy</a> |
                <a href="<?= e(url('info.php?page=terms')) ?>">Terms &amp; Conditions</a> |
                <a href="<?= e(url('info.php?page=sitemap')) ?>">Sitemap</a>
            </span>
        </div>
    </div>
</footer>


<button type="button" id="scrollTop" class="scroll-top" aria-label="Back to top"><i class="fa-solid fa-arrow-up"></i></button>

<!-- Toast notifications (filled by assets/js/main.js) -->
<div class="toast-container position-fixed top-0 end-0 p-3" id="toastBox" style="z-index:2000"></div>

<script>window.MC = { base: <?= json_encode(BASE_URL) ?> };</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/main.js')) ?>"></script>
<?php if (!empty($extraJs)) echo $extraJs; ?>
</body>
</html>
