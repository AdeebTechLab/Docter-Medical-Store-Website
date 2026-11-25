<?php
/**
 * PDO connection to medicare_db.
 *
 * Configure through MEDICARE_DB_* environment variables or an untracked
 * config/db.local.php file (see config/db.example.php).
 */
$mcDbConfig = [
    'host' => getenv('MEDICARE_DB_HOST') ?: 'localhost',
    'name' => getenv('MEDICARE_DB_NAME') ?: 'medicare_db',
    'user' => getenv('MEDICARE_DB_USER') !== false ? (string)getenv('MEDICARE_DB_USER') : 'root',
    'pass' => getenv('MEDICARE_DB_PASS') !== false ? (string)getenv('MEDICARE_DB_PASS') : '',
];

$mcLocalConfig = __DIR__ . '/db.local.php';
if (is_file($mcLocalConfig)) {
    $mcLocalValues = require $mcLocalConfig;
    if (is_array($mcLocalValues)) {
        $mcDbConfig = array_replace($mcDbConfig, $mcLocalValues);
    }
}

define('DB_HOST', (string)$mcDbConfig['host']);
define('DB_NAME', (string)$mcDbConfig['name']);
define('DB_USER', (string)$mcDbConfig['user']);
define('DB_PASS', (string)$mcDbConfig['pass']);
unset($mcDbConfig, $mcLocalConfig, $mcLocalValues);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('<h3 style="font-family:sans-serif">Database connection failed.</h3>'
              . '<p style="font-family:sans-serif">Check the local database configuration and ensure MySQL is running.</p>');
        }
    }
    return $pdo;
}
