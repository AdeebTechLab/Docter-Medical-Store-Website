<?php
/**
 * File:   medicare/admin/logout.php
 * Role:   Ends the admin session. Accepts POST only (CSRF protected).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_verify()) {
    admin_flash('danger', 'Invalid logout request. Please use the logout button.');
    header('Location: ' . admin_url('login.php'));
    exit;
}

/* Remove only the admin keys so a customer login in the same browser survives. */
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'],
      $_SESSION['admin_role'], $_SESSION['admin_last_login'], $_SESSION['admin_intended']);
session_regenerate_id(true);

admin_flash('success', 'You have been logged out safely.');
header('Location: ' . admin_url('login.php'));
exit;
