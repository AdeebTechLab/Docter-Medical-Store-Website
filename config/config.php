<?php
/**
 * File:   medicare/config/config.php
 * Role:   Global constants + secure session start. Loaded first by includes/init.php.
 */

define('SITE_NAME', 'Adeeb Medical Store');
define('SITE_TAGLINE', 'Quality Healthcare. Trusted Products.');

// URL path of this project. Auto-detected so the same files work in
// XAMPP (http://localhost/medicare/) and when the project folder is the web root.
$mcProjectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
$mcDocRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$mcDocReal = $mcDocRoot !== '' ? realpath($mcDocRoot) : false;
if ($mcDocReal) {
    $mcDocReal = str_replace('\\', '/', $mcDocReal);
    if (str_starts_with($mcProjectRoot, $mcDocReal)) {
        $mcRel = trim(substr($mcProjectRoot, strlen($mcDocReal)), '/');
        $mcBase = $mcRel === '' ? '/' : '/' . $mcRel . '/';
    } else {
        $mcBase = '/medicare/';
    }
} else {
    $mcBase = '/medicare/';
}
define('BASE_URL', $mcBase);

// Absolute filesystem path of the project root (ends with a slash)
define('ROOT_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);

// How many featured products the homepage shows (4 per row in the design)
define('HOME_FEATURED_LIMIT', 12);

date_default_timezone_set('Asia/Karachi');

// Log all PHP errors, but never display diagnostics to public visitors by default.
// Set MEDICARE_DEBUG=1 in the local environment only when actively debugging.
error_reporting(E_ALL);
ini_set('log_errors', '1');
$mcDebug = getenv('MEDICARE_DEBUG') === '1';
ini_set('display_errors', $mcDebug ? '1' : '0');

// ---- Secure session ---------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_name('MEDICARESESSID');
    $mcSecureCookie = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $mcSecureCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
