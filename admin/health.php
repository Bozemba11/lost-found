<?php
// ============================================================
// admin/health.php — System health & diagnostics
//
// A read-only overview for operators: database connectivity,
// table sizes, pending migrations, storage writability, and the
// state of the background services (match worker, archive job,
// SMTP/WhatsApp channels).
//
// Each check has a state: 'ok' (nominal), 'warn' (optional
// service not configured / needs attention) or 'err' (something
// is actually broken). The banner summarizes the worst state.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo = db();

// ── Checks ──────────────────────────────────────────────────
$checks = [];

// Database
try {
    $db_version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
    $checks['Database connection'] = ['state' => 'ok', 'detail' => 'MySQL ' . $db_version];
} catch (\PDOException $e) {
    $checks['Database connection'] = ['state' => 'err', 'detail' => $e->getMessage()];
}

// PHP
$checks['PHP runtime'] = ['state' => 'ok', 'detail' => 'PHP ' . PHP_VERSION . ' (' . PHP_SAPI . ')'];

// Migrations
$migDir = dirname(__DIR__) . '/database/migrations';
// Compare filenames WITHOUT the .sql suffix against schema_migrations.version,
// which the runner records as basename($file, '.sql').
$files  = array_map(static fn($f) => basename($f, '.sql'), glob($migDir . '/*.sql') ?: []);
sort($files, SORT_NATURAL);
$applied = [];
try {
    foreach ($pdo->query('SELECT version FROM schema_migrations ORDER BY version') as $row) {
        $applied[] = $row['version'];
    }
} catch (\PDOException $e) {
    log_exception($e);
}
$pendingMigrations = array_values(array_diff($files, $applied));
$checks['Migrations'] = [
    'state'  => empty($pendingMigrations) ? 'ok' : 'warn',
    'detail' => count($applied) . ' applied, ' . count($pendingMigrations) . ' pending',
];

// Storage
$storage = [
    'Uploads (items)'  => UPLOAD_ITEMS,
    'Uploads (claims)' => UPLOAD_CLAIMS,
    'Logs'             => dirname(__DIR__) . '/storage/logs',
];
foreach ($storage as $name => $dir) {
    $ok = is_dir($dir) && is_writable($dir);
    $checks["Storage — $name"] = ['state' => $ok ? 'ok' : 'err', 'detail' => $ok ? 'writable' : 'missing or not writable'];
}
if (function_exists('disk_free_space')) {
    $free = disk_free_space(dirname(__DIR__) ?: '.');
    if ($free === false) {
        $checks['Disk space'] = ['state' => 'warn', 'detail' => 'unavailable'];
    } else {
        $freeMB = (int)round($free / 1048576);
        $checks['Disk space'] = ['state' => $freeMB > 100 ? 'ok' : 'warn', 'detail' => $freeMB . ' MB free'];
    }
}

// Services (optional channels are warnings, not failures)
$smtpOk = SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '';
$checks['Email (SMTP)'] = [
    'state'  => $smtpOk ? 'ok' : 'warn',
    'detail' => $smtpOk ? (SMTP_HOST . ':' . SMTP_PORT) : 'not configured — mails fall back to storage/logs/mail.log',
];

$waUsers = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE notify_whatsapp=1 AND wa_api_key IS NOT NULL AND wa_api_key<>""')->fetchColumn();
$checks['WhatsApp'] = ['state' => $waUsers > 0 ? 'ok' : 'warn', 'detail' => $waUsers . ' user(s) with a configured API key'];

// Telegram bot channel
require_once __DIR__ . '/../includes/telegram.php';
$tgToken   = tg_bot_token();
$tgLinked  = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE telegram_chat_id IS NOT NULL AND telegram_chat_id<>""')->fetchColumn();
if ($tgToken === '') {
    $checks['Telegram bot'] = ['state' => 'warn', 'detail' => 'no bot token configured — set one in Settings'];
} elseif ($tgLinked === 0) {
    $checks['Telegram bot'] = ['state' => 'warn', 'detail' => 'token set, but no users have linked their Telegram yet'];
} else {
    $checks['Telegram bot'] = ['state' => 'ok', 'detail' => $tgLinked . ' linked user(s)'];
}

$queueBacklog = (int)$pdo->query('SELECT COUNT(*) FROM match_queue WHERE processed_at IS NULL')->fetchColumn();
$checks['Match queue'] = ['state' => 'ok', 'detail' => $queueBacklog . ' job(s) queued'];

$pendingClaims = (int)$pdo->query("SELECT COUNT(*) FROM claims WHERE status='pending'")->fetchColumn();
$checks['Pending claims'] = ['state' => 'ok', 'detail' => $pendingClaims . ' awaiting review'];

