<?php
// ============================================================
// config/db.php — Database connection settings
// Values come from the environment (see config/app.php loader).
// XAMPP defaults: root user with an empty password.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/app.php';

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_PORT', (int)env('DB_PORT', 3306));
define('DB_NAME', env('DB_NAME', 'aru_lost_found'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
