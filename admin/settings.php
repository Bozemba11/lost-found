<?php
// ============================================================
// admin/settings.php — System settings
//
// Editable key/value settings stored in the `settings` table and
// read with get_setting($key, $default). An unset row falls back
// to the environment default (config/app.php), so clearing a
// value reverts to the deploy-time configuration.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin    = current_user();
$admin_id = (int)$admin['id'];

// Field definitions: key => [label, description, default, min, max]
$fields = [
    'claim_sla_days'     => ['Claim Review SLA (days)',    'Claims older than this appear over-SLA on the admin dashboard.', 7,   1, 90],
    'archive_after_days' => ['Auto-Archive Age (days)',    'Open items older than this are archived by api/archive_stale.php.', (int)ARCHIVE_AFTER_DAYS, 1, 365],
    'match_threshold'    => ['Match Score Threshold',      'Minimum weighted score for two reports to be flagged as a potential match.', (int)MATCH_THRESHOLD, 1, 20],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $changed = [];
    foreach ($fields as $key => [$label, $desc, $default, $min, $max]) {
        $raw = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT);
        if ($raw === false || $raw === null) {
            set_flash('error', "$label must be a whole number.");
            header('Location: ' . APP_URL . '/admin/settings.php');
            exit;
        }
        $value = max($min, min($max, $raw));
        set_setting($key, (string)$value);
        $changed[] = "$key=$value";
    }
    log_audit('update', 'settings', null, 'Settings updated: ' . implode(', ', $changed), $admin_id);
    set_flash('success', 'Settings saved. Changes apply immediately.');
    header('Location: ' . APP_URL . '/admin/settings.php');
    exit;
}

$values = [];
foreach ($fields as $key => [$label, $desc, $default]) {
    $values[$key] = (int)get_setting($key, $default);
}

$smtp_ok      = SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '';
$wa_users     = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE notify_whatsapp=1 AND wa_api_key IS NOT NULL AND wa_api_key<>""')->fetchColumn();

$page_title    = 'Settings';
$page_subtitle = 'Operational knobs that tune matching, archiving and review targets.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-ops"><i class="ti ti-arrow-left me-1"></i>Dashboard</a>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="panel">
      <div class="panel-header"><span><i class="ti ti-adjustments me-1"></i>Operational Settings</span></div>
      <div class="panel-body has-padding">
        <form method="POST" novalidate>
          <?= csrf_field() ?>
          <?php foreach ($fields as $key => [$label, $desc, $default, $min, $max]): ?>
          <div class="mb-4">
            <label for="<?= e($key) ?>" class="form-label small fw-semibold"><?= e($label) ?></label>
            <div class="d-flex align-items-center gap-3">
              <input type="number" id="<?= e($key) ?>" name="<?= e($key) ?>" class="form-control form-control-sm admin-form-control" style="max-width:140px"
                value="<?= (int)$values[$key] ?>" min="<?= $min ?>" max="<?= $max ?>" required>
              <span class="small text-muted">default: <?= (int)$default ?></span>
            </div>
            <div class="form-text text-muted"><?= e($desc) ?></div>
          </div>
          <?php endforeach; ?>
          <button type="submit" class="btn btn-ops"><i class="ti ti-device-floppy me-1"></i>Save Settings</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="panel">
      <div class="panel-header"><span><i class="ti ti-info-circle me-1"></i>Environment</span></div>
      <div class="panel-body has-padding">
        <table class="table ops-table">
          <tbody>
            <tr><td class="text-muted small">App version</td><td class="text-end fw-semibold"><?= e(APP_VERSION) ?></td></tr>
            <tr><td class="text-muted small">Environment</td><td class="text-end fw-semibold"><?= e(APP_ENV) ?></td></tr>
            <tr><td class="text-muted small">Timezone</td><td class="text-end fw-semibold"><?= e(date_default_timezone_get()) ?></td></tr>
            <tr><td class="text-muted small">SMTP email</td>
              <td class="text-end"><span class="badge-ops <?= $smtp_ok ? 'badge-ops-found' : 'badge-ops-lost' ?>"><?= $smtp_ok ? 'Configured' : 'Disabled' ?></span></td></tr>
            <tr><td class="text-muted small">WhatsApp users</td><td class="text-end fw-semibold"><?= $wa_users ?> enabled</td></tr>
            <tr><td class="text-muted small">Upload limit</td><td class="text-end fw-semibold"><?= number_format(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB</td></tr>
          </tbody>
        </table>
        <p class="small text-muted mb-0 mt-3">
          <i class="ti ti-info-circle me-1"></i>Environment-level values are set in <code>.env</code> / server environment.
          Stored settings override them for the fields above only.
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