$logDir = dirname(__DIR__) . '/storage/logs';
$checks['Match worker (last run)'] = [
    'state'  => is_file($logDir . '/matches.log') ? 'ok' : 'warn',
    'detail' => is_file($logDir . '/matches.log') ? date('Y-m-d H:i', (int)filemtime($logDir . '/matches.log')) : 'never run — schedule the cron job',
];
$checks['Archive job (last run)'] = [
    'state'  => is_file($logDir . '/archive.log') ? 'ok' : 'warn',
    'detail' => is_file($logDir . '/archive.log') ? date('Y-m-d H:i', (int)filemtime($logDir . '/archive.log')) : 'never run — schedule the cron job',
];

// Tables
$tables = $pdo->query(
    "SELECT TABLE_NAME AS t, TABLE_ROWS AS r, ENGINE AS e
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = " . $pdo->quote(DB_NAME) . "
     ORDER BY TABLE_NAME"
)->fetchAll();

$errCount  = count(array_filter($checks, static fn($c) => $c['state'] === 'err'));
$warnCount = count(array_filter($checks, static fn($c) => $c['state'] === 'warn'));

$page_title    = 'System Health';
$page_subtitle = 'Diagnostics overview — everything is checked read-only.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= APP_URL ?>/admin/settings.php" class="btn btn-ops"><i class="ti ti-adjustments me-1"></i>Settings</a>
    <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-ops"><i class="ti ti-arrow-left me-1"></i>Dashboard</a>
  </div>
</div>

<?php
    if ($errCount) {
        $banner = ['alert-danger', 'ti-alert-triangle', 'Attention needed'];
    } elseif ($warnCount) {
        $banner = ['alert-warning', 'ti-alert', 'Warnings present'];
    } else {
        $banner = ['alert-success', 'ti-circle-check', 'All systems nominal'];
    }
?>
<div class="alert <?= $banner[0] ?> py-2 mb-3">
  <i class="ti <?= $banner[1] ?> me-1"></i>
  <strong><?= $banner[2] ?></strong> —
  <?= count($checks) ?> checks run at <?= date('H:i:s') ?> (<?= $errCount ?> error<?= $errCount === 1 ? '' : 's' ?>, <?= $warnCount ?> warning<?= $warnCount === 1 ? '' : 's' ?>).
</div>

<div class="row g-3 mb-4">
  <?php foreach ($checks as $name => $c): ?>
  <div class="col-md-6 col-lg-4">
    <div class="metric-card <?= match ($c['state']) { 'ok' => 'metric-card--tone-found', 'warn' => 'metric-card--tone-custody', default => 'metric-card--tone-lost' } ?>">
      <div class="metric-header">
        <span class="metric-label"><?= e($name) ?></span>
        <span class="metric-icon"><i class="ti <?= $c['state'] === 'ok' ? 'ti-circle-check' : ($c['state'] === 'warn' ? 'ti-alert' : 'ti-alert-triangle') ?>"></i></span>
      </div>
      <div class="metric-desc" style="margin-top:2px;font-size:0.85rem;color:var(--feed-item-color)"><?= e($c['detail']) ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="panel">
  <div class="panel-header"><span><i class="ti ti-database me-1"></i>Tables in <?= e(DB_NAME) ?></span></div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>Table</th><th>Engine</th><th class="text-end">Rows (approx.)</th></tr></thead>
        <tbody>
        <?php foreach ($tables as $t): ?>
          <tr><td><?= e($t['t']) ?></td><td><span class="text-muted" style="font-size:0.78rem"><?= e($t['e']) ?></span></td><td class="text-end"><?= number_format((int)$t['r']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($tables)): ?>
          <tr><td colspan="3" class="text-center text-muted py-4">No tables found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="panel">
  <div class="panel-header"><span><i class="ti ti-history me-1"></i>Schema Migrations</span></div>
  <div class="panel-body has-padding">
    <?php if ($pendingMigrations): ?>
      <div class="alert alert-warning py-2 mb-3">
        <i class="ti ti-alert-triangle me-1"></i><strong><?= count($pendingMigrations) ?> pending migration(s):</strong>
        <?= e(implode(', ', $pendingMigrations)) ?>. Run <code>php database/migrate.php</code> from the CLI.
      </div>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($applied as $v): ?>
        <span class="badge-ops badge-ops-found"><i class="ti ti-check me-1"></i><?= e($v) ?></span>
      <?php endforeach; ?>
      <?php foreach ($pendingMigrations as $v): ?>
        <span class="badge-ops badge-ops-lost"><i class="ti ti-clock me-1"></i><?= e($v) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
