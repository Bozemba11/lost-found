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
    'claim_expiry_days'  => ['Claim Expiry (days)',        'Pending claims with no decision after this many days are auto-rejected by api/archive_stale.php.', 14, 1, 90],
    'archive_after_days' => ['Auto-Archive Age (days)',    'Open items older than this are archived by api/archive_stale.php.', (int)ARCHIVE_AFTER_DAYS, 1, 365],
    'match_threshold'    => ['Match Score Threshold',        'Minimum weighted score for two reports to be flagged as a potential match.', (int)MATCH_THRESHOLD, 1, 20],
];

require_once __DIR__ . '/../includes/telegram.php';

$tg_token_updated = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $tgAction = $_POST['tg_action'] ?? '';

    if ($tgAction === 'save_token') {
        $token = trim((string)($_POST['telegram_bot_token'] ?? ''));
        // Accept only the Telegram token charset to keep the settings clean.
        if ($token !== '' && !preg_match('/^\d{6,12}:[A-Za-z0-9_-]{30,}$/', $token)) {
            set_flash('error', 'That does not look like a Telegram bot token (e.g. 123456789:AA...).');
            header('Location: ' . APP_URL . '/admin/settings.php');
            exit;
        }
        if ($token === '') {
            set_setting('telegram_bot_token', '');
            log_audit('update', 'settings', null, 'Telegram bot token cleared', $admin_id);
        } else {
            set_setting('telegram_bot_token', $token);
            log_audit('update', 'settings', null, 'Telegram bot token updated', $admin_id);
        }
        set_flash('success', 'Telegram bot token saved.');
        header('Location: ' . APP_URL . '/admin/settings.php');
        exit;
    }

    if ($tgAction === 'register_webhook') {
        $token = tg_bot_token();
        if ($token === '') {
            set_flash('error', 'Save a bot token before registering the webhook.');
            header('Location: ' . APP_URL . '/admin/settings.php');
            exit;
        }
        $secret = tg_webhook_secret();
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            set_setting('telegram_webhook_secret', $secret);
        }
        $url = tg_api_base() . '/bot' . $token . '/setWebhook'
            . '?url=' . urlencode(APP_URL . '/api/telegram_webhook.php')
            . '&secret_token=' . urlencode($secret);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string)$response, true);
        if ($err || empty($data['ok'])) {
            log_exception(new RuntimeException('setWebhook failed: ' . ($err ?: substr((string)$response, 0, 200))));
            set_flash('error', 'Could not register the webhook with Telegram. Check the bot token and that the site is reachable over HTTPS.');
        } else {
            log_audit('update', 'settings', null, 'Telegram webhook registered at ' . APP_URL . '/api/telegram_webhook.php', $admin_id);
            set_flash('success', 'Webhook registered — the bot is now listening for /start commands.');
        }
        header('Location: ' . APP_URL . '/admin/settings.php');
        exit;
    }

    if ($tgAction === 'test_send') {
        $chatId = (string)tg_user_chat_id($admin_id);
        if ($chatId === '') {
            set_flash('error', 'You are not linked to the bot. Link your Telegram account first (Notification Settings).');
        } elseif (send_telegram($chatId, tg_build_message('✅ Test message — your ' . e(APP_NAME) . ' bot is working.'))) {
            set_flash('success', 'Test message sent to your Telegram.');
        } else {
            set_flash('error', 'Could not send the test message — check the bot token.');
        }
        header('Location: ' . APP_URL . '/admin/settings.php');
        exit;
    }

    // Default: numeric operational settings.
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
$tg_token     = tg_bot_token();
$tg_linked    = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE telegram_chat_id IS NOT NULL AND telegram_chat_id<>""')->fetchColumn();
$tg_webhook   = tg_webhook_secret() !== '' ? 'Configured' : 'Not set';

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
      <div class="panel-header"><span><i class="ti ti-brand-telegram me-1"></i>Telegram Bot</span></div>
      <div class="panel-body has-padding">
        <p class="small text-muted mb-3">
          Create a bot with <strong>@BotFather</strong> on Telegram, copy its token,
          then paste it here. Users link their accounts from their Notification
          Settings page.
        </p>

        <form method="POST" class="mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="tg_action" value="save_token">
          <label class="form-label small">Bot token</label>
          <input type="text" name="telegram_bot_token" class="form-control form-control-sm admin-form-control mb-2"
            placeholder="123456789:AA..." value="<?= e($tg_token) ?>" autocomplete="off">
          <button type="submit" class="btn btn-ops btn-ops-sm"><i class="ti ti-device-floppy me-1"></i>Save Token</button>
        </form>

        <div class="d-flex flex-wrap gap-2">
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="tg_action" value="register_webhook">
            <button type="submit" class="btn btn-ops btn-ops-sm" <?= $tg_token === '' ? 'disabled' : '' ?>>
              <i class="ti ti-link me-1"></i>Register Webhook
            </button>
          </form>
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="tg_action" value="test_send">
            <button type="submit" class="btn btn-ops btn-ops-sm" <?= $tg_token === '' ? 'disabled' : '' ?>>
              <i class="ti ti-send me-1"></i>Send Test
            </button>
          </form>
        </div>
        <p class="small text-muted mt-3 mb-0">
          <i class="ti ti-info-circle me-1"></i>Webhook URL:
          <code><?= e(APP_URL) ?>/api/telegram_webhook.php</code>
          (must be reachable over HTTPS from Telegram).
        </p>
      </div>
    </div>

    <div class="panel mt-4">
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
            <tr><td class="text-muted small">Telegram bot</td>
              <td class="text-end"><span class="badge-ops <?= $tg_token !== '' ? 'badge-ops-found' : 'badge-ops-lost' ?>"><?= $tg_token !== '' ? 'Configured' : 'Disabled' ?></span></td></tr>
            <tr><td class="text-muted small">Telegram linked users</td><td class="text-end fw-semibold"><?= $tg_linked ?></td></tr>
            <tr><td class="text-muted small">Webhook</td><td class="text-end fw-semibold"><?= e($tg_webhook) ?></td></tr>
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
