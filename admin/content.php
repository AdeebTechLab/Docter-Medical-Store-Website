<?php
/**
 * File:   medicare/admin/content.php
 * Role:   Homepage promotional content: hero slides and customer testimonials
 *         (add / edit / delete / image upload / active status / ordering).
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Homepage Content';
$adminSubtitle = 'Manage the hero slides and testimonials customers see on the homepage.';
$adminActive   = 'content';

$tab = get_str('tab') === 'testimonials' ? 'testimonials' : 'hero';
$errors = [];

/* ------------------------------------------------------------------ POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    /* ---------------- HERO SLIDES ---------------- */
    if (in_array($action, ['save_hero', 'delete_hero'], true)) {
        $tab = 'hero';
        $id  = (int)($_POST['id'] ?? 0);

        if ($action === 'delete_hero') {
            $st = db()->prepare('SELECT image FROM hero_slides WHERE slide_id = ?');
            $st->execute([$id]);
            $img = $st->fetchColumn();
            if ($img !== false) {
                db()->prepare('DELETE FROM hero_slides WHERE slide_id = ?')->execute([$id]);
                admin_delete_upload('hero', $img);
                admin_flash('success', 'Hero slide deleted.');
            } else {
                admin_flash('danger', 'Hero slide not found.');
            }
            admin_redirect('content.php?tab=hero');
        }

        $tagline     = mb_substr(post_str('tagline'), 0, 80);
        $headline    = mb_substr(post_str('headline'), 0, 120);
        $highlight   = mb_substr(post_str('highlight'), 0, 60);
        $subtitle    = mb_substr(post_str('subtitle'), 0, 255);
        $buttonText  = mb_substr(post_str('button_text'), 0, 40) ?: 'Shop Now';
        $buttonLink  = mb_substr(post_str('button_link'), 0, 150) ?: 'products.php';
        $sortOrder   = (int)post_str('sort_order');
        $isActive    = isset($_POST['is_active']) ? 1 : 0;

        if ($tagline === '' || $headline === '' || $highlight === '' || $subtitle === '') {
            $errors[] = 'Tagline, headline, highlight and subtitle are all required.';
        }

        $oldImage = null;
        if ($id > 0) {
            $st = db()->prepare('SELECT image FROM hero_slides WHERE slide_id = ?');
            $st->execute([$id]);
            $oldImage = $st->fetchColumn();
            if ($oldImage === false) $errors[] = 'Hero slide not found.';
        }

        $uploadError = null;
        $newImage = admin_upload_image('image', 'hero', $uploadError);
        if ($uploadError !== null) $errors[] = $uploadError;

        /* New slides need either an upload or a bundled image name. */
        $imageName = post_str('image_name');
        if (!$id && !$newImage && $imageName === '') {
            $errors[] = 'Upload a hero image or enter a bundled image file name (e.g. hero-1.jpg).';
        }

        if (!$errors) {
            $image = $newImage ?? ($imageName !== '' ? $imageName : $oldImage);
            if ($id > 0) {
                db()->prepare('UPDATE hero_slides
                    SET tagline=?, headline=?, highlight=?, subtitle=?, image=?, button_text=?, button_link=?, sort_order=?, is_active=?
                    WHERE slide_id=?')
                    ->execute([$tagline, $headline, $highlight, $subtitle, $image, $buttonText, $buttonLink, $sortOrder, $isActive, $id]);
                if ($newImage && $oldImage && $newImage !== $oldImage) admin_delete_upload('hero', $oldImage);
                admin_flash('success', 'Hero slide updated.');
            } else {
                db()->prepare('INSERT INTO hero_slides
                    (tagline, headline, highlight, subtitle, image, button_text, button_link, sort_order, is_active)
                    VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$tagline, $headline, $highlight, $subtitle, $image, $buttonText, $buttonLink, $sortOrder, $isActive]);
                admin_flash('success', 'Hero slide added to the homepage.');
            }
            admin_redirect('content.php?tab=hero');
        }
        if ($newImage) admin_delete_upload('hero', $newImage);
    }

    /* ---------------- TESTIMONIALS ---------------- */
    if (in_array($action, ['save_testimonial', 'delete_testimonial'], true)) {
        $tab = 'testimonials';
        $id  = (int)($_POST['id'] ?? 0);

        if ($action === 'delete_testimonial') {
            $st = db()->prepare('SELECT profile_image FROM testimonials WHERE testimonial_id = ?');
            $st->execute([$id]);
            $img = $st->fetchColumn();
            if ($img !== false) {
                db()->prepare('DELETE FROM testimonials WHERE testimonial_id = ?')->execute([$id]);
                admin_delete_upload('testimonials', $img);
                admin_flash('success', 'Testimonial deleted.');
            } else {
                admin_flash('danger', 'Testimonial not found.');
            }
            admin_redirect('content.php?tab=testimonials');
        }

        $name    = mb_substr(post_str('customer_name'), 0, 100);
        $rating  = max(1, min(5, (int)post_str('rating')));
        $review  = mb_substr(post_str('review'), 0, 255);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $review === '') {
            $errors[] = 'Customer name and review text are required.';
        }

        $oldImage = null;
        if ($id > 0) {
            $st = db()->prepare('SELECT profile_image FROM testimonials WHERE testimonial_id = ?');
            $st->execute([$id]);
            $oldImage = $st->fetchColumn();
            if ($oldImage === false) $errors[] = 'Testimonial not found.';
        }

        $uploadError = null;
        $newImage = admin_upload_image('image', 'testimonials', $uploadError);
        if ($uploadError !== null) $errors[] = $uploadError;

        if (!$errors) {
            $image = $newImage ?? $oldImage;
            if ($id > 0) {
                db()->prepare('UPDATE testimonials SET customer_name=?, profile_image=?, rating=?, review=?, is_active=? WHERE testimonial_id=?')
                    ->execute([$name, $image, $rating, $review, $isActive, $id]);
                if ($newImage && $oldImage && $newImage !== $oldImage) admin_delete_upload('testimonials', $oldImage);
                admin_flash('success', 'Testimonial updated.');
            } else {
                db()->prepare('INSERT INTO testimonials (customer_name, profile_image, rating, review, is_active) VALUES (?,?,?,?,?)')
                    ->execute([$name, $image, $rating, $review, $isActive]);
                admin_flash('success', 'Testimonial added.');
            }
            admin_redirect('content.php?tab=testimonials');
        }
        if ($newImage) admin_delete_upload('testimonials', $newImage);
    }
}

