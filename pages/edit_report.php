<?php
// ============================================================
// pages/edit_report.php — Edit or delete own item report
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
$pdo     = db();
$uid     = (int)$_SESSION['user_id'];
$item_id = (int)($_GET['id'] ?? 0);
$user    = current_user();

$item = $pdo->prepare("SELECT * FROM items WHERE id=?");
$item->execute([$item_id]);
$item = $item->fetch();
if (!$item) { aru_404(); }
if ($item['user_id'] !== $uid && $user['role'] !== 'admin') {
    http_response_code(403); die("Access denied.");
}

$categories = get_categories();
$locations  = get_locations();
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    // DELETE
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        try {
            delete_upload('items', $item['image_path']);
            $pdo->prepare("DELETE FROM items WHERE id=?")->execute([$item_id]);
            invalidate_stats_cache();
            set_flash('success', 'Report deleted successfully.');
        } catch (\PDOException $e) {
            log_exception($e);
            set_flash('error', 'Something went wrong. Please try again.');
        }
        header("Location: " . APP_URL . "/pages/my_reports.php"); exit;
    }

    // UPDATE
    $type   = in_array($_POST['type'] ?? '', ['lost','found']) ? $_POST['type'] : $item['type'];
    $cat    = (int)($_POST['category_id']  ?? $item['category_id']);
    $loc    = (int)($_POST['location_id']  ?? $item['location_id']);
    $title  = sanitize($_POST['title']      ?? '');
    $desc   = sanitize($_POST['description']?? '');
    $date   = sanitize($_POST['date_occurred'] ?? '');
    $verify = sanitize($_POST['ownership_verification'] ?? '');

    // Structured verification questions (weakness 1)
    $vq = [];
    foreach (range(0, 2) as $i) {
        $q = trim(sanitize($_POST['vq_q_' . $i] ?? ''));
        $a = trim(sanitize($_POST['vq_a_' . $i] ?? ''));
        if ($q !== '' || $a !== '') {
            $vq[] = ['q' => $q, 'a' => $a];
        }
    }
    $vq_json = $vq ? json_encode($vq, JSON_UNESCAPED_UNICODE) : null;
    $high_value = $type === 'found' && is_high_value_category($cat) ? 1 : 0;

    // Found-item-specific fields
    $custody = null;
    $contact = $item['contact_preference'];
    $contact_val = $item['contact_value'];
    if ($type === 'found') {
        $custody = in_array($_POST['custody'] ?? '', ['kept_by_me','security_office','department_office']) ? $_POST['custody'] : $item['custody'];
        $contact = in_array($_POST['contact_preference'] ?? '', ['phone','email','whatsapp']) ? $_POST['contact_preference'] : ($item['contact_preference'] ?? 'phone');
        $contact_val = sanitize($_POST['contact_value'] ?? $item['contact_value'] ?? '');
    }

    if (strlen($title)<3)  $errors['title'] = "Title too short.";
    if (strlen($desc)<10)  $errors['description'] = "Description too short.";
    if (!$date)            $errors['date_occurred'] = "Date required.";

    $new_img = $item['image_path'];
    if (!empty($_FILES['image']['name'])) {
        $uploaded = upload_image($_FILES['image'], UPLOAD_ITEMS);
        if (!$uploaded) { $errors['image'] = "Image must be JPG, PNG, or WEBP under 5 MB."; }
        else {
            // Remove old image (+ its WebP variants)
            delete_upload('items', $item['image_path']);
            $new_img = $uploaded;
        }
    }

    if (empty($errors)) {
        try {
            $pdo->prepare("UPDATE items SET type=?,category_id=?,location_id=?,title=?,description=?,date_occurred=?,image_path=?,custody=?,contact_preference=?,contact_value=?,ownership_verification=?,verification_questions=?,is_high_value=? WHERE id=?")
                ->execute([$type,$cat,$loc,$title,$desc,$date,$new_img,$custody,$contact,$contact_val ?: null,$verify ?: null,$vq_json,$high_value,$item_id]);
            invalidate_stats_cache();
            set_flash('success','Report updated successfully.');
            header("Location: " . APP_URL . "/pages/item_detail.php?id=$item_id"); exit;
        } catch (\PDOException $e) {
            log_exception($e);
            $errors['_general'] = 'Something went wrong while saving changes. Please try again.';
        }
    }
    // Re-populate from POST on error
  $item = array_merge($item, compact('type','cat','loc','title','desc','date','custody','contact','contact_val','verify'));
  $item['contact_value'] = $contact_val;
  $item['ownership_verification'] = $verify;
}

