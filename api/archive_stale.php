<?php
// ============================================================
// api/archive_stale.php — CLI/Cron script only
// Schedule: 0 2 * * * php /var/www/html/lost-found-aru/api/archive_stale.php
// ============================================================

// Block browser access
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.");
}

require_once __DIR__ . '/../includes/bootstrap.php';

$pdo  = db();
// Settings (admin/settings.php) can override the env default.
$days = (int)get_setting('archive_after_days', ARCHIVE_AFTER_DAYS);
$stmt = $pdo->prepare("
    UPDATE items
    SET status = 'archived'
    WHERE status = 'open'
    AND is_hidden = 0
    AND created_at < NOW() - INTERVAL ? DAY
");
$stmt->execute([$days]);
$count = $stmt->rowCount();
if ($count > 0) {
    invalidate_stats_cache();
}

// Weakness 4 — reject pending claims that sat past their decision deadline.
$claimDays = (int)get_setting('claim_expiry_days', 14);
$expired   = expire_stale_claims($claimDays);

$log_dir  = dirname(__DIR__) . '/storage/logs';
if (!is_dir($log_dir)) @mkdir($log_dir, 0775, true);
$log_dir .= '/';

$log_line = "[" . date('Y-m-d H:i:s') . "] Archived $count stale item(s) (older than $days days); expired $expired stale claim(s) (older than $claimDays days).\n";
file_put_contents($log_dir . 'archive.log', $log_line, FILE_APPEND);

echo $log_line;
