<?php
// ============================================================
// pages/item_detail.php — Item detail + claim submission
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

$pdo     = db();
$item_id = (int)($_GET['id'] ?? 0);

$item = $pdo->prepare("
    SELECT i.*, c.name AS cat_name, c.icon AS cat_icon, l.name AS loc_name,
           u.full_name AS reporter, u.email AS reporter_email, u.id AS reporter_id
    FROM items i
    JOIN categories c ON c.id = i.category_id
    JOIN locations  l ON l.id = i.location_id
    JOIN users      u ON u.id = i.user_id
    WHERE i.id = ?
");
$item->execute([$item_id]);
$item = $item->fetch();
if (!$item) { aru_404(); }

$user   = current_user();
$errors = [];
$claim_submitted = false;

// Moderated items are invisible publicly — only the reporter or an
// admin may view one directly.
if (!empty($item['is_hidden'])
    && (!$user || ($user['role'] !== 'admin' && (int)$item['user_id'] !== (int)$user['id']))) {
    aru_404();
}

// Handle claim submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_claim'])) {
    require_login();
    if (!verify_csrf()) { $errors['_general'] = "Invalid request."; }
    elseif ($item['type'] !== 'found') { $errors['_general'] = "Claims can only be submitted on found items."; }
    elseif ($item['status'] !== 'open') { $errors['_general'] = "This item is no longer available."; }
    elseif ($item['reporter_id'] === (int)$_SESSION['user_id']) { $errors['_general'] = "You cannot claim your own report."; }
    else {
        // Check duplicate claim
        $dup = $pdo->prepare("SELECT id FROM claims WHERE item_id=? AND claimant_id=? AND status='pending'");
        $dup->execute([$item_id, $_SESSION['user_id']]);
        if ($dup->fetch()) { $errors['_general'] = "You already have a pending claim on this item."; }
        else {
            $proof      = sanitize($_POST['proof_description'] ?? '');
            $proof_img  = null;
            if (strlen($proof) < 20) { $errors['proof_description'] = "Please provide a more detailed proof description (min 20 characters)."; }

            // Structured verification answers (weakness 1): the claimant answers
            // the finder's ownership questions; a confidence score is computed.
            $vqRows = json_decode((string)($item['verification_questions'] ?? ''), true) ?: [];
            $vqRows = is_array($vqRows) ? array_values($vqRows) : [];
            $vqAnswers = [];
            foreach ($vqRows as $i => $qa) {
                $vqAnswers[] = trim(sanitize($_POST['vq_answer_' . $i] ?? ''));
            }
            $confidence = claim_confidence($vqRows, $vqAnswers);

            if (!empty($_FILES['proof_image']['name'])) {
                $proof_img = upload_image($_FILES['proof_image'], UPLOAD_CLAIMS);
                if (!$proof_img) $errors['proof_image'] = "Proof image must be JPG, PNG, or WEBP under 5 MB.";
            }

            if (empty($errors)) {
                try {
                    $expiryDays = (int)get_setting('claim_expiry_days', 14);
                    $vqJson   = $vqAnswers ? json_encode($vqAnswers, JSON_UNESCAPED_UNICODE) : null;
                    $pdo->prepare("INSERT INTO claims (item_id, claimant_id, proof_description, proof_image, verification_answers, confidence_score, decision_due_at) VALUES (?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL ? DAY))")
                        ->execute([$item_id, $_SESSION['user_id'], $proof, $proof_img, $vqJson, $confidence, $expiryDays]);

                    $claim_id = (int)$pdo->lastInsertId();

                    add_notification($item['reporter_id'],
                        "A claim has been submitted on your found item: " . $item['title'] .
                        " — please weigh in (Confirm / Object / No Opinion) to help the reviewer.",
                        "/pages/item_detail.php?id=$item_id&view=claims",
                        'claims_updates'
                    );
                    require_once __DIR__ . '/../includes/mailer.php';
                    require_once __DIR__ . '/../includes/whatsapp.php';
                    require_once __DIR__ . '/../includes/telegram.php';
                    if (check_email_pref($item['reporter_id'], 'claims_updates')) {
                        notify_claim_received($item['reporter_email'], $item['reporter'], $item['title'], $claim_id, $item_id);
                    }
                    wa_claim_received($item['reporter_id'], $item['title'], $item_id);
                    tg_claim_received($item['reporter_id'], $item['title'], $item_id);

                    $claim_submitted = true;
                    set_flash('success', 'Your claim has been submitted. The administrator will review it shortly.');
                    header("Location: " . APP_URL . "/pages/my_reports.php"); exit;
                } catch (\PDOException $e) {
                    log_exception($e);
                    $errors['_general'] = "Something went wrong while submitting your claim. Please try again.";
                }
            }
        }
    }
}

