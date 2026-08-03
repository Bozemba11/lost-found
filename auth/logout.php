<?php
// ============================================================
// auth/logout.php — Sign out & destroy the session
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

logout_user();
header('Location: ' . APP_URL . '/index.php');
exit;
