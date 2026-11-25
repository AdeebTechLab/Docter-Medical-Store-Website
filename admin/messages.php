<?php
/**
 * File:   medicare/admin/messages.php
 * Role:   Contact form inbox: read a message, mark read/unread, delete and search.
 */
require_once __DIR__ . '/includes/auth.php';

$adminTitle    = 'Messages';
$adminSubtitle = 'Enquiries submitted through the storefront contact form.';
$adminActive   = 'messages';

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_post();
    admin_verify_csrf();
    $id     = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($id > 0 && $action === 'delete') {
        db()->prepare('DELETE FROM contact_messages WHERE message_id = ?')->execute([$id]);
        admin_flash('success', 'Message deleted.');
        admin_redirect('messages.php');
    }
    if ($id > 0 && $action === 'toggle_read') {
        db()->prepare('UPDATE contact_messages SET is_read = 1 - is_read WHERE message_id = ?')->execute([$id]);
        admin_flash('success', 'Message status updated.');
        admin_redirect('messages.php' . (!empty($_POST['return_qs']) ? '?' . $_POST['return_qs'] : ''));
    }
    admin_flash('danger', 'Invalid message action.');
    admin_redirect('messages.php');
}

/* ------------------------------------------------------------- single view */
$viewId = (int)get_str('view');
if ($viewId > 0) {
    $st = db()->prepare('SELECT * FROM contact_messages WHERE message_id = ? LIMIT 1');
    $st->execute([$viewId]);
    $message = $st->fetch();
    if (!$message) {
        admin_flash('danger', 'Message not found.');
        admin_redirect('messages.php');
    }
    if (!$message['is_read']) {
        db()->prepare('UPDATE contact_messages SET is_read = 1 WHERE message_id = ?')->execute([$viewId]);
        $message['is_read'] = 1;
    }

    $adminTitle    = 'Message: ' . $message['subject'];
    $adminSubtitle = 'From ' . $message['name'] . ' · ' . date('d M Y, h:i A', strtotime($message['created_at']));
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="<?= e(admin_url('messages.php')) ?>" class="btn-mc-outline btn-sm-mc"><i class="fa-solid fa-arrow-left"></i> Back to Inbox</a>
        <div class="d-flex gap-2">
            <a href="mailto:<?= e($message['email']) ?>?subject=Re: <?= e(rawurlencode($message['subject'])) ?>" class="btn-mc btn-sm-mc"><i class="fa-solid fa-reply"></i> Reply by Email</a>
            <form method="post" data-confirm="Delete this message permanently?">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$message['message_id'] ?>">
                <button type="submit" class="btn-mc-danger btn-sm-mc"><i class="fa-solid fa-trash"></i> Delete</button>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="mc-card">
                <div class="mc-card-head">
                    <div><h2><?= e($message['subject']) ?></h2><p><?= admin_format_date($message['created_at'], true) ?></p></div>
                    <span class="mc-badge mc-badge-delivered">Read</span>
                </div>
                <div class="mc-card-body">
                    <p class="mb-0" style="white-space:pre-wrap;line-height:1.8"><?= e($message['message']) ?></p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="mc-card">
                <div class="mc-card-head"><h2>Sender</h2></div>
                <div class="mc-card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="admin-avatar" style="width:46px;height:46px"><?= e(initials($message['name'])) ?></span>
                        <div>
                            <div class="fw-bold" style="color:var(--mc-navy)"><?= e($message['name']) ?></div>
                            <div class="tbl-sub"><?= e($message['email']) ?></div>
                        </div>
                    </div>
                    <dl class="detail-list">
                        <dt>Received</dt><dd><?= admin_format_date($message['created_at'], true) ?></dd>
                        <dt>Subject</dt><dd><?= e($message['subject']) ?></dd>
                    </dl>
                    <a href="mailto:<?= e($message['email']) ?>" class="btn-mc w-100 mt-3"><i class="fa-solid fa-paper-plane"></i> Send Email</a>
                </div>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ------------------------------------------------------------------ inbox */
$q      = mb_substr(get_str('q'), 0, 100);
$filter = in_array(get_str('filter'), ['unread', 'read'], true) ? get_str('filter') : '';
$page   = max(1, (int)get_str('page'));
$perPage = 15;

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($filter === 'unread') $where[] = 'is_read = 0';
if ($filter === 'read')   $where[] = 'is_read = 1';
$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare("SELECT COUNT(*) FROM contact_messages WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$pages  = max(1, (int)ceil($total / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listStmt = db()->prepare("SELECT * FROM contact_messages WHERE $whereSql
                           ORDER BY is_read ASC, created_at DESC
                           LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$messages = $listStmt->fetchAll();

$unread = (int)db()->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
$filterParams = array_filter(['q' => $q, 'filter' => $filter, 'page' => $page > 1 ? $page : ''], fn($v) => $v !== '');
$returnQs = http_build_query($filterParams);

require __DIR__ . '/includes/header.php';
?>

<div class="mc-card">
    <div class="mc-card-head">
        <div><h2>Inbox <span class="mc-badge mc-badge-pending"><?= $unread ?> unread</span></h2><p>Messages received from the storefront contact page.</p></div>
    </div>

    <form method="get" action="<?= e(admin_url('messages.php')) ?>" class="table-toolbar">
        <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" class="mc-input" value="<?= e($q) ?>" maxlength="100" placeholder="Search sender, subject or text...">
        </div>
        <select name="filter" class="mc-select" data-autosubmit>
            <option value="">All messages</option>
            <option value="unread" <?= $filter === 'unread' ? 'selected' : '' ?>>Unread only</option>
            <option value="read" <?= $filter === 'read' ? 'selected' : '' ?>>Read only</option>
        </select>
        <button type="submit" class="btn-mc"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $filter !== ''): ?><a href="<?= e(admin_url('messages.php')) ?>" class="btn-mc-outline">Clear</a><?php endif; ?>
    </form>

    <?php if ($messages): ?>
        <div class="table-responsive">
            <table class="table admin-table">
                <thead><tr><th>Status</th><th>From</th><th>Subject</th><th>Message</th><th>Received</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($messages as $m): ?>
                    <tr>
                        <td>
                            <?= $m['is_read']
                                ? '<span class="mc-badge mc-badge-soft">Read</span>'
                                : '<span class="mc-badge mc-badge-pending">New</span>' ?>
                        </td>
                        <td>
                            <span class="tbl-title"><?= e($m['name']) ?></span>
                            <span class="tbl-sub"><?= e($m['email']) ?></span>
                        </td>
                        <td>
                            <a class="tbl-title <?= $m['is_read'] ? '' : 'fw-bold' ?>" href="<?= e(admin_url('messages.php?view=' . (int)$m['message_id'])) ?>"><?= e($m['subject']) ?></a>
                        </td>
                        <td class="tbl-sub" style="max-width:260px">
                            <?= e(mb_strimwidth($m['message'], 0, 70, '…')) ?>
                        </td>
                        <td class="tbl-sub"><?= admin_format_date($m['created_at'], true) ?></td>
                        <td>
                            <div class="tbl-actions">
                                <a class="icon-btn teal" href="<?= e(admin_url('messages.php?view=' . (int)$m['message_id'])) ?>" title="Open"><i class="fa-regular fa-envelope-open"></i></a>
                                <form method="post" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_read">
                                    <input type="hidden" name="id" value="<?= (int)$m['message_id'] ?>">
                                    <input type="hidden" name="return_qs" value="<?= e($returnQs) ?>">
                                    <button type="submit" class="icon-btn" title="<?= $m['is_read'] ? 'Mark unread' : 'Mark read' ?>">
                                        <i class="fa-solid <?= $m['is_read'] ? 'fa-envelope' : 'fa-envelope-open' ?>"></i>
                                    </button>
                                </form>
                                <form method="post" class="m-0" data-confirm="Delete this message permanently?">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$m['message_id'] ?>">
                                    <button type="submit" class="icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3">
            <span class="tbl-sub">Showing <?= $offset + 1 ?>–<?= $offset + count($messages) ?> of <?= number_format($total) ?></span>
            <?= admin_pager($total, $perPage, $page, admin_url('messages.php'), $filterParams) ?>
        </div>
    <?php else: ?>
        <div class="admin-empty"><i class="fa-regular fa-envelope"></i><h4>No messages</h4><p>New contact form messages from customers will appear here.</p></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