// ── Check if current user has an approved claim on this item ──
$approved_claim = null;
if ($user && $item['type'] === 'found') {
    $stmt = $pdo->prepare("SELECT id, status, reference_code FROM claims WHERE item_id=? AND claimant_id=? AND status='approved' LIMIT 1");
    $stmt->execute([$item_id, $user['id']]);
    $approved_claim = $stmt->fetch();
}

$page_title = e($item['title']);
require_once __DIR__ . '/../includes/header.php';

// Custody display labels
$custody_labels = [
    'kept_by_me'        => ['Kept by Me', 'user', 'secondary'],
    'security_office'   => ['Submitted to Security Office', 'shield', 'warning'],
    'department_office' => ['Submitted to Department Office', 'building', 'info'],
];
?>
<div class="row">
  <div class="col-md-8">
    <div class="card shadow-sm mb-3">
      <?php if ($item['image_path']): ?>
        <img src="<?= image_src('items', $item['image_path'], 'full') ?>" class="card-img-top" style="max-height:320px;object-fit:contain;background:#f8f9fa" alt="" decoding="async">
      <?php endif; ?>
      <div class="card-body">
        <div class="d-flex align-items-start justify-content-between">
          <h4><?= e($item['title']) ?></h4>
          <span class="badge fs-6 bg-<?= item_type_color($item['type']) ?>"><?= ucfirst($item['type']) ?></span>
        </div>
        <hr>
        <dl class="row mb-0">
          <dt class="col-sm-3">Category</dt>
          <dd class="col-sm-9"><i class="<?= e($item['cat_icon']) ?> me-1"></i><?= e($item['cat_name']) ?></dd>
          <dt class="col-sm-3">Location</dt>
          <dd class="col-sm-9"><i class="ti ti-map-pin me-1"></i><?= e($item['loc_name']) ?></dd>
          <dt class="col-sm-3">Date</dt>
          <dd class="col-sm-9"><?= fmt_date($item['date_occurred']) ?></dd>
          <dt class="col-sm-3">Reported by</dt>
          <dd class="col-sm-9"><?= e($item['reporter']) ?></dd>
          <dt class="col-sm-3">Description</dt>
          <dd class="col-sm-9"><?= nl2br(e($item['description'])) ?></dd>

          <?php if ($item['type'] === 'found' && !empty($item['custody'])): ?>
          <dt class="col-sm-3">Currently at</dt>
          <dd class="col-sm-9">
            <?php $cl = $custody_labels[$item['custody']] ?? ['Other', 'question-mark', 'secondary']; ?>
            <span class="chip chip--<?= $cl[2] ?>"><i class="ti ti-<?= $cl[1] ?> me-1"></i><?= $cl[0] ?></span>
          </dd>
          <?php endif; ?>

          <?php if ($item['type'] === 'found'): ?>
          <dt class="col-sm-3">Contact via</dt>
          <dd class="col-sm-9">
            <?php $ct = contact_pref_label($item['contact_preference'] ?? 'phone'); ?>
            <span class="chip"><i class="ti ti-<?= $ct[1] ?> me-1"></i><?= $ct[0] ?></span>
          </dd>
          <?php endif; ?>
        </dl>
      </div>
    </div>
    <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left me-1"></i>Back to Browse</a>
  </div>

  <!-- Finder contact info (shown to claimant when claim is approved) -->
  <?php if ($item['type'] === 'found' && $approved_claim): ?>
  <div class="col-md-4">
    <div class="card border-success shadow-sm mb-3">
      <div class="card-header bg-success text-white">
        <i class="ti ti-circle-check me-1"></i>Claim Approved
      </div>
      <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-3">
          <i class="ti ti-rosette text-success fs-3"></i>
          <div>
            <p class="mb-0 fw-bold text-muted small">Reference Code</p>
            <p class="mb-0 fs-5 fw-bold text-success"><?= e($approved_claim['reference_code'] ?? '') ?></p>
          </div>
        </div>

        <?php if (!empty($approved_claim['reference_code'])): ?>
          <?php
            require_once __DIR__ . '/../includes/receipt.php';
            $qrUri = claim_qr_data_uri($approved_claim['reference_code'], 220);
          ?>
          <div class="text-center mb-3">
            <?php if ($qrUri): ?>
              <img src="<?= $qrUri ?>" alt="Pickup verification QR code" width="150" height="150"
                   class="img-fluid rounded-2 border" style="max-width:150px">
              <p class="small text-muted mt-1 mb-0"><i class="ti ti-scan me-1"></i>Scan at pickup to verify</p>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/pages/claim_receipt.php?id=<?= (int)$approved_claim['id'] ?>" class="btn btn-success btn-sm w-100 mt-2">
              <i class="ti ti-download me-1"></i>Download Receipt (PDF)
            </a>
          </div>
        <?php endif; ?>

        <hr>
        <p class="fw-bold mb-2"><i class="ti ti-user-check me-1"></i>Finder's Contact Details</p>
        <?php
          $pref = $item['contact_preference'] ?? 'phone';
          $val  = $item['contact_value'] ?? '';
          $pl = contact_pref_label($pref);
        ?>
        <div class="p-3 bg-success-subtle rounded-3 mb-2">
          <span class="chip chip--found mb-2"><i class="ti ti-<?= $pl[1] ?> me-1"></i><?= $pl[0] ?></span>
          <?php if ($val): ?>
            <?php if ($pref === 'whatsapp'): ?>
              <?php $wa = preg_replace('/[^0-9]/', '', $val); $wa = (str_starts_with($wa, '255') ? '' : '255') . $wa; ?>
              <p class="mb-0 fs-5 fw-bold text-success mt-1"><?= e($val) ?></p>
              <a class="small" href="https://wa.me/<?= $wa ?>" target="_blank" rel="noopener"><i class="ti ti-brand-whatsapp me-1"></i>Chat on WhatsApp</a>
            <?php else: ?>
              <p class="mb-0 fs-5 fw-bold text-success mt-1"><?= e($val) ?></p>
            <?php endif; ?>
          <?php else: ?>
            <p class="mb-0 small text-muted mt-1">Log in to the system to start a conversation with the finder.</p>
          <?php endif; ?>
        </div>
        <p class="text-muted small mb-0">
          <i class="ti ti-info-circle me-1"></i>Please bring your student/staff ID when collecting the item.
        </p>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Claim panel -->
  <div class="col-md-4">
    <?php if ($item['type'] === 'found' && $approved_claim): ?>
      <!-- Claimant's own approved claim — no extra panel needed -->
    <?php elseif ($item['type'] === 'found' && $item['status'] === 'open'): ?>
      <?php if (!$user): ?>
        <div class="card border-primary">
          <div class="card-body text-center">
            <p>Is this your item?</p>
            <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-primary w-100">Login to Submit a Claim</a>
          </div>
        </div>
      <?php elseif ($item['reporter_id'] !== $user['id']): ?>
        <div class="card border-primary shadow-sm">
          <div class="card-header bg-primary text-white"><i class="ti ti-file-check me-1"></i>Submit a Claim</div>
          <div class="card-body">
            <?php if (!empty($errors['_general'])): ?><div class="alert alert-danger small"><?= e($errors['_general']) ?></div><?php endif; ?>
            <p class="small text-muted">Prove this item belongs to you. Your claim will be reviewed by the administrator.</p>
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
              <?= csrf_field() ?>
              <div class="mb-3">
                <label for="claimProof" class="form-label small">Proof of Ownership <span class="text-danger">*</span></label>
                <textarea name="proof_description" id="claimProof" class="form-control form-control-sm <?= field_error('proof_description', $errors) ?>" rows="4"
                  placeholder="Describe the item in detail only the owner would know — contents, serial number, markings, purchase history…" required minlength="20"></textarea>
                <div class="invalid-feedback"><?= field_error_text('proof_description', $errors) ?: 'Please provide a detailed proof description (min 20 characters).' ?></div>
              </div>

              <?php $vqRows = is_array($qv = json_decode((string)($item['verification_questions'] ?? ''), true)) ? array_values($qv) : []; ?>
              <?php if (!empty($vqRows)): ?>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Ownership Questions <span class="text-danger">*</span></label>
                <p class="small text-muted">The finder set these questions. Answer them as best you can — reviewers compare them against the finder's answers to verify ownership.</p>
                <?php foreach ($vqRows as $i => $qa): if (trim((string)($qa['q'] ?? '')) === '') continue; ?>
                  <div class="mb-2">
                    <label for="vq_answer_<?= $i ?>" class="form-label small mb-1"><?= e($qa['q']) ?></label>
                    <input type="text" name="vq_answer_<?= $i ?>" id="vq_answer_<?= $i ?>"
                      class="form-control form-control-sm <?= field_error('vq_answer_' . $i, $errors) ?>"
                      value="<?= e($_POST['vq_answer_' . $i] ?? '') ?>">
                  </div>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>

              <div class="mb-3">
                <label for="claimImage" class="form-label small">Supporting Photo <span class="text-muted">(optional)</span></label>
                <input type="file" name="proof_image" id="claimImage" class="form-control form-control-sm <?= field_error('proof_image', $errors) ?>" accept="image/jpeg,image/png,image/webp">
                <div class="invalid-feedback"><?= field_error_text('proof_image', $errors) ?></div>
              </div>
              <button type="submit" name="submit_claim" class="btn btn-primary w-100 btn-sm">Submit Claim</button>
            </form>
          </div>
        </div>
      <?php else: ?>
        <div class="alert alert-info">This is your report.</div>
      <?php endif; ?>
    <?php elseif ($item['type'] === 'found' && $item['status'] !== 'open'): ?>
      <div class="alert alert-warning">This item has been <?= e(item_status_label($item['status'])) ?>.</div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
