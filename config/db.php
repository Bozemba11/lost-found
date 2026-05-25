<?php
// ============================================================
// config/db.php — Database connection (PDO)
// ============================================================

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/app.php';
}

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'aru_lost_found');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');          // change in production
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASS') ?: '');              // change in production
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log(sprintf('DB connection failed: %s (host=%s db=%s user=%s)', $e->getMessage(), DB_HOST, DB_NAME, DB_USER));
            if (php_sapi_name() === 'cli') {
                throw $e;
            }
            http_response_code(500);
            die('Database connection error. Please try again later.');
        }
    }
    return $pdo;
}
