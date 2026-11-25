<?php
/**
 * File:   medicare/admin/includes/footer.php
 * Role:   Closes the admin layout and loads shared scripts.
 */
?>
        </main>

        <footer class="admin-footer">
            <div class="admin-footer-inner">
                <div class="admin-footer-brand">
                    <span class="admin-footer-logo">
                        <img src="<?= e(asset('images/logo.webp')) ?>" alt="Adeeb Medical Store">
                    </span>
                    <span class="admin-footer-brand-text">
                        <strong>Adeeb Medical Store</strong>
                        <small>Your Trusted Healthcare Partner</small>
                    </span>
                </div>
                <div class="admin-footer-meta">
                    <span>&copy; <?= date('Y') ?> Adeeb Medical Store. Admin Panel.</span>
                    <span class="admin-footer-dot" aria-hidden="true">&middot;</span>
                    <span>Local XAMPP MySQL &middot; <?= e(date('d M Y')) ?></span>
                </div>
            </div>
        </footer>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
</body>
</html>
