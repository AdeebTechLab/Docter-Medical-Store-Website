<?php
/**
 * File:   medicare/admin/includes/auth.php
 * Role:   Boots the app, loads admin helpers and protects every admin page.
 *         Include this at the top of every admin page except login.php/logout.php.
 */

require_once __DIR__ . '/../../includes/init.php';
if (!defined('ADMIN_AUTHENTICATED_AREA')) {
    define('ADMIN_AUTHENTICATED_AREA', true);
}
require_once __DIR__ . '/functions.php';

/* Never let a browser cache a protected admin page. */
admin_no_cache();

/* Not logged in? Send to the admin login page and remember where to return. */
if (empty($_SESSION['admin_id']) || !is_numeric($_SESSION['admin_id']) || (int)$_SESSION['admin_id'] < 1) {
    $_SESSION['admin_intended'] = $_SERVER['REQUEST_URI'] ?? admin_url('index.php');
    header('Location: ' . admin_url('login.php'));
    exit;
}

/* Re-load the account on every request so deactivated admins are logged out. */
$stmt = db()->prepare('SELECT admin_id, full_name, email, role, is_active, last_login
                       FROM admins WHERE admin_id = ? LIMIT 1');
$stmt->execute([(int)$_SESSION['admin_id']]);
$admin = $stmt->fetch();

if (!$admin || !$admin['is_active']) {
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'],
          $_SESSION['admin_role'], $_SESSION['admin_last_login'], $_SESSION['admin_intended']);
    session_regenerate_id(true);
    admin_flash('danger', 'Your admin account is no longer active. Please sign in again.');
    header('Location: ' . admin_url('login.php'));
    exit;
}

/* Keep the display values fresh (the name may have been changed in profile.php). */
$_SESSION['admin_name']  = $admin['full_name'];
$_SESSION['admin_email'] = $admin['email'];
$_SESSION['admin_role']  = $admin['role'];
