<?php
/**
 * File:   medicare/info.php
 * Role:   Static information pages linked from the footer:
 *         ?page=faq | shipping | returns | privacy | terms | sitemap |
 *               consultation | delivery | health-tips | wellness-guide
 */
require_once __DIR__ . '/includes/init.php';

$free   = money(setting('free_delivery_threshold', 3000));
$charge = money(setting('delivery_charge', 200));
$phone  = setting('store_phone', '+92 300 1234567');
$email  = setting('store_email', 'support@medicare.com');

$pages = [
  'faq' => ['Frequently Asked Questions', [
      ['How do I place an order?', 'Create an account, add products to your cart and check out using Cash on Delivery.'],
      ['Which payment methods do you accept?', 'We currently accept Cash on Delivery (COD) only. You pay the courier when your order arrives.'],
      ['How can I track my order?', 'Log in and open My Orders to see the status of every order.'],
  ]],
  'shipping' => ['Shipping Policy', [
      ['Delivery charges', "A delivery charge of $charge applies to orders below $free. Orders of $free or more qualify for free delivery."],
      ['Delivery time', 'Orders are usually delivered within 1-3 working days in major cities and 3-5 working days elsewhere.'],
      ['Order confirmation', 'You will see your order status update as it is confirmed, shipped and delivered.'],
  ]],
  'returns' => ['Return Policy', [
      ['Eligible returns', 'Unopened and undamaged products can be returned within 7 days of delivery.'],
      ['Non-returnable items', 'For safety reasons, opened medicines and temperature-sensitive products cannot be returned.'],
      ['Wrong or damaged items', "Contact us at $email within 48 hours of delivery and we will replace the item or refund you."],
  ]],
  'privacy' => ['Privacy Policy', [
      ['Information we collect', 'We collect the details you provide when registering, ordering or contacting us: name, email, phone, address.'],
      ['How we use it', 'Your information is used only to process orders and provide support.'],
      ['Security', 'Passwords are stored as secure hashes and we never share your personal data with third parties for marketing.'],
  ]],
  'terms' => ['Terms & Conditions', [
      ['Use of the website', 'By using Adeeb Medical Store you agree to provide accurate information and to use the site only for lawful purposes.'],
      ['Pricing', 'Prices are in PKR and may change without notice. The price at checkout is the price you pay.'],
  ]],
  'consultation' => ['Consultation', [
      ['Talk to our pharmacists', "Our qualified pharmacists can answer questions about medicines, dosage and side effects. Call $phone or email $email."],
      ['Important', 'Pharmacist advice does not replace a visit to your doctor in an emergency.'],
  ]],
  'delivery' => ['Medicine Delivery', [
      ['Home delivery', "We deliver genuine medicines to your door. Orders above $free ship free; otherwise a $charge delivery charge applies."],
      ['Cash on Delivery', 'Pay when you receive your order. No online payment is required.'],
  ]],
  'health-tips' => ['Health Tips', [
      ['Stay hydrated', 'Drink enough water through the day, especially in hot weather.'],
      ['Take medicines correctly', 'Follow the dose and duration advised by your doctor or pharmacist and complete antibiotic courses.'],
      ['Move and rest', 'Aim for 30 minutes of activity most days and 7-8 hours of sleep.'],
  ]],
  'wellness-guide' => ['Wellness Guide', [
      ['Balanced nutrition', 'A varied diet of fruits, vegetables, whole grains and protein covers most daily needs; supplements fill gaps.'],
      ['Know your numbers', 'Check blood pressure and blood glucose regularly if you are at risk. Home monitors make this easy.'],
      ['Check expiry dates', 'Never use expired medicines and store them away from heat and moisture.'],
  ]],
];

$key = $_GET['page'] ?? '';
$isSitemap = ($key === 'sitemap');
if ($isSitemap)                       { $title = 'Sitemap'; }
elseif (isset($pages[$key]))          { $title = $pages[$key][0]; }
else                                  { http_response_code(404); $title = 'Page Not Found'; }

$pageTitle = $title;
require_once __DIR__ . '/includes/header.php';
?>
<section class="page-banner">
    <div class="container">
        <h1><?= e($title) ?></h1>
        <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a> / <?= e($title) ?></div>
    </div>
</section>

<div class="container pb-4">
    <div class="content-card">
    <?php if ($isSitemap): ?>
        <ul class="sitemap-list">
            <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
            <li><a href="<?= e(url('products.php')) ?>">All Products</a></li>
            <?php foreach (get_categories() as $c): ?>
                <li><a href="<?= e(url('products.php?category=' . urlencode($c['slug']))) ?>"><?= e($c['category_name']) ?></a></li>
            <?php endforeach; ?>
            <li><a href="<?= e(url('products.php?offers=1')) ?>">Offers</a></li>
            <li><a href="<?= e(url('about.php')) ?>">About Us</a></li>
            <li><a href="<?= e(url('contact.php')) ?>">Contact</a></li>
            <li><a href="<?= e(url('user/login.php')) ?>">Login / Register</a></li>
            <?php foreach ($pages as $k => $pg): ?>
                <li><a href="<?= e(url('info.php?page=' . $k)) ?>"><?= e($pg[0]) ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php elseif (isset($pages[$key])): ?>
        <?php foreach ($pages[$key][1] as [$h, $txt]): ?>
            <h4><?= e($h) ?></h4>
            <p><?= e($txt) ?></p>
        <?php endforeach; ?>
    <?php else: ?>
        <p>The page you are looking for does not exist.</p>
        <a href="<?= e(url('index.php')) ?>" class="btn-teal">Back to Home</a>
    <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
