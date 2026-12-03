<?php
/**
 * File:   medicare/admin/includes/functions.php
 * Role:   Admin-only helpers: URLs, flash messages, CSRF guard, uploads,
 *         badges and inventory logging. Loaded by includes/auth.php and login.php.
 */

/* ------------------------------------------------------------------ URLs */
function admin_url(string $path = ''): string
{
    return url('admin/' . ltrim($path, '/'));
}

function admin_redirect(string $path): void
{
    header('Location: ' . admin_url($path));
    exit;
}

/* --------------------------------------------------------- flash messages */
function admin_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'][] = ['type' => $type, 'message' => $message];
}

/** Returns and clears the queued admin flash messages. */
function admin_take_flashes(): array
{
    $list = $_SESSION['admin_flash'] ?? [];
    unset($_SESSION['admin_flash']);
    return is_array($list) ? $list : [];
}

/* -------------------------------------------------------------- security */
/**
 * Prevent browsers and shared caches from storing authenticated admin pages.
 * This is what keeps the Back button from revealing a dashboard after logout.
 */
function admin_no_cache(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
}

/** Reject anything that is not a POST request. */
function admin_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        die('Method not allowed.');
    }
}

/** Abort the request unless the posted CSRF token matches the session token. */
function admin_verify_csrf(): void
{
    if (!csrf_verify()) {
        admin_flash('danger', 'Security token expired. Please try again.');
        $back = $_SERVER['HTTP_REFERER'] ?? admin_url('index.php');
        header('Location: ' . $back);
        exit;
    }
}

/* --------------------------------------------------------------- uploads */
/**
 * Validates and stores one uploaded image inside assets/uploads/<folder>/.
 * Returns the generated file name, or null when no file was sent.
 * A human readable reason is written to $error on validation failure.
 */
function admin_upload_image(string $field, string $folder, ?string &$error = null): ?string
{
    $error = null;
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        return null;
    }
    return admin_store_uploaded_file($_FILES[$field], $folder, $error);
}

/** Handles multiple files from an input named e.g. gallery[] . */
function admin_upload_gallery(string $field, string $folder, array &$errors): array
{
    $saved = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'] ?? null)) {
        return $saved;
    }
    $files = $_FILES[$field];
    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if ((int)$files['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $one = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i],
            'tmp_name' => $files['tmp_name'][$i],
            'error'    => $files['error'][$i],
            'size'     => $files['size'][$i],
        ];
        $err = null;
        $name = admin_store_uploaded_file($one, $folder, $err);
        if ($name !== null) {
            $saved[] = $name;
        } elseif ($err !== null) {
            $errors[] = $err;
        }
    }
    return $saved;
}

/** Shared single-file image validation + move. */
function admin_store_uploaded_file(array $file, string $folder, ?string &$error = null): ?string
{
    $error = null;
    $code = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($code !== UPLOAD_ERR_OK) {
        $error = 'Upload failed (error code ' . $code . ').';
        return null;
    }
    if ((int)$file['size'] > 3 * 1024 * 1024) {
        $error = '"' . basename((string)$file['name']) . '" is larger than 3 MB.';
        return null;
    }
    if (!is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
        $error = 'The uploaded file could not be verified.';
        return null;
    }
    $info = getimagesize($file['tmp_name']);
    if ($info === false) {
        $error = '"' . basename((string)$file['name']) . '" is not a valid image.';
        return null;
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = $info['mime'] ?? '';
    if (!isset($allowed[$mime])) {
        $error = 'Only JPG, PNG, WEBP or GIF images are allowed.';
        return null;
    }
    $folder = preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'products';
    $dir = ROOT_PATH . 'assets/uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        $error = 'Could not create the upload folder.';
        return null;
    }
    $name = date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'Could not save the uploaded image.';
        return null;
    }
    return $name;
}

