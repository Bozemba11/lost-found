<?php
// ============================================================
// includes/bootstrap.php — Single application bootstrap
//
// Every page, endpoint and CLI worker loads THIS ONE file instead
// of hand-rolling its own require chain (that duplication is what
// let the two copies of this app drift apart). It:
//
//   1. Loads environment + config      (config/app.php, config/db.php)
//   2. Loads shared helpers            (includes/helpers.php)
//   3. Starts the hardened session + auth helpers (includes/auth.php)
//   4. Installs the global error handler:
//        - logs EVERY Throwable to storage/logs/app.log
//        - CLI      → prints the error to STDERR, exits non-zero
//        - Web      → renders a clean 500 page (NEVER a redirect to
//                     the homepage, never a silent flash). In
//                     APP_ENV=local it shows the full details.
//
// Pages should replace their three-line require prologue with:
//     require_once __DIR__ . '/../includes/bootstrap.php';
// ============================================================
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

// ── Error rendering (web) ────────────────────────────────────
function aru_render_error_page(Throwable $e): void
{
    $isLocal = in_array(APP_ENV, ['local', 'dev', 'development'], true);

    if ($isLocal) {
        $body = '<h1>Application error</h1>'
            . '<p><strong>' . e($e->getMessage()) . '</strong></p>'
            . '<p><code>' . e($e->getFile()) . ':' . $e->getLine() . '</code></p>'
            . '<pre>' . e($e->getTraceAsString()) . '</pre>';
        $title = 'Error';
    } else {
        $body = '<h1>Something went wrong</h1>'
            . '<p>We\'ve recorded the problem and are looking into it. '
            . 'Please go back and try again.</p>';
        $title = 'Something went wrong';
    }

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . e($title) . ' — ' . e(APP_NAME) . '</title>'
        . '<style>'
        . 'body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . 'background:#f4f6f8;color:#1f2937;display:flex;align-items:center;'
        . 'justify-content:center;min-height:100vh;margin:0;padding:24px}'
        . '.card{background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,.08);'
        . 'max-width:560px;width:100%;padding:40px}'
        . '.logo{width:52px;height:52px;background:#1e3a8a;color:#fff;border-radius:14px;'
        . 'display:flex;align-items:center;justify-content:center;font-weight:800;'
        . 'font-size:18px;margin-bottom:20px}'
        . 'h1{font-size:22px;margin:0 0 8px}pre{background:#111827;color:#f9fafb;'
        . 'padding:14px;border-radius:10px;overflow:auto;font-size:12px}'
        . 'a{color:#1e3a8a}code{background:#f3f4f6;padding:2px 6px;border-radius:6px}'
        . '</style></head><body><div class="card"><div class="logo">ARU</div>'
        . $body
        . '<p style="margin-top:24px"><a href="' . e(APP_URL) . '">&larr; Back to '
        . e(APP_NAME) . '</a></p>'
        . '</div></body></html>';
}

// ── Global handler: log + respond, never hide ────────────────
function aru_handle_throwable(Throwable $e): void
{
    // Re-entry guard: if logging/rendering itself throws, don't recurse.
    static $handling = false;
    if ($handling) {
        fwrite(STDERR, '[ERROR] (handler re-entry) ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    $handling = true;

    if (function_exists('log_exception')) {
        log_exception($e);
    }

    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, '[ERROR] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
    }
    aru_render_error_page($e);
    exit(1);
}
set_exception_handler('aru_handle_throwable');

// Catch fatal errors (E_ERROR etc.) that bypass the exception handler.
function aru_handle_fatal(): void
{
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        aru_handle_throwable(new ErrorException($err['message'], 0, $err['type'], $err['file'], $err['line']));
    }
}
register_shutdown_function('aru_handle_fatal');

// In local/dev, surface warnings & notices as exceptions so they
// can't be silently ignored while developing. Production keeps the
// default error reporting (logged, display_errors off — see app.php).
if (in_array(APP_ENV, ['local', 'dev', 'development'], true)) {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false; // suppressed with @
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
}
