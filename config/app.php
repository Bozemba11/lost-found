<?php
// ============================================================
// config/app.php — Application constants + environment loading
//
// Values are resolved in this priority order:
//   1. Real environment variables (server env / shell)
//   2. The project's .env file (if present)
//   3. The defaults below
//
// You can therefore deploy by exporting env vars (Apache SetEnv,
// systemd Environment=, etc.) OR by filling in .env — no code
// changes needed.
// ============================================================

declare(strict_types=1);

// ── Minimal .env loader (zero dependencies) ────────────────────
// Real environment variables always win; .env only fills gaps.
(function (): void {
    $envFile = dirname(__DIR__) . '/.env';
    if (!is_file($envFile)) {
        return;
    }
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        if ($key === '') {
            continue;
        }
        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
})();

/**
 * Read a config value from the environment with a default.
 */
function env(string $key, $default = null)
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

// ── App ────────────────────────────────────────────────────────
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_URL', rtrim((string)env('APP_URL', 'http://localhost/lost-found-aru'), '/'));
define('APP_NAME', env('APP_NAME', 'ARU Lost & Found'));
define('APP_TAGLINE', env('APP_TAGLINE', 'Lost & Found at Ardhi University'));
define('APP_VERSION', env('APP_VERSION', '1.0.0'));

// Marks that the application bootstrap has run. Guarded includes
// (includes/whatsapp.php) refuse to load when this is missing,
// preventing direct/unauthorised access.
define('APP_BOOTSTRAPPED', true);

// Age (in days) after which open items are auto-archived by the
// cron script api/archive_stale.php.
define('ARCHIVE_AFTER_DAYS', (int)env('ARCHIVE_AFTER_DAYS', 30));

// Minimum accumulated weighted match score for two reports to be
// considered a potential match by api/process_matches.php. See
// helpers.match_score() for the per-keyword weights.
define('MATCH_THRESHOLD', (int)env('MATCH_THRESHOLD', 3));

if (APP_ENV === 'local' || APP_ENV === 'dev' || APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}

date_default_timezone_set(env('APP_TIMEZONE', 'Africa/Dar_es_Salaam'));

// ── SMTP (email notifications) — see .env / server env ─────────
define('SMTP_HOST', env('SMTP_HOST', ''));
define('SMTP_PORT', (int)env('SMTP_PORT', 587));
define('SMTP_USER', env('SMTP_USER', ''));
define('SMTP_PASS', env('SMTP_PASS', ''));
define('SMTP_SECURE', env('SMTP_SECURE', 'tls'));
define('SMTP_FROM', env('SMTP_FROM', env('SMTP_USER', 'noreply@aru.ac.tz')));
define('SMTP_FROM_NAME', env('SMTP_FROM_NAME', APP_NAME));

// ── Telegram bot (server-side alerts) ────────────────────────
// Token can also be stored in the settings table via admin/settings.php;
// the env value is only a fallback. TELEGRAM_API_BASE lets tests point
// at a mock server instead of api.telegram.org.
define('TELEGRAM_BOT_TOKEN', env('TELEGRAM_BOT_TOKEN', ''));
define('TELEGRAM_WEBHOOK_SECRET', env('TELEGRAM_WEBHOOK_SECRET', ''));
define('TELEGRAM_API_BASE', env('TELEGRAM_API_BASE', 'https://api.telegram.org'));

// ── Uploads ────────────────────────────────────────────────────
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads');
define('UPLOAD_ITEMS', UPLOAD_DIR . '/items/');
define('UPLOAD_CLAIMS', UPLOAD_DIR . '/claims/');
// Keep in sync with the root .htaccess (upload_max_filesize) and php.ini.
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB
