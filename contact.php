<?php
/**
 * File:   medicare/contact.php
 * Role:   Contact page + form. Messages are stored in contact_messages and
 *         appear in the admin panel inbox.
 */
require_once __DIR__ . '/includes/init.php';

$pageTitle = 'Contact Us';
$errors = [];
$old = ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];

if (is_logged_in()) {
    $u = current_user();
    if ($u) {
        $old['name']  = $u['full_name'];
        $old['email'] = $u['email'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Security token expired. Please refresh the page and try again.';
    }
    foreach ($old as $k => $v) {
        $old[$k] = post_str($k);
    }
    $old['message'] = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 2000);

    if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 100) {
        $errors[] = 'Please enter your name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (mb_strlen($old['subject']) < 2 || mb_strlen($old['subject']) > 150) {
        $errors[] = 'Please enter a subject (2–150 characters).';
    }
    if (mb_strlen($old['message']) < 10) {
        $errors[] = 'Please write a message of at least 10 characters.';
    }

    if (!$errors) {
        $st = db()->prepare('INSERT INTO contact_messages (name, email, subject, message, is_read)
                             VALUES (?, ?, ?, ?, 0)');
        $st->execute([$old['name'], $old['email'], $old['subject'], $old['message']]);
        flash_set('success', 'Thank you! Your message has been sent. Our team will reply to you soon.');
        header('Location: ' . url('contact.php'));
        exit;
    }
}

$phone   = setting('store_phone', '+92 300 1234567');
$email   = setting('store_email', 'support@adeebmedicalstore.com');
$address = setting('store_address', 'Shop 12, Main Boulevard, Karachi, Pakistan');

require __DIR__ . '/includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1>Contact Us</h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / Contact</div>
    </div>
</section>

<div class="container pb-5">
    <?= render_flashes() ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="contact-info">
                <h3>We're here to help</h3>
                <p>Questions about a medicine or an order? Send us a message and our team will get back to you.</p>

                <div class="contact-item">
                    <span><i class="fa-solid fa-phone"></i></span>
                    <div><small>Call us</small><a href="tel:<?= e(preg_replace('/[^+\d]/', '', $phone)) ?>"><?= e($phone) ?></a></div>
                </div>
                <div class="contact-item">
                    <span><i class="fa-solid fa-envelope"></i></span>
                    <div><small>Email</small><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></div>
                </div>
                <div class="contact-item">
                    <span><i class="fa-solid fa-location-dot"></i></span>
                    <div><small>Visit us</small><p><?= e($address) ?></p></div>
                </div>
                <div class="contact-item">
                    <span><i class="fa-regular fa-clock"></i></span>
                    <div><small>Opening hours</small><p>Mon – Sat: 9:00 AM – 10:00 PM</p></div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="content-card">
                <h3 class="mb-3">Send a Message</h3>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <?php foreach (array_unique($errors) as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('contact.php')) ?>" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mc-field"><label for="name">Your name <span class="req">*</span></label>
                                <input type="text" id="name" name="name" maxlength="100" value="<?= e($old['name']) ?>" required></div>
                        </div>
                        <div class="col-md-6">
                            <div class="mc-field"><label for="email">Email address <span class="req">*</span></label>
                                <input type="email" id="email" name="email" maxlength="150" value="<?= e($old['email']) ?>" required></div>
                        </div>
                        <div class="col-12">
                            <div class="mc-field"><label for="subject">Subject <span class="req">*</span></label>
                                <input type="text" id="subject" name="subject" maxlength="150" value="<?= e($old['subject']) ?>" required
                                       placeholder="e.g. Question about my order"></div>
                        </div>
                        <div class="col-12">
                            <div class="mc-field"><label for="message">Message <span class="req">*</span></label>
                                <textarea id="message" name="message" rows="6" maxlength="2000" required
                                          placeholder="Tell us how we can help..."><?= e($old['message']) ?></textarea></div>
                        </div>
                    </div>
                    <button type="submit" class="btn-teal mt-3"><i class="fa-solid fa-paper-plane"></i> Send Message</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
