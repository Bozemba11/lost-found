<?php
// ============================================================
// pages/report.php — Redirect to dedicated report pages
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$type = in_array($_GET['type'] ?? '', ['lost', 'found']) ? $_GET['type'] : 'lost';
$redirect = $type === 'found' ? '/pages/report_found.php' : '/pages/report_lost.php';
header("Location: " . APP_URL . $redirect);
exit;