/* ------------------------------------------------------------- edit records */
$editHero = ['slide_id' => 0, 'tagline' => '', 'headline' => '', 'highlight' => '', 'subtitle' => '',
             'image' => '', 'button_text' => 'Shop Now', 'button_link' => 'products.php', 'sort_order' => 0, 'is_active' => 1];
$editTestimonial = ['testimonial_id' => 0, 'customer_name' => '', 'profile_image' => null,
                    'rating' => 5, 'review' => '', 'is_active' => 1];

$editId = (int)get_str('edit');
if ($tab === 'hero' && $editId > 0) {
    $st = db()->prepare('SELECT * FROM hero_slides WHERE slide_id = ?');
    $st->execute([$editId]);
    $found = $st->fetch();
    if ($found) $editHero = $found;
}
if ($tab === 'testimonials' && $editId > 0) {
    $st = db()->prepare('SELECT * FROM testimonials WHERE testimonial_id = ?');
    $st->execute([$editId]);
    $found = $st->fetch();
    if ($found) $editTestimonial = $found;
}

/* Keep values after a hero validation error */
if ($errors && ($_POST['action'] ?? '') === 'save_hero') {
    $editHero = array_merge($editHero, [
        'slide_id' => (int)($_POST['id'] ?? 0), 'tagline' => post_str('tagline'),
        'headline' => post_str('headline'), 'highlight' => post_str('highlight'),
        'subtitle' => post_str('subtitle'), 'image' => post_str('image_name'),
        'button_text' => post_str('button_text'), 'button_link' => post_str('button_link'),
        'sort_order' => (int)post_str('sort_order'), 'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ]);
}
if ($errors && ($_POST['action'] ?? '') === 'save_testimonial') {
    $editTestimonial = array_merge($editTestimonial, [
        'testimonial_id' => (int)($_POST['id'] ?? 0), 'customer_name' => post_str('customer_name'),
        'rating' => (int)post_str('rating'), 'review' => post_str('review'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ]);
}

$heroSlides   = db()->query('SELECT * FROM hero_slides ORDER BY sort_order, slide_id')->fetchAll();
$testimonials = db()->query('SELECT * FROM testimonials ORDER BY testimonial_id DESC')->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<ul class="nav nav-pills mc-content-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'hero' ? 'active' : '' ?>" href="<?= e(admin_url('content.php?tab=hero')) ?>">
            <i class="fa-solid fa-images me-1"></i> Hero Slides <span class="mc-badge mc-badge-soft ms-1"><?= count($heroSlides) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'testimonials' ? 'active' : '' ?>" href="<?= e(admin_url('content.php?tab=testimonials')) ?>">
            <i class="fa-solid fa-comment-dots me-1"></i> Testimonials <span class="mc-badge mc-badge-soft ms-1"><?= count($testimonials) ?></span>
        </a>
    </li>
</ul>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach (array_unique($errors) as $err): ?><div><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($tab === 'hero'): ?>
<div class="row g-3">
    <div class="col-xl-7">
        <div class="mc-card">
            <div class="mc-card-head"><div><h2>Hero Slides</h2><p>Shown in the homepage slider in sort order.</p></div></div>
            <div class="table-responsive">
                <table class="table admin-table">
                    <thead><tr><th>Slide</th><th>Text</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($heroSlides as $h): ?>
                        <tr>
                            <td><img class="tbl-thumb" style="width:74px" src="<?= e(hero_image($h['image']) ?: asset('images/placeholder.svg')) ?>" alt=""></td>
                            <td>
                                <span class="tbl-title"><?= e($h['headline']) ?> <span style="color:var(--mc-teal)"><?= e($h['highlight']) ?></span></span>
                                <span class="tbl-sub"><?= e($h['tagline']) ?></span>
                            </td>
                            <td><?= (int)$h['sort_order'] ?></td>
                            <td><?= admin_active_badge($h['is_active']) ?></td>
                            <td>
                                <div class="tbl-actions">
                                    <a class="icon-btn teal" href="<?= e(admin_url('content.php?tab=hero&edit=' . (int)$h['slide_id'])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" class="m-0" data-confirm="Delete this hero slide?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_hero">
                                        <input type="hidden" name="id" value="<?= (int)$h['slide_id'] ?>">
                                        <button type="submit" class="icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$heroSlides): ?>
                        <tr><td colspan="5"><div class="admin-empty"><i class="fa-solid fa-images"></i><p class="mb-0">No hero slides.</p></div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="mc-card">
            <div class="mc-card-head">
                <div><h2><?= $editHero['slide_id'] ? 'Edit Slide' : 'Add Hero Slide' ?></h2><p>Keep headlines short for the best look.</p></div>
                <?php if ($editHero['slide_id']): ?><a href="<?= e(admin_url('content.php?tab=hero')) ?>" class="icon-btn"><i class="fa-solid fa-xmark"></i></a><?php endif; ?>
            </div>
            <div class="mc-card-body">
                <form method="post" action="<?= e(admin_url('content.php?tab=hero')) ?>" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_hero">
                    <input type="hidden" name="id" value="<?= (int)$editHero['slide_id'] ?>">

                    <label class="mc-label" for="tagline">Tagline <span class="req">*</span></label>
                    <input class="mc-input" id="tagline" name="tagline" maxlength="80" value="<?= e($editHero['tagline']) ?>" required>

                    <div class="row g-2 mt-0">
                        <div class="col-7">
                            <label class="mc-label" for="headline">Headline <span class="req">*</span></label>
                            <input class="mc-input" id="headline" name="headline" maxlength="120" value="<?= e($editHero['headline']) ?>" required>
                        </div>
                        <div class="col-5">
                            <label class="mc-label" for="highlight">Highlight <span class="req">*</span></label>
                            <input class="mc-input" id="highlight" name="highlight" maxlength="60" value="<?= e($editHero['highlight']) ?>" required>
                        </div>
                    </div>

                    <label class="mc-label mt-3" for="subtitle">Subtitle <span class="req">*</span></label>
                    <textarea class="mc-textarea" id="subtitle" name="subtitle" rows="2" maxlength="255" required><?= e($editHero['subtitle']) ?></textarea>

                    <div class="row g-2 mt-0">
                        <div class="col-6">
                            <label class="mc-label" for="button_text">Button text</label>
                            <input class="mc-input" id="button_text" name="button_text" maxlength="40" value="<?= e($editHero['button_text']) ?>">
                        </div>
                        <div class="col-6">
                            <label class="mc-label" for="button_link">Button link</label>
                            <input class="mc-input" id="button_link" name="button_link" maxlength="150" value="<?= e($editHero['button_link']) ?>">
                        </div>
                    </div>

                    <label class="mc-label mt-3">Hero image</label>
                    <img id="heroPreview" class="image-preview mb-2" style="max-width:100%;height:110px"
                         src="<?= e(hero_image($editHero['image']) ?: asset('images/placeholder.svg')) ?>" alt="">
                    <input type="file" class="mc-input" name="image" accept="image/jpeg,image/png,image/webp"
                           data-preview="#heroPreview">

                    <label class="mc-label mt-3" for="image_name">Or use a bundled image file name</label>
                    <input class="mc-input" id="image_name" name="image_name" maxlength="255"
                           value="<?= e($editHero['image']) ?>" placeholder="hero-1.jpg">

                    <div class="row g-2 mt-0">
                        <div class="col-6">
                            <label class="mc-label" for="sort_order">Sort order</label>
                            <input type="number" class="mc-input" id="sort_order" name="sort_order" value="<?= (int)$editHero['sort_order'] ?>">
                        </div>
                        <div class="col-6 d-flex align-items-end">
                            <label class="mc-check"><input type="checkbox" name="is_active" value="1" <?= $editHero['is_active'] ? 'checked' : '' ?>> Active</label>
                        </div>
                    </div>

                    <button type="submit" class="btn-mc w-100 mt-3"><i class="fa-solid fa-floppy-disk"></i> <?= $editHero['slide_id'] ? 'Save Slide' : 'Add Slide' ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<div class="row g-3">
    <div class="col-xl-7">
        <div class="mc-card">
            <div class="mc-card-head"><div><h2>Customer Testimonials</h2><p>Displayed in the homepage testimonial slider.</p></div></div>
            <div class="table-responsive">
                <table class="table admin-table">
                    <thead><tr><th>Photo</th><th>Customer</th><th>Rating</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($testimonials as $t): ?>
                        <tr>
                            <td><img class="tbl-thumb rounded-circle" src="<?= e(testimonial_image($t['profile_image']) ?: asset('images/placeholder.svg')) ?>" alt=""></td>
                            <td>
                                <span class="tbl-title"><?= e($t['customer_name']) ?></span>
                                <span class="tbl-sub"><?= e(mb_strimwidth($t['review'], 0, 60, '…')) ?></span>
                            </td>
                            <td>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fa-solid fa-star" style="font-size:.65rem;color:<?= $i <= (int)$t['rating'] ? '#e6a817' : '#d8e4e4' ?>"></i>
                                <?php endfor; ?>
                            </td>
                            <td><?= admin_active_badge($t['is_active']) ?></td>
                            <td>
                                <div class="tbl-actions">
                                    <a class="icon-btn teal" href="<?= e(admin_url('content.php?tab=testimonials&edit=' . (int)$t['testimonial_id'])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" class="m-0" data-confirm="Delete this testimonial?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_testimonial">
                                        <input type="hidden" name="id" value="<?= (int)$t['testimonial_id'] ?>">
                                        <button type="submit" class="icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$testimonials): ?>
                        <tr><td colspan="5"><div class="admin-empty"><i class="fa-solid fa-comment-dots"></i><p class="mb-0">No testimonials.</p></div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="mc-card">
            <div class="mc-card-head">
                <div><h2><?= $editTestimonial['testimonial_id'] ? 'Edit Testimonial' : 'Add Testimonial' ?></h2><p>Photo is optional; initials are shown otherwise.</p></div>
                <?php if ($editTestimonial['testimonial_id']): ?><a href="<?= e(admin_url('content.php?tab=testimonials')) ?>" class="icon-btn"><i class="fa-solid fa-xmark"></i></a><?php endif; ?>
            </div>
            <div class="mc-card-body">
                <form method="post" action="<?= e(admin_url('content.php?tab=testimonials')) ?>" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_testimonial">
                    <input type="hidden" name="id" value="<?= (int)$editTestimonial['testimonial_id'] ?>">

                    <label class="mc-label" for="customer_name">Customer name <span class="req">*</span></label>
                    <input class="mc-input" id="customer_name" name="customer_name" maxlength="100" value="<?= e($editTestimonial['customer_name']) ?>" required>

                    <label class="mc-label mt-3" for="rating">Rating</label>
                    <select class="mc-select" id="rating" name="rating">
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?= $i ?>" <?= (int)$editTestimonial['rating'] === $i ? 'selected' : '' ?>><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option>
                        <?php endfor; ?>
                    </select>

                    <label class="mc-label mt-3" for="review">Review <span class="req">*</span></label>
                    <textarea class="mc-textarea" id="review" name="review" rows="3" maxlength="255" required><?= e($editTestimonial['review']) ?></textarea>

                    <label class="mc-label mt-3">Photo</label>
                    <div class="d-flex gap-2 align-items-start">
                        <img id="testiPreview" class="image-preview rounded-circle" style="width:70px;height:70px;max-width:70px"
                             src="<?= e(testimonial_image($editTestimonial['profile_image']) ?: asset('images/placeholder.svg')) ?>" alt="">
                        <input type="file" class="mc-input" name="image" accept="image/jpeg,image/png,image/webp" data-preview="#testiPreview">
                    </div>

                    <label class="mc-check mt-3"><input type="checkbox" name="is_active" value="1" <?= $editTestimonial['is_active'] ? 'checked' : '' ?>> Active on homepage</label>

                    <button type="submit" class="btn-mc w-100 mt-3"><i class="fa-solid fa-floppy-disk"></i> <?= $editTestimonial['testimonial_id'] ? 'Save Testimonial' : 'Add Testimonial' ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<style>
.mc-content-tabs .nav-link{font-size:.82rem;font-weight:600;color:#557079;border-radius:10px;padding:8px 16px;background:#fff;border:1px solid var(--mc-border);margin-right:6px}
.mc-content-tabs .nav-link.active{background:var(--mc-teal);border-color:var(--mc-teal);color:#fff}
</style>

<?php require __DIR__ . '/includes/footer.php'; ?>
