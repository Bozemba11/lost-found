<?php
// ============================================================
// pages/notification_settings.php - Notification Preferences
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$pdo       = db();
$submitter = current_user();
$uid       = (int)$submitter['id'];
$errors    = [];
$success   = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request — please try again.');
    } else {
        // Telegram pairing actions
        require_once __DIR__ . '/../includes/telegram.php';
        if (($_POST['tg_action'] ?? '') === 'new_code') {
            tg_new_pair_code($uid);
            set_flash('success', 'Pairing code generated — send it to the bot within 15 minutes.');
        } elseif (($_POST['tg_action'] ?? '') === 'unlink') {
            tg_unlink($uid);
            set_flash('success', 'Telegram chat unlinked.');
        } else {
            save_notification_prefs($uid, $_POST);
            set_flash('success', 'Notification preferences saved.');
        }
    }
    header('Location: ' . APP_URL . '/pages/notification_settings.php');
    exit;
}

$prefs = get_notification_prefs($uid);

// Linked Telegram chat + any pending pairing code.
$stmt = $pdo->prepare('SELECT telegram_chat_id FROM users WHERE id=?');
$stmt->execute([$uid]);
$tgChatId = $stmt->fetchColumn() ?: null;
$stmt = $pdo->prepare("SELECT code FROM telegram_pair_codes WHERE user_id=? AND used=0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
$stmt->execute([$uid]);
$tgPendingCode = $stmt->fetchColumn() ?: null;

$page_title    = 'Notification Settings';
$page_subtitle = 'Choose how and when you want to be notified.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">

    <div class="card shadow-sm">
      <div class="card-body p-4">

        <form method="POST" id="notifForm">
          <?= csrf_field() ?>

          <!-- Channels -->
          <h5 class="fw-semibold mb-3"><i class="ti ti-bell-ringing text-success me-1"></i>Notification Channels</h5>
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div class="d-flex align-items-center gap-3">
              <i class="ti ti-bell text-success fs-4"></i>
              <div>
                <p class="fw-medium mb-0">In-App Notifications</p>
                <p class="small text-muted mb-0">Push notifications within <?= e(APP_NAME) ?></p>
              </div>
            </div>
            <div class="form-check form-switch mb-0">
              <input type="hidden" name="in_app" value="0">
              <input class="form-check-input" type="checkbox" name="in_app" value="1" id="ns_in_app" <?= $prefs['in_app'] ? 'checked' : '' ?>>
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div class="d-flex align-items-center gap-3">
              <i class="ti ti-mail text-success fs-4"></i>
              <div>
                <p class="fw-medium mb-0">Email Notifications</p>
                <p class="small text-muted mb-0">Receive updates via email</p>
              </div>
            </div>
            <div class="form-check form-switch mb-0">
              <input type="hidden" name="email" value="0">
              <input class="form-check-input" type="checkbox" name="email" value="1" id="ns_email" <?= $prefs['email'] ? 'checked' : '' ?>>
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div class="d-flex align-items-center gap-3">
              <i class="ti ti-brand-whatsapp text-success fs-4"></i>
              <div>
                <p class="fw-medium mb-0">WhatsApp Notifications</p>
                <p class="small text-muted mb-0">Fast alerts via WhatsApp</p>
              </div>
            </div>
            <div class="form-check form-switch mb-0">
              <input type="hidden" name="whatsapp" value="0">
              <input class="form-check-input" type="checkbox" name="whatsapp" value="1" id="ns_whatsapp" <?= $prefs['whatsapp'] ? 'checked' : '' ?>>
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div class="d-flex align-items-center gap-3">
              <i class="ti ti-brand-telegram text-info fs-4"></i>
              <div>
                <p class="fw-medium mb-0">Telegram Notifications</p>
                <p class="small text-muted mb-0">Server-side alerts via the <?= e(APP_NAME) ?> bot</p>
              </div>
            </div>
            <div class="form-check form-switch mb-0">
              <input type="hidden" name="telegram" value="0">
              <input class="form-check-input" type="checkbox" name="telegram" value="1" id="ns_telegram" <?= $prefs['telegram'] ? 'checked' : '' ?>>
            </div>
          </div>

          <!-- Events -->
          <h5 class="fw-semibold mt-5 mb-3">What would you like to hear about?</h5>
          <div class="border border-success bg-success-subtle rounded-3 p-3 mb-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="fw-medium text-success mb-0">Potential Matches</p>
                <p class="small text-success-emphasis mb-0">When your lost item has a possible match</p>
              </div>
              <div class="form-check form-switch mb-0">
                <input type="hidden" name="potential_matches" value="0">
                <input class="form-check-input" type="checkbox" name="potential_matches" value="1" id="ns_matches" <?= $prefs['potential_matches'] ? 'checked' : '' ?>>
              </div>
            </div>
          </div>
          <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="fw-medium mb-0">Claims &amp; Recovery Updates</p>
                <p class="small text-muted mb-0">When someone claims your found item or your item is recovered</p>
              </div>
              <div class="form-check form-switch mb-0">
                <input type="hidden" name="claims_updates" value="0">
                <input class="form-check-input" type="checkbox" name="claims_updates" value="1" id="ns_claims" <?= $prefs['claims_updates'] ? 'checked' : '' ?>>
              </div>
            </div>
          </div>


          <!-- Save -->
          <div class="pt-4 mt-4 border-top">
            <button type="submit"
              class="btn btn-primary w-100 py-3 fw-semibold">
              <i class="ti ti-device-floppy me-1"></i>Save Notification Preferences
            </button>
          </div>
          <p class="text-center text-muted small mt-3 mb-0">You can change these settings anytime.</p>
        </form>
      </div>
    </div>

    <!-- Telegram linking -->
    <div class="card shadow-sm mt-4">
      <div class="card-body p-4">
        <h5 class="fw-semibold mb-1"><i class="ti ti-brand-telegram text-info me-1"></i>Link Telegram</h5>
        <p class="small text-muted mb-3">Receive claim and match alerts on your phone via the Telegram bot.</p>

        <?php if ($tgChatId): ?>
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <span class="badge bg-success-subtle text-success"><i class="ti ti-circle-check me-1"></i>Linked</span>
              <span class="small text-muted ms-2">Chat ID <?= e($tgChatId) ?></span>
            </div>
            <form method="POST" class="m-0" onsubmit="return confirm('Unlink this Telegram chat?')">
              <?= csrf_field() ?>
              <input type="hidden" name="tg_action" value="unlink">
              <button type="submit" class="btn btn-outline-danger btn-sm"><i class="ti ti-plug-x me-1"></i>Unlink</button>
            </form>
          </div>
        <?php else: ?>
          <div class="border rounded-3 p-3 bg-body-tertiary">
            <p class="small mb-2"><strong>How to connect:</strong></p>
            <ol class="small text-muted mb-3 ps-3">
              <li>Open <strong>Telegram</strong> and search for the <?= e(APP_NAME) ?> bot.</li>
              <li>Generate a pairing code with the button below.</li>
              <li>Send <code>/start &lt;CODE&gt;</code> to the bot in Telegram.</li>
            </ol>
            <form method="POST" class="d-flex align-items-center gap-3">
              <?= csrf_field() ?>
              <input type="hidden" name="tg_action" value="new_code">
              <button type="submit" class="btn btn-info text-white btn-sm"><i class="ti ti-refresh me-1"></i>Generate pairing code</button>
              <?php if ($tgPendingCode): ?>
                <code class="fs-5 fw-bold"><?= e($tgPendingCode) ?></code>
                <span class="small text-muted">send <code>/start <?= e($tgPendingCode) ?></code> to the bot</span>
              <?php endif; ?>
            </form>
            <?php if (!$tgPendingCode): ?>
              <p class="small text-muted mt-2 mb-0">No active code — click the button to create one (valid 15 minutes).</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

