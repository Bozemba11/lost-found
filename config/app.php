<?php
// ============================================================
// config/app.php — App-wide constants
// ============================================================

define('APP_BOOTSTRAPPED', true);
if (!defined('APP_NAME')) {
    define('APP_NAME', getenv('APP_NAME') ?: 'ARU Lost & Found');
}
if (!defined('APP_TAGLINE')) {
    define('APP_TAGLINE', getenv('APP_TAGLINE') ?: 'Campus lost & found reporting');
}
if (!defined('APP_URL')) {
    define('APP_URL', getenv('APP_URL') ?: 'http://localhost/lost-found-aru');
}
if (!defined('APP_EMAIL')) {
    define('APP_EMAIL', getenv('APP_EMAIL') ?: 'lostfound@aru.ac.tz');
}
if (!defined('APP_VERSION')) {
    define('APP_VERSION', getenv('APP_VERSION') ?: '1.0.0');
}

// File upload settings
define('UPLOAD_DIR',       __DIR__ . '/../uploads/');
define('UPLOAD_ITEMS',     UPLOAD_DIR . 'items/');
define('UPLOAD_CLAIMS',    UPLOAD_DIR . 'claims/');
define('UPLOAD_MAX_BYTES', 5 * 1024 * 1024);   // 5 MB
define('UPLOAD_ALLOWED',   ['image/jpeg','image/png','image/webp']);
define('UPLOAD_ALLOWED_EXTS', ['jpg','jpeg','png','webp']);

// Pagination
define('ITEMS_PER_PAGE', 12);

// Session name
define('SESSION_NAME', 'aru_lf_session');

// Auto-archive items older than N days with no activity
define('ARCHIVE_AFTER_DAYS', 60);

// SMTP — PHPMailer settings (fill in production values)
define('SMTP_HOST',     'smtp.gmail.com');
define('SMTP_PORT',     587);
define('SMTP_USER',     'lostfound@aru.ac.tz');
define('SMTP_PASS',     'your_smtp_password');
define('SMTP_FROM_NAME','ARU Lost & Found System');

// Log file path
define('LOG_FILE', __DIR__ . '/../storage/logs/app.log');

// ─── Global exception handler ─────────────────────────────
function global_exception_handler(\Throwable $e): void {
    $dir = dirname(LOG_FILE);
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $msg = "[" . date('Y-m-d H:i:s') . "] " . get_class($e) . ": "
         . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . PHP_EOL
         . $e->getTraceAsString() . PHP_EOL;
    @file_put_contents(LOG_FILE, $msg, FILE_APPEND | LOCK_EX);

    if (headers_sent()) {
        echo "<div class='alert alert-danger m-3'>Something went wrong. Please try again later.</div>";
    } else {
        http_response_code(500);
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Something went wrong. Please try again later.'];
        header("Location: " . APP_URL . "/index.php");
    }
    exit;
}
set_exception_handler('global_exception_handler');
