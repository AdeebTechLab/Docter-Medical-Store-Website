<?php
/**
 * File:   medicare/ajax/_init.php
 * Role:   Shared guard for all POST ajax endpoints: boots the app, then
 *         rejects non-POST requests and requests with a bad CSRF token.
 */
require_once __DIR__ . '/../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Invalid request method.'], 405);
}
if (!csrf_verify()) {
    json_response(['success' => false, 'message' => 'Security token expired. Please refresh the page.'], 403);
}
