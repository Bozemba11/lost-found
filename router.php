<?php
// ============================================================
// router.php — Router for the PHP built-in dev server ONLY.
//
// Start the dev server with:
//   php -S 127.0.0.1:8090 -t . router.php
//
// Existing files (including .php) are served by the built-in
// server exactly as normal (return false). Anything else —
// unknown pages, missing assets, or secret dotfiles like .env —
// renders the clean 404 page instead of the built-in plain-text
// "Not Found". Mirrors the Apache ErrorDocument behaviour in
// .htaccess so dev and prod behave the same.
// ============================================================

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;

// Never serve secrets through the dev server.
if (strpos($path, '.env') !== false || strpos($path, '.git') !== false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    return true;
}

// Path traversal guard: keep the resolved path inside the docroot.
if (strpos($path, '..') !== false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    return true;
}

// Existing files (static assets, .php pages) → built-in server handles them.
// This also covers the homepage: '/' resolves to __DIR__ . '/' which is a
// directory, so the directory branch below serves index.php.
if ($path !== '/' && is_file($file)) {
    return false;
}

// Directories: let the server use its index (index.php) when present.
if (is_dir($file)) {
    $index = rtrim($file, '/') . '/index.php';
    if (is_file($index)) {
        return false;
    }
    // Directory with no index → clean 404.
    http_response_code(404);
    require __DIR__ . '/404.php';
    return true;
}

// Everything else → clean 404.
http_response_code(404);
require __DIR__ . '/404.php';
return true;
