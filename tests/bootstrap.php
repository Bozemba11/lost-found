<?php
// ============================================================
// tests/bootstrap.php — Shared test bootstrap
//
// Loads the application's helper modules that define the pure
// functions under test (matching, uploads, whatsapp, pagination,
// CSRF, ...) WITHOUT opening a database connection (db() is lazy)
// and WITHOUT starting a web session. config/app.php defines
// APP_BOOTSTRAPPED itself, which satisfies the web-only guard at
// the top of whatsapp.php.
//
// Point the application's global db() at the isolated test schema so
// any helper that opens its own connection (e.g. add_notification from
// the match worker) never touches the live dev database.
// ============================================================

declare(strict_types=1);

putenv('DB_NAME=' . 'aru_lost_found_test');
$_ENV['DB_NAME'] = 'aru_lost_found_test';

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/matching.php';
require_once __DIR__ . '/../includes/whatsapp.php';