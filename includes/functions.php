<?php
/**
 * File:   medicare/includes/functions.php
 * Role:   Shared helpers: escaping, URLs, prices, images, CSRF, auth state,
 *         cart, wishlist, homepage data queries and the product-card renderer.
 */

/* ------------------------------------------------------------------ basics */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function url(string $path = ''): string   { return BASE_URL . ltrim($path, '/'); }
function asset(string $path): string      { return BASE_URL . 'assets/' . ltrim($path, '/'); }

/** Safe string from $_GET / $_POST (arrays and missing keys become ''). */
function get_str(string $key): string  { $v = $_GET[$key]  ?? ''; return is_string($v) ? trim($v) : ''; }
function post_str(string $key): string { $v = $_POST[$key] ?? ''; return is_string($v) ? trim($v) : ''; }

function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/* ---------------------------------------------------------------- settings */
function setting(string $key, $default = '')
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (PDOException $e) { /* table missing: fall back to defaults */ }
    }
    return $cache[$key] ?? $default;
}

/* ------------------------------------------------------------------ prices */
function money($amount): string
{
    $amount = (float)$amount;
    $dec = (floor($amount) == $amount) ? 0 : 2;
    return setting('currency_symbol', 'PKR') . ' ' . number_format($amount, $dec);
}
function effective_price(array $p): float
{
    $d = $p['discount_price'] ?? null;
    if ($d !== null && (float)$d > 0 && (float)$d < (float)$p['price']) return (float)$d;
    return (float)$p['price'];
}
function discount_percent(array $p): int
{
    $price = (float)$p['price'];
    $eff   = effective_price($p);
    return ($price > 0 && $eff < $price) ? (int)round((1 - $eff / $price) * 100) : 0;
}

/* ------------------------------------------------------------------ images */
/** Image inside assets/uploads/<folder>/ (admin uploads) or null if missing. */
function upload_image_url(string $folder, ?string $file): ?string
{
    if ($file && is_file(ROOT_PATH . 'assets/uploads/' . $folder . '/' . basename($file))) {
        return asset('uploads/' . $folder . '/' . rawurlencode(basename($file)));
    }
    return null;
}
/** Image inside assets/images/<folder>/ (static design images) or null if missing. */
function static_image_url(string $folder, ?string $file): ?string
{
    if ($file && is_file(ROOT_PATH . 'assets/images/' . $folder . '/' . basename($file))) {
        return asset('images/' . $folder . '/' . rawurlencode(basename($file)));
    }
    return null;
}
/**
 * Static design image with the same base name as a DB file.
 * Lets the shipped artwork live in assets/images while an admin upload
 * with the original filename still wins. Example: paracetamol.jpg -> paracetamol.svg
 */
function design_image_url(string $folder, ?string $file): ?string
{
    $base = pathinfo((string)$file, PATHINFO_FILENAME);
    if ($base === '') return null;
    foreach (['png', 'jpg', 'jpeg', 'webp', 'svg'] as $ext) {
        $url = static_image_url($folder, $base . '.' . $ext);
        if ($url) return $url;
    }
    return null;
}
function product_image(?string $file): string
{
    return upload_image_url('products', $file)
        ?? design_image_url('products', $file)
        ?? asset('images/placeholder.svg');
}
/** Category artwork: admin upload first, then the bundled illustration for its slug. */
function category_image(array $category): ?string
{
    $uploaded = upload_image_url('categories', $category['image'] ?? null);
    if ($uploaded) return $uploaded;
    $slug = preg_replace('/[^a-z0-9-]/', '', (string)($category['slug'] ?? ''));
    return $slug !== '' ? static_image_url('categories', $slug . '.svg') : null;
}
/** Hero artwork: admin upload first, then static file / bundled SVG with the same name. */
function hero_image(?string $file): ?string
{
    $uploaded = upload_image_url('hero', $file);
    if ($uploaded) return $uploaded;
    $base = pathinfo((string)$file, PATHINFO_FILENAME);
    if ($base !== '') {
        $png = static_image_url('hero', $base . '.png');
        if ($png) return $png;
    }
    return static_image_url('hero', $file) ?? design_image_url('hero', $file);
}
/** Testimonial photo: admin upload first, then bundled portrait. */
function testimonial_image(?string $file): ?string
{
    return upload_image_url('testimonials', $file)
        ?? static_image_url('testimonials', $file)
        ?? design_image_url('testimonials', $file);
}
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) $out .= mb_strtoupper(mb_substr($p, 0, 1));
    return $out ?: 'U';
}

