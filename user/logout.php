<?php
/**
 * Ends the customer session. Admin session keys are left untouched.
 * Logout is POST-only and CSRF protected to avoid forced logouts.
 */
require_once __DIR__ . '/../includes/init.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_verify()) {
    http_response_code(403);
    flash_set('warning', 'Please use the logout button to end your session.');
    header('Location: ' . url('index.php'));
    exit;
}

unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['cart']);
session_regenerate_id(true);
flash_set('success', 'You have been logged out.');
header('Location: ' . url('index.php'));
exit;
