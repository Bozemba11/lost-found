<?php
// ============================================================
// api/process_matches.php — Async match-check worker (CLI/cron)
//
// Drains match_queue: for each queued item it scores it against
// all open opposite-type reports (weighted keywords), records new
// pairs in match_log (deduped) and notifies BOTH reporters.
//
// Report pages no longer scan inline — they enqueue, so submission
// never blocks on matching or e-mail delivery. Email attempts happen
// here, off the request path; a dead/unconfigured SMTP server only
// affects the worker (logged), never the web user.
//
// Schedule (Linux): * * * * * php /var/www/html/lost-found-aru/api/process_matches.php
// ============================================================

// Block browser access
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.");
}

require_once __DIR__ . '/../includes/bootstrap.php';

$pdo = db();

$processed = 0;
$matches   = 0;
$limit     = 500; // safety cap per run

while ($processed < $limit) {
    $stmt = $pdo->prepare(
        "SELECT id, item_id FROM match_queue
         WHERE processed_at IS NULL
         ORDER BY queued_at ASC
         LIMIT 1"
    );
    $stmt->execute();
    $job = $stmt->fetch();
    if (!$job) {
        break;
    }

    try {
        $matches += match_item($pdo, (int)$job['item_id']);
    } catch (\Throwable $e) {
        log_exception($e);
    }
    $pdo->prepare('UPDATE match_queue SET processed_at=NOW() WHERE id=?')
        ->execute([(int)$job['id']]);
    $processed++;
}

if ($processed > 0) {
    $log_dir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0775, true);
    }
    $line = '[' . date('c') . "] Match worker: processed {$processed} queued item(s), found {$matches} new match(es)." . PHP_EOL;
    @file_put_contents($log_dir . '/matches.log', $line, FILE_APPEND);
}

echo "Match worker: processed {$processed}, new matches {$matches}." . PHP_EOL;