/* -------------------------------------------------------------------- CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_verify(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf']) && is_string($sent) && hash_equals($_SESSION['csrf'], $sent);
}

/* -------------------------------------------------------------------- auth */
function is_logged_in(): bool { return !empty($_SESSION['user_id']); }
function current_user_id(): int { return (int)($_SESSION['user_id'] ?? 0); }

/**
 * Full customer row for the logged-in user, or null.
 * A blocked/deleted account is logged out automatically.
 */
function current_user(bool $refresh = false): ?array
{
    static $user = null;
    static $loaded = false;
    if ($loaded && !$refresh) {
        return $user;
    }
    $loaded = true;
    $user = null;
    if (!is_logged_in()) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM users WHERE user_id = ? AND status = ? LIMIT 1');
    $st->execute([current_user_id(), 'active']);
    $row = $st->fetch();
    if (!$row) {
        unset($_SESSION['user_id'], $_SESSION['user_name']);
        return null;
    }
    $user = $row;
    $_SESSION['user_name'] = $row['full_name'];
    return $user;
}

/** Customers must be signed in to view this page. */
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $next = $_SERVER['REQUEST_URI'] ?? url('index.php');
        header('Location: ' . url('user/login.php?next=' . urlencode($next)));
        exit;
    }
    return $u;
}

/** True when a string is a safe internal URL for post-login redirects. */
function safe_next_url(?string $url, string $fallback = ''): string
{
    $url = (string)$url;
    if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, "\n")) {
        return $fallback !== '' ? $fallback : url('index.php');
    }
    return $url;
}

