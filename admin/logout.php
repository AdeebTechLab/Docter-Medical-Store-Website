<?php
/**
 * File:   medicare/admin/logout.php
 * Role:   Ends the admin session. Accepts POST only (CSRF protected).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/includes/functions.php';

admin_no_cache();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_verify()) {
    admin_flash('danger', 'Invalid logout request. Please use the logout button.');
    header('Location: ' . admin_url('login.php'));
    exit;
}

/* Remove every admin-related key from the session. */
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'],
      $_SESSION['admin_role'], $_SESSION['admin_last_login'], $_SESSION['admin_intended'],
      $_SESSION['admin_login_attempts'], $_SESSION['admin_login_lock'], $_SESSION['csrf']);

/* If no customer is signed in, destroy the whole session and its cookie. */
if (empty($_SESSION['user_id'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        setcookie(session_name(), '', time() - 42000, '/');
    }
    session_destroy();
    header('Location: ' . admin_url('login.php?logged_out=1'));
    exit;
}

/* A customer session in the same browser is preserved, but its ID is rotated. */
session_regenerate_id(true);
admin_flash('success', 'You have been logged out safely.');
header('Location: ' . admin_url('login.php'));
exit;
