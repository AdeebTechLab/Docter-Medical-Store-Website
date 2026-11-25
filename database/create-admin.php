<?php
/**
 * Create the first administrator securely from the command line.
 *
 * Example:
 *   MEDICARE_ADMIN_PASSWORD="use-a-long-unique-password" php database/create-admin.php "Store Admin" admin@example.com
 * Windows PowerShell:
 *   $env:MEDICARE_ADMIN_PASSWORD = Read-Host "Choose admin password"
 *   php database/create-admin.php "Store Admin" admin@example.com
 *   Remove-Item Env:MEDICARE_ADMIN_PASSWORD
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This utility can only run from the command line.\n");
}

require_once __DIR__ . '/../config/db.php';

$name = trim((string)($argv[1] ?? ''));
$email = strtolower(trim((string)($argv[2] ?? '')));
$password = (string)(getenv('MEDICARE_ADMIN_PASSWORD') ?: '');

if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 150 || strlen($password) < 12 || strlen($password) > 200) {
    fwrite(STDERR, "Usage: MEDICARE_ADMIN_PASSWORD=<12-200 chars> php database/create-admin.php \"Full Name\" admin@example.com\n");
    exit(2);
}

try {
    $pdo = db();
    $check = $pdo->prepare('SELECT admin_id FROM admins WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetchColumn()) {
        fwrite(STDERR, "An administrator with this email already exists.\n");
        exit(1);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insert = $pdo->prepare('INSERT INTO admins (full_name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)');
    $insert->execute([$name, $email, $hash, 'super_admin']);
    fwrite(STDOUT, "Administrator created successfully. Sign in through /admin/login.php.\n");
} catch (Throwable $e) {
    error_log('Admin CLI setup failed: ' . $e->getMessage());
    fwrite(STDERR, "Administrator could not be created. Check database configuration and schema.\n");
    exit(1);
}