/* -------------------------------------------------------- flash messages */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}
function flash_take(): array
{
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($list) ? $list : [];
}
/** Bootstrap alert HTML for queued messages (already escaped). */
function render_flashes(): string
{
    $html = '';
    foreach (flash_take() as $f) {
        $type = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info';
        $icon = ['success' => 'fa-circle-check', 'danger' => 'fa-circle-exclamation',
                 'warning' => 'fa-triangle-exclamation', 'info' => 'fa-circle-info'][$type];
        $html .= '<div class="alert alert-' . $type . ' alert-dismissible fade show mc-flash" role="alert">'
            . '<i class="fa-solid ' . $icon . '"></i><span>' . e($f['message']) . '</span>'
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    return $html;
}

/* --------------------------------------------------------- order badges */
function order_status_class(string $status): string
{
    return in_array($status, ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)
        ? 'status-' . $status : 'status-pending';
}
function order_status_label(string $status): string { return ucfirst($status); }

/* -------------------------------------------------------------------- cart */
/* Logged-in users: cart lives in the `cart` table. Guests: in $_SESSION['cart']. */
function cart_qty(int $productId): int
{
    if (is_logged_in()) {
        $s = db()->prepare('SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?');
        $s->execute([current_user_id(), $productId]);
        return (int)$s->fetchColumn();
    }
    return (int)($_SESSION['cart'][$productId] ?? 0);
}
function cart_count(): int
{
    if (is_logged_in()) {
        $s = db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM cart WHERE user_id = ?');
        $s->execute([current_user_id()]);
        return (int)$s->fetchColumn();
    }
    return (int)array_sum($_SESSION['cart'] ?? []);
}
/** @return array [bool success, string message] */
function cart_add(int $productId, int $qty = 1): array
{
    $qty = max(1, min($qty, 20));
    $s = db()->prepare('SELECT product_name, stock_quantity, expiry_date, is_active FROM products WHERE product_id = ?');
    $s->execute([$productId]);
    $p = $s->fetch();

    if (!$p || !$p['is_active'])                                   return [false, 'Product not found.'];
    if ($p['expiry_date'] && $p['expiry_date'] < date('Y-m-d'))   return [false, 'This product has expired and is unavailable.'];
    if ((int)$p['stock_quantity'] < 1)                             return [false, 'Sorry, this product is out of stock.'];

    $newQty = cart_qty($productId) + $qty;
    if ($newQty > (int)$p['stock_quantity']) {
        return [false, 'Only ' . (int)$p['stock_quantity'] . ' unit(s) available in stock.'];
    }

    if (is_logged_in()) {
        $s = db()->prepare('INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)');
        $s->execute([current_user_id(), $productId, $newQty]);
    } else {
        $_SESSION['cart'][$productId] = $newQty;
    }
    return [true, $p['product_name'] . ' added to your cart.'];
}

/**
 * Cart contents for the current visitor with a `cart_quantity` key on each row.
 * Logged-in customers use the `cart` table; guests use $_SESSION['cart'].
 */
function cart_items(): array
{
    if (is_logged_in()) {
        $st = db()->prepare('SELECT p.*, c.quantity AS cart_quantity
                             FROM cart c
                             JOIN products p ON p.product_id = c.product_id
                             WHERE c.user_id = ?
                             ORDER BY c.added_at, c.cart_id');
        $st->execute([current_user_id()]);
        return $st->fetchAll();
    }

    $sessionCart = $_SESSION['cart'] ?? [];
    if (!is_array($sessionCart) || !$sessionCart) {
        return [];
    }
    $ids = [];
    foreach ($sessionCart as $id => $qty) {
        $id = (int)$id;
        if ($id > 0 && (int)$qty > 0) $ids[] = $id;
    }
    if (!$ids) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
    $st->execute($ids);
    $byId = [];
    foreach ($st->fetchAll() as $row) {
        $byId[(int)$row['product_id']] = $row;
    }
    $items = [];
    foreach ($sessionCart as $id => $qty) {
        $id = (int)$id;
        if (!isset($byId[$id])) continue;
        $row = $byId[$id];
        $row['cart_quantity'] = (int)$qty;
        $items[] = $row;
    }
    return $items;
}

function cart_line_total(array $item): float
{
    return effective_price($item) * (int)($item['cart_quantity'] ?? 0);
}

/** Moves a guest session cart into the customer's database cart after login. */
function cart_merge_guest(int $userId): void
{
    if ($userId < 1 || empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return;
    }
    $st = db()->prepare('INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + VALUES(quantity), 99)');
    foreach ($_SESSION['cart'] as $productId => $qty) {
        $productId = (int)$productId;
        $qty = min(20, max(1, (int)$qty));
        if ($productId > 0) {
            $st->execute([$userId, $productId, $qty]);
        }
    }
    unset($_SESSION['cart']);
}

/** Products in the cart that can no longer be purchased (inactive/expired/out of stock). */
function cart_unavailable_reason(array $item): string
{
    if (empty($item['is_active'])) return 'No longer available';
    if (!empty($item['expiry_date']) && $item['expiry_date'] < date('Y-m-d')) return 'Expired';
    if ((int)$item['stock_quantity'] < 1) return 'Out of stock';
    if ((int)($item['cart_quantity'] ?? 0) > (int)$item['stock_quantity']) {
        return 'Only ' . (int)$item['stock_quantity'] . ' in stock';
    }
    return '';
}

/* ---------------------------------------------------------------- wishlist */
function wishlist_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $ids = [];
        if (is_logged_in()) {
            $s = db()->prepare('SELECT product_id FROM wishlist WHERE user_id = ?');
            $s->execute([current_user_id()]);
            $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    return $ids;
}
function wishlist_count(): int { return count(wishlist_ids()); }
/** @return array [bool success, bool added, string message] */
function wishlist_toggle(int $productId): array
{
    $s = db()->prepare('SELECT product_name FROM products WHERE product_id = ? AND is_active = 1');
    $s->execute([$productId]);
    $name = $s->fetchColumn();
    if (!$name) return [false, false, 'Product not found.'];

    $uid = current_user_id();
    $s = db()->prepare('SELECT wishlist_id FROM wishlist WHERE user_id = ? AND product_id = ?');
    $s->execute([$uid, $productId]);
    if ($s->fetchColumn()) {
        db()->prepare('DELETE FROM wishlist WHERE user_id = ? AND product_id = ?')->execute([$uid, $productId]);
        return [true, false, $name . ' removed from wishlist.'];
    }
    db()->prepare('INSERT INTO wishlist (user_id, product_id) VALUES (?, ?)')->execute([$uid, $productId]);
    return [true, true, $name . ' added to wishlist.'];
}

/* ------------------------------------------------------ homepage data (DB) */
function get_categories(): array
{
    static $rows = null;
    if ($rows === null) {
        $rows = db()->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, category_name')->fetchAll();
    }
    return $rows;
}
function get_featured_products(int $limit = 4): array
{
    $s = db()->prepare('SELECT * FROM products
                        WHERE is_active = 1 AND is_featured = 1
                          AND (expiry_date IS NULL OR expiry_date >= CURRENT_DATE)
                        ORDER BY product_id ASC LIMIT :lim');
    $s->bindValue(':lim', $limit, PDO::PARAM_INT);
    $s->execute();
    return $s->fetchAll();
}
function get_latest_products(int $limit = 8): array
{
    $s = db()->prepare('SELECT * FROM products
                        WHERE is_active = 1
                          AND (expiry_date IS NULL OR expiry_date >= CURRENT_DATE)
                        ORDER BY product_id DESC LIMIT :lim');
    $s->bindValue(':lim', $limit, PDO::PARAM_INT);
    $s->execute();
    return $s->fetchAll();
}
function get_hero_slides(): array
{
    return db()->query('SELECT * FROM hero_slides WHERE is_active = 1 ORDER BY sort_order, slide_id')->fetchAll();
}
function get_testimonials(): array
{
    return db()->query('SELECT * FROM testimonials WHERE is_active = 1 ORDER BY testimonial_id')->fetchAll();
}

/* ------------------------------------------------------ product card (UI) */
/** Prints one product card. Reused on homepage, listing, wishlist and related products. */
function render_product_card(array $p, array $wishIds = [], bool $detailed = false): void
{
    $eff     = effective_price($p);
    $pct     = discount_percent($p);
    $expired = !empty($p['expiry_date']) && $p['expiry_date'] < date('Y-m-d');
    $stock   = (int)$p['stock_quantity'];
    $inWish  = in_array((int)$p['product_id'], $wishIds, true);
    $link    = url('product-details.php?id=' . (int)$p['product_id']);
    $pack = trim((string)($p['pack_size'] ?? ''));
    if ($pack !== '' && $pack[0] !== '(' && $pack[0] !== '+') {
        $packLabel = '(' . $pack . ')';
    } else {
        $packLabel = $pack;
    }
    ?>
    <article class="product-card">
        <div class="pc-media">
            <?php if ($pct > 0): ?><span class="pc-badge">-<?= $pct ?>%</span><?php endif; ?>
            <button type="button" class="pc-wish js-wishlist <?= $inWish ? 'active' : '' ?>"
                    data-id="<?= (int)$p['product_id'] ?>" aria-label="Toggle wishlist">
                <i class="<?= $inWish ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
            </button>
            <a href="<?= e($link) ?>">
                <img src="<?= e(product_image($p['main_image'])) ?>" alt="<?= e($p['product_name']) ?>" loading="lazy"
                     onerror="this.onerror=null;this.src='<?= e(asset('images/placeholder.svg')) ?>'">
            </a>
        </div>
        <div class="pc-body">
            <h3 class="pc-name"><a href="<?= e($link) ?>"><?= e($p['product_name']) ?></a></h3>
            <p class="pc-pack">
                <?php if ($packLabel !== ''): ?><span><?= e($packLabel) ?></span><?php endif; ?>
                <?php if (!$detailed): ?>
                    <?php if ($expired): ?>
                        <span class="pc-stockmini out">Expired</span>
                    <?php elseif ($stock < 1): ?>
                        <span class="pc-stockmini out">Out of Stock</span>
                    <?php elseif ($stock <= (int)$p['low_stock_level']): ?>
                        <span class="pc-stockmini low">Only <?= $stock ?> left</span>
                    <?php else: ?>
                        <span class="pc-stockmini in">In Stock</span>
                    <?php endif; ?>
                <?php endif; ?>
            </p>
            <?php if (!$detailed && !empty($p['manufacturer'])): ?>
                <p class="pc-maker"><?= e($p['manufacturer']) ?></p>
            <?php endif; ?>
            <?php if ($detailed): ?>
                <?php if (!empty($p['manufacturer'])): ?><p class="pc-maker">by <?= e($p['manufacturer']) ?></p><?php endif; ?>
                <?php if ($expired): ?>
                    <p class="pc-stock out"><i class="fa-solid fa-circle"></i> Expired</p>
                <?php elseif ($stock < 1): ?>
                    <p class="pc-stock out"><i class="fa-solid fa-circle"></i> Out of Stock</p>
                <?php elseif ($stock <= (int)$p['low_stock_level']): ?>
                    <p class="pc-stock low"><i class="fa-solid fa-circle"></i> Low Stock &ndash; only <?= $stock ?> left</p>
                <?php else: ?>
                    <p class="pc-stock in"><i class="fa-solid fa-circle"></i> In Stock</p>
                <?php endif; ?>
            <?php endif; ?>
            <div class="pc-price">
                <span class="now"><?= e(money($eff)) ?></span>
                <?php if ($pct > 0): ?><span class="old"><?= e(money($p['price'])) ?></span><?php endif; ?>
            </div>
            <?php if ($expired): ?>
                <button class="btn-cart" disabled><i class="fa-solid fa-ban"></i> Unavailable</button>
            <?php elseif ($stock < 1): ?>
                <button class="btn-cart" disabled><i class="fa-solid fa-box-open"></i> Out of Stock</button>
            <?php else: ?>
                <button class="btn-cart js-add-to-cart" data-id="<?= (int)$p['product_id'] ?>">
                    <i class="fa-solid fa-cart-shopping"></i> Add to Cart
                </button>
            <?php endif; ?>
            <?php if ($detailed): ?>
                <a href="<?= e($link) ?>" class="btn-details"><i class="fa-regular fa-eye"></i> View Details</a>
            <?php endif; ?>
        </div>
    </article>
    <?php
}
