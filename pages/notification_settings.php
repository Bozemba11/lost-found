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
        $errors['_general'] = "Invalid request.";
    } else {
        save_notification_prefs($uid, $_POST);
        $success = true;
    }
}

$prefs = get_notification_prefs($uid);

$page_title    = 'Notification Settings';
$page_subtitle = 'Choose how and when you want to be notified.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">

    <?php if ($success): ?>
      <div class="alert alert-success d-flex align-items-center gap-2">
        <i class="ti ti-circle-check"></i><span>Notification preferences saved successfully.</span>
      </div>
    <?php endif; ?>

    <?php if (!empty($errors['_general'])): ?>
      <div class="alert alert-danger d-flex align-items-center gap-2">
        <i class="ti ti-alert-circle"></i><span><?= e($errors['_general']) ?></span>
      </div>
    <?php endif; ?>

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


          <!-- Events -->
          <h5 class="fw-semibold mt-5 mb-3">What would you like to hear about?</h5>
          <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="fw-medium mb-0">Community Broadcasts</p>
                <p class="small text-muted mb-0">New Lost &amp; Found reports from campus</p>
              </div>
              <div class="form-check form-switch mb-0">
                <input type="hidden" name="community_broadcasts" value="0">
                <input class="form-check-input" type="checkbox" name="community_broadcasts" value="1" id="ns_comm" <?= $prefs['community_broadcasts'] ? 'checked' : '' ?>>
              </div>
            </div>
            <p class="small text-warning mb-0 mt-2"><i class="ti ti-info-circle me-1"></i>Recommended: keep this on to help the community.</p>
          </div>
          <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="fw-medium mb-0">High Priority Items</p>
                <p class="small text-muted mb-0">Student IDs, Passports, Laptops, Wallets, Phones, Keys</p>
              </div>
              <div class="form-check form-switch mb-0">
                <input type="hidden" name="priority_items" value="0">
                <input class="form-check-input" type="checkbox" name="priority_items" value="1" id="ns_priority" <?= $prefs['priority_items'] ? 'checked' : '' ?>>
              </div>
            </div>
          </div>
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


          <!-- Frequency -->
          <h5 class="fw-semibold mt-5 mb-3">Delivery Preferences</h5>
          <div class="d-flex gap-2 text-center">
            <button type="button" onclick="setFrequency(this, 'realtime')"
              class="freq-btn btn col <?= $prefs['frequency'] === 'realtime' ? 'btn-success' : 'btn-outline-secondary' ?> py-3">
              <i class="ti ti-bolt me-1"></i>Real-time
            </button>
            <button type="button" onclick="setFrequency(this, 'daily')"
              class="freq-btn btn col <?= $prefs['frequency'] === 'daily' ? 'btn-success' : 'btn-outline-secondary' ?> py-3">
              <i class="ti ti-calendar me-1"></i>Daily Digest
            </button>
            <button type="button" onclick="setFrequency(this, 'weekly')"
              class="freq-btn btn col <?= $prefs['frequency'] === 'weekly' ? 'btn-success' : 'btn-outline-secondary' ?> py-3">
              <i class="ti ti-calendar-week me-1"></i>Weekly Summary
            </button>
          </div>
          <input type="hidden" name="frequency" id="frequency" value="<?= e($prefs['frequency']) ?>">

          <!-- Save -->
          <div class="pt-4 mt-4 border-top">
            <button type="submit"
              class="btn btn-success w-100 py-3 fw-semibold">
              <i class="ti ti-device-floppy me-1"></i>Save Notification Preferences
            </button>
          </div>
          <p class="text-center text-muted small mt-3 mb-0">You can change these settings anytime.</p>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
  function setFrequency(btn, value) {
    document.querySelectorAll('.freq-btn').forEach(function(b) {
      b.classList.remove('btn-success');
      b.classList.add('btn-outline-secondary');
    });
    btn.classList.remove('btn-outline-secondary');
    btn.classList.add('btn-success');
    document.getElementById('frequency').value = value;
  }
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