/** Deletes a file from assets/uploads/<folder> (never outside that folder). */
function admin_delete_upload(string $folder, ?string $file): void
{
    if (!$file) {
        return;
    }
    $folder = preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'products';
    $path = ROOT_PATH . 'assets/uploads/' . $folder . '/' . basename($file);
    if (is_file($path) && !unlink($path)) {
        error_log('Could not delete upload: ' . $path);
    }
}

/* --------------------------------------------------------------- badges */
/** Bootstrap-compatible status pill for orders. */
function admin_status_badge(string $status): string
{
    $map = [
        'pending'    => 'pending',
        'confirmed'  => 'confirmed',
        'processing' => 'processing',
        'shipped'    => 'shipped',
        'delivered'  => 'delivered',
        'cancelled'  => 'cancelled',
    ];
    $cls = $map[$status] ?? 'pending';
    return '<span class="mc-badge mc-badge-' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

function admin_payment_badge(string $status): string
{
    $map = ['paid' => 'delivered', 'unpaid' => 'pending', 'refunded' => 'shipped'];
    $cls = $map[$status] ?? 'pending';
    return '<span class="mc-badge mc-badge-' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

function admin_active_badge($active): string
{
    return $active
        ? '<span class="mc-badge mc-badge-delivered">Active</span>'
        : '<span class="mc-badge mc-badge-cancelled">Inactive</span>';
}

function admin_format_date(?string $date, bool $withTime = false): string
{
    if (!$date) {
        return '&mdash;';
    }
    $ts = strtotime($date);
    return $ts ? date($withTime ? 'd M Y, h:i A' : 'd M Y', $ts) : '&mdash;';
}

/* ------------------------------------------------------------- inventory */
/** Writes one stock movement row. Failures are ignored so pages never break. */
function admin_log_inventory(int $productId, string $type, int $change, int $stockAfter,
                            ?string $reference = null, ?string $note = null): void
{
    try {
        $allowed = ['purchase', 'sale', 'adjustment', 'return', 'expired', 'cancelled_order'];
        if (!in_array($type, $allowed, true)) {
            $type = 'adjustment';
        }
        $st = db()->prepare('INSERT INTO inventory_logs
            (product_id, change_type, quantity_change, stock_after, reference, note, admin_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        $st->execute([
            $productId, $type, $change, $stockAfter, $reference, $note,
            !empty($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null,
        ]);
    } catch (PDOException $e) {
        error_log('inventory log failed: ' . $e->getMessage());
    }
}

/* ----------------------------------------------------------- misc helpers */
function admin_slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}

/** Status list used in filters and the order details dropdown. */
function order_statuses(): array
{
    return ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
}

/** Pagination data for admin tables. */
function admin_pager(int $total, int $perPage, int $page, string $baseUrl, array $params = []): string
{
    $pages = max(1, (int)ceil($total / $perPage));
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($page, $pages));
    $html = '<nav aria-label="Pages"><ul class="pagination mc-admin-pagination mb-0">';
    $link = function (int $p, string $label, bool $disabled = false, bool $active = false) use ($baseUrl, $params) {
        $params['page'] = $p;
        $url = $baseUrl . '?' . http_build_query($params);
        $cls = 'page-link' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '');
        return '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '">'
            . '<a class="' . $cls . '" href="' . e($url) . '">' . $label . '</a></li>';
    };
    $html .= $link(max(1, $page - 1), '<i class="fa-solid fa-chevron-left"></i>', $page <= 1);
    $from = max(1, $page - 2);
    $to   = min($pages, $page + 2);
    if ($from > 1) {
        $html .= $link(1, '1');
        if ($from > 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }
    for ($i = $from; $i <= $to; $i++) {
        $html .= $link($i, (string)$i, false, $i === $page);
    }
    if ($to < $pages) {
        if ($to < $pages - 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        $html .= $link($pages, (string)$pages);
    }
    $html .= $link(min($pages, $page + 1), '<i class="fa-solid fa-chevron-right"></i>', $page >= $pages);
    $html .= '</ul></nav>';
    return $html;
}