$page_title = 'Edit Report';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-8 col-lg-7">
    <div class="card shadow border-0">
      <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="ti ti-edit me-1"></i>Edit Report</h5>
        <!-- Delete button -->
        <form method="POST" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <button class="btn btn-sm btn-outline-danger"
            data-confirm="Permanently delete this report? This cannot be undone.">
            <i class="ti ti-trash me-1"></i>Delete
          </button>
        </form>
      </div>
      <div class="card-body p-4 p-lg-5">
        <?php foreach (['_general'] as $gk): if (!empty($errors[$gk])): ?><div class="alert alert-danger"><?= e($errors[$gk]) ?></div><?php endif; endforeach; ?>
        <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <!-- Type -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Type</label>
            <div class="d-flex gap-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="type" value="lost" id="editTypeLost"
                  <?= $item['type']==='lost'?'checked':'' ?> required>
                <label class="form-check-label text-danger fw-bold" for="editTypeLost">Lost</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="type" value="found" id="editTypeFound"
                  <?= $item['type']==='found'?'checked':'' ?> required>
                <label class="form-check-label text-success fw-bold" for="editTypeFound">Found</label>
              </div>
            </div>
          </div>

          <!-- Category & Location -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="editCategory" class="form-label">Category</label>
              <select name="category_id" id="editCategory" class="form-select" required>
                <?php foreach ($categories as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= $item['category_id']==$c['id']?'selected':'' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Please select a category.</div>
            </div>
            <div class="col-md-6">
              <label for="editLocation" class="form-label">Location</label>
              <select name="location_id" id="editLocation" class="form-select" required>
                <?php foreach ($locations as $l): ?>
                  <option value="<?= $l['id'] ?>" <?= $item['location_id']==$l['id']?'selected':'' ?>><?= e($l['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Please select a location.</div>
            </div>
          </div>

          <!-- Title -->
          <div class="mb-3">
            <label for="editTitle" class="form-label">Title</label>
            <input type="text" name="title" id="editTitle" class="form-control <?= field_error('title', $errors) ?>" value="<?= e($item['title']) ?>" required>
            <div class="invalid-feedback"><?= field_error_text('title', $errors) ?: 'Title is required (min 3 characters).' ?></div>
          </div>

          <!-- Description -->
          <div class="mb-3">
            <label for="editDesc" class="form-label">Description</label>
            <textarea name="description" id="editDesc" class="form-control <?= field_error('description', $errors) ?>" rows="4" required minlength="10"><?= e($item['description']) ?></textarea>
            <div class="invalid-feedback"><?= field_error_text('description', $errors) ?: 'Description is required (min 10 characters).' ?></div>
          </div>

          <!-- Date & Photo -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="editDate" class="form-label">Date</label>
              <input type="date" name="date_occurred" id="editDate" class="form-control <?= field_error('date_occurred', $errors) ?>"
                value="<?= e($item['date_occurred']) ?>" max="<?= date('Y-m-d') ?>" required>
              <div class="invalid-feedback"><?= field_error_text('date_occurred', $errors) ?: 'Please select a date.' ?></div>
            </div>
            <div class="col-md-6">
              <label for="editImage" class="form-label">Replace Photo <span class="text-muted small">(optional)</span></label>
              <input type="file" name="image" id="editImage" class="form-control <?= field_error('image', $errors) ?>" accept="image/jpeg,image/png,image/webp">
              <div class="invalid-feedback"><?= field_error_text('image', $errors) ?></div>
              <?php if ($item['image_path']): ?>
                <small class="text-muted">Current: <a href="<?= image_src('items', $item['image_path']) ?>" target="_blank">view</a></small>
              <?php endif; ?>
            </div>
          </div>

          <!-- Ownership Verification Detail (not public) -->
          <div class="mb-4">
            <label for="editVerify" class="form-label fw-semibold">
              Verification Detail <i class="ti ti-lock text-muted" aria-hidden="true"></i>
              <span class="fw-normal text-muted small">(not public)</span>
            </label>
            <textarea name="ownership_verification" id="editVerify" class="form-control" rows="2"
              placeholder="Provide one unique detail only the true owner would know…"><?= e($item['ownership_verification'] ?? '') ?></textarea>
            <div class="form-text text-muted">
              <i class="ti ti-info-circle me-1"></i>This detail is <strong>never shown publicly</strong>. Only administrators see it when reviewing claims to verify ownership.
            </div>
          </div>

          <!-- Found-item fields (custody & contact) -->
          <div id="editFoundFields" class="<?= $item['type'] === 'found' ? '' : 'd-none' ?>">
            <hr>
            <h6 class="fw-bold mb-3"><i class="ti ti-settings me-1"></i>Found Item Details</h6>

            <div class="mb-3">
              <label class="form-label fw-semibold">Current Item Location</label>
              <div class="card-radio-group">              <label class="card-radio card-radio--tone" for="editCustodyMe">
                <input type="radio" name="custody" value="kept_by_me" id="editCustodyMe"
                  <?= ($item['custody']??'')==='kept_by_me'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--custody-me">
                  <i class="ti ti-user"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">Kept by Me</span>
                <span class="card-radio__desc">I am holding onto the item personally</span>
              </label>
              <label class="card-radio card-radio--tone" for="editCustodySecurity">
                <input type="radio" name="custody" value="security_office" id="editCustodySecurity"
                  <?= ($item['custody']??'')==='security_office'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--custody-security">
                  <i class="ti ti-shield"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">Submitted to Security Office</span>
                <span class="card-radio__desc">Dropped off at the campus security post</span>
              </label>
              <label class="card-radio card-radio--tone" for="editCustodyDept">
                <input type="radio" name="custody" value="department_office" id="editCustodyDept"
                  <?= ($item['custody']??'')==='department_office'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--custody-dept">
                  <i class="ti ti-building-skyscraper"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">Submitted to Department Office</span>
                <span class="card-radio__desc">Left at the respective faculty or department office</span>
              </label>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold">Contact Preference</label>
              <div class="card-radio-group">
              <label class="card-radio card-radio--contact" for="editContactPhone">
                <input type="radio" name="contact_preference" value="phone" id="editContactPhone"
                  <?= ($item['contact_preference']??'')==='phone'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--contact-phone">
                  <i class="ti ti-phone"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">Phone</span>
                <span class="card-radio__desc">Share your phone number with the verified owner</span>
              </label>
              <label class="card-radio card-radio--contact" for="editContactEmail">
                <input type="radio" name="contact_preference" value="email" id="editContactEmail"
                  <?= ($item['contact_preference']??'')==='email'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--contact-email">
                  <i class="ti ti-mail"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">Email</span>
                <span class="card-radio__desc">Share your email address with the verified owner</span>
              </label>
              <label class="card-radio card-radio--contact" for="editContactWhatsApp">
                <input type="radio" name="contact_preference" value="whatsapp" id="editContactWhatsApp"
                  <?= ($item['contact_preference']??'')==='whatsapp'?'checked':'' ?>>
                <span class="card-radio__icon card-radio__icon--contact-whatsapp">
                  <i class="ti ti-brand-whatsapp"></i>
                </span>
                <span class="card-radio__check"><i class="ti ti-check"></i></span>
                <span class="card-radio__label">WhatsApp</span>
                <span class="card-radio__desc">Share your WhatsApp number with the verified owner</span>
              </label>
              </div>
            </div>

            <!-- Contact value (phone/email) -->
            <div id="editContactValueWrap" class="mb-3">
              <label for="editContactValue" class="form-label fw-semibold">Contact Detail</label>
              <input type="text" name="contact_value" id="editContactValue" class="form-control"
                placeholder="<?= ($item['contact_preference']??'phone') === 'phone' ? 'e.g. 0712 345 678' : 'e.g. you@example.com' ?>"
                value="<?= e($item['contact_value'] ?? '') ?>">
              <small class="text-muted">Shared with the verified owner when a match is confirmed.</small>
            </div>

            <!-- Structured Ownership Questions -->
            <?php
              $vqRows = json_decode((string)($item['verification_questions'] ?? ''), true) ?: [];
            ?>
            <div class="mb-3">
              <label class="form-label fw-semibold">Ownership Questions <span class="fw-normal text-muted small">(recommended, not public)</span></label>
              <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="border rounded-3 p-3 mb-2 bg-white">
                  <div class="mb-2">
                    <label class="form-label small mb-1" for="editvq_q_<?= $i ?>">Question <?= $i + 1 ?></label>
                    <input type="text" name="vq_q_<?= $i ?>" id="editvq_q_<?= $i ?>" class="form-control form-control-sm"
                      placeholder="e.g. What is the lock screen wallpaper?"
                      value="<?= e($vqRows[$i]['q'] ?? ($_POST['vq_q_' . $i] ?? '')) ?>">
                  </div>
                  <div>
                    <label class="form-label small mb-1" for="editvq_a_<?= $i ?>">Your answer (hidden from everyone but reviewers)</label>
                    <input type="text" name="vq_a_<?= $i ?>" id="editvq_a_<?= $i ?>" class="form-control form-control-sm"
                      placeholder="e.g. Blue mountains"
                      value="<?= e($vqRows[$i]['a'] ?? ($_POST['vq_a_' . $i] ?? '')) ?>">
                  </div>
                </div>
              <?php endfor; ?>
            </div>
          </div>

          <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary"><i class="ti ti-check me-1"></i>Save Changes</button>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item_id ?>" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const typeRadios = document.querySelectorAll('input[name="type"]');
  const foundFields = document.getElementById('editFoundFields');
  const contactRadios = document.querySelectorAll('input[name="contact_preference"]');
  const contactValueWrap = document.getElementById('editContactValueWrap');
  const contactValue = document.getElementById('editContactValue');

  function toggleFoundFields() {
    const isFound = document.querySelector('input[name="type"]:checked')?.value === 'found';
    if (foundFields) {
      foundFields.classList.toggle('d-none', !isFound);
    }
  }

  function toggleContactValue() {
    if (!contactValueWrap || !contactRadios.length) return;
    const selected = document.querySelector('input[name="contact_preference"]:checked')?.value;
    const label = contactValueWrap.querySelector('.form-label');
    if (label) label.textContent = selected === 'email' ? 'Email Address' : (selected === 'whatsapp' ? 'WhatsApp Number' : 'Phone Number');
    contactValue.placeholder = selected === 'email' ? 'e.g. you@example.com' : 'e.g. 0712 345 678';
  }

  typeRadios.forEach(r => r.addEventListener('change', toggleFoundFields));
  contactRadios.forEach(r => r.addEventListener('change', toggleContactValue));
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
