<?php
// ============================================================
// pages/report_found.php - Report a Found Item (Bootstrap + Tabler)
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$pdo       = db();
$submitter = current_user();
$locations = get_locations();
$errors    = [];
$old       = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { $errors['_general'] = "Invalid request."; }
    else {
        $cat_id      = (int)($_POST['category_id'] ?? 0);
        $loc_id      = (int)($_POST['location_id'] ?? 0);
        $title       = sanitize($_POST['title'] ?? '');
        $desc        = sanitize($_POST['description'] ?? '');
        $date        = sanitize($_POST['date_occurred'] ?? '');
        $custody     = in_array($_POST['custody'] ?? '', ['kept_by_me','security_office','department_office']) ? $_POST['custody'] : null;
        $raw_pref   = $_POST['contact_preference'] ?? 'phone';
        // 'whatsapp' is a real contact option (DB ENUM allows phone/email/whatsapp)
        $contact_pref = in_array($raw_pref, ['phone', 'email', 'whatsapp'], true) ? $raw_pref : 'phone';
        $contact_val = sanitize($_POST['contact_value'] ?? '');
        $verify      = sanitize($_POST['ownership_verification'] ?? '');

        // Structured verification questions (Weakness 1): the finder records
        // Q&A pairs that only a true owner could answer. Never shown publicly.
        $vq = [];
        foreach (range(0, 2) as $i) {
            $q = trim(sanitize($_POST['vq_q_' . $i] ?? ''));
            $a = trim(sanitize($_POST['vq_a_' . $i] ?? ''));
            if ($q !== '' || $a !== '') {
                $vq[] = ['q' => $q, 'a' => $a];
            }
        }
        $vq_json = $vq ? json_encode($vq, JSON_UNESCAPED_UNICODE) : null;
        $high_value = is_high_value_category($cat_id) ? 1 : 0;

        if (!$cat_id) $errors['category_id'] = "Select a category.";
        if (!$loc_id) $errors['location_id'] = "Select a location.";
        if (strlen($title) < 3) $errors['title'] = "Title is required (min 3 chars).";
        if (strlen($desc) < 10) $errors['description'] = "Description is required (min 10 chars).";
        if (!$date) $errors['date_occurred'] = "Date is required.";
        if (!$custody) $errors['custody'] = "Select where the item is currently.";
        if (in_array($contact_pref, ['phone', 'whatsapp'], true) && !preg_match('/^[\d\s\+\-\(\)]{7,20}$/', $contact_val)) {
            $errors['contact_value'] = "Please enter a valid phone number.";
        }
        if ($contact_pref === 'email' && !filter_var($contact_val, FILTER_VALIDATE_EMAIL)) {
            $errors['contact_value'] = "Please enter a valid email address.";
        }

        $img_path = null;
        if (!empty($_FILES['image']['name'])) {
            $img_path = upload_image($_FILES['image'], UPLOAD_ITEMS);
            if (!$img_path) $errors['image'] = "Image must be JPG, PNG, or WEBP under 5 MB.";
        }

        if (empty($errors)) {
            try {
                $uid = $submitter['id'];
                $pdo->prepare("
                    INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,image_path,custody,contact_preference,contact_value,ownership_verification,verification_questions,is_high_value)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ")->execute([
                    $uid, 'found',
                    $cat_id, $loc_id, $title, $desc, $date,
                    $img_path, $custody, $contact_pref,
                    $contact_val ?: null, $verify ?: null,
                    $vq_json, $high_value
                ]);

                $item_id = (int)$pdo->lastInsertId();
                queue_match($item_id);
                invalidate_stats_cache();

                $_SESSION['report_found_success'] = true;
                header("Location: " . APP_URL . "/pages/report_found_success.php");
                exit;
            } catch (\PDOException $e) {
                log_exception($e);
                $errors['_general'] = "Something went wrong while saving your report. Please try again.";
            }
        }
    }
}

$page_title       = 'Report a Found Item';
$page_subtitle    = 'Thank you for helping reunite someone with their belongings at ARU.';
$hide_page_header = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">

    <!-- Hero banner -->
    <section class="report-hero" style="background-image:url('<?= APP_URL ?>/assets/images/report-found-banner.png')" role="img" aria-label="Report a found item">
      <div>
        <span class="report-hero__eyebrow"><i class="ti ti-hand-stop"></i><?= e(APP_NAME) ?></span>
        <h1 class="h2 mt-2 mb-0">Report a Found Item</h1>
      </div>
    </section>

    <div class="card shadow-sm">
      <div class="card-body p-4">

        <!-- Progress -->
        <div class="d-flex justify-content-between align-items-center small text-muted mb-2">
          <span id="step-title" class="fw-semibold text-dark">Step 1 of 2 - Item Details</span>
          <span id="step-counter">1 / 2</span>
        </div>
        <div class="progress mb-4" style="height:8px" role="progressbar" aria-label="Form progress">
          <div id="progress" class="progress-bar bg-success" style="width:50%"></div>
        </div>

        <?php if (!empty($errors['_general'])): ?>
          <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
            <i class="ti ti-alert-circle"></i><span><?= e($errors['_general']) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="foundForm" novalidate>
          <?= csrf_field() ?>

          <!-- ============ STEP 1 ============ -->
          <div id="step1">
            <h2 class="h4 fw-bold mb-1">Found something? Great.</h2>
            <p class="text-muted">Thank you for helping reunite someone with their belongings at ARU.</p>

            <!-- Quick Categories -->
            <div class="mt-4">
              <label class="form-label fw-semibold">Quick Category <span class="text-danger">*</span></label>
              <input type="hidden" name="category_id" id="category_id" value="<?= e($old['category_id'] ?? '') ?>">
              <div class="d-flex flex-wrap gap-2" id="category-chips">
                <?php foreach (QUICK_CATEGORIES as $i => $chip): ?>
                  <button type="button"
                    class="chip <?= (!empty($old['category_id']) && (int)$old['category_id'] === $chip['cat_id']) || (empty($old['category_id']) && $i === 2) ? 'active' : '' ?> <?= field_error('category_id', $errors) ? 'is-invalid' : '' ?>"
                    data-cat-id="<?= $chip['cat_id'] ?>"
                    onclick="selectCategory(this)">
                    <i class="ti ti-<?= e($chip['icon']) ?> me-1"></i><?= e($chip['label']) ?>
                  </button>
                <?php endforeach; ?>
              </div>
              <?php if (field_error('category_id', $errors)): ?>
                <p class="field-error mb-0"><?= field_error_text('category_id', $errors) ?></p>
              <?php endif; ?>
            </div>

            <!-- Photo Upload -->
            <div class="mt-4">
              <label class="form-label fw-semibold">Photo of the Item</label>
              <div id="dropzone" class="upload-area">
                <input type="file" name="image" id="imageInput" accept="image/jpeg,image/png,image/webp" class="d-none">
                <i class="ti ti-cloud-upload upload-area__icon"></i>
                <p class="fw-medium mb-0">Drag and drop a photo here</p>
                <p class="small text-muted mt-1 mb-0">or click to browse</p>
                <p class="small text-muted mt-1 mb-0">Optional, max 5 MB</p>
              </div>
              <div id="previewWrap" class="d-none mt-3 position-relative" style="width:130px">
                <img id="previewImg" src="" alt="Preview" class="img-fluid rounded shadow-sm">
                <button type="button" id="removePreview" class="btn btn-danger btn-sm position-absolute d-flex align-items-center justify-content-center"
                  style="top:-10px;right:-10px;width:30px;height:30px;padding:0" aria-label="Remove image">
                  <i class="ti ti-x"></i>
                </button>
              </div>
              <?php if (field_error('image', $errors)): ?>
                <p class="field-error mb-0"><?= field_error_text('image', $errors) ?></p>
              <?php endif; ?>
            </div>

            <!-- Where / When -->
            <div class="row g-3 mt-3">
              <div class="col-md-6">
                <label for="location_id" class="form-label fw-semibold">Where was it found? <span class="text-danger">*</span></label>
                <select name="location_id" id="location_id" class="form-select <?= field_error('location_id', $errors) ? 'is-invalid' : '' ?>">
                  <option value="">Select campus location...</option>
                  <?php foreach ($locations as $l): ?>
                    <option value="<?= $l['id'] ?>" <?= (!empty($old['location_id']) && (int)$old['location_id'] === (int)$l['id']) ? 'selected' : '' ?>><?= e($l['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="invalid-feedback"><?= field_error_text('location_id', $errors) ?: 'Select a location.' ?></div>
              </div>
              <div class="col-md-6">
                <label for="date_occurred" class="form-label fw-semibold">When did you find it? <span class="text-danger">*</span></label>
                <input type="date" name="date_occurred" id="date_occurred" max="<?= date('Y-m-d') ?>"
                  value="<?= e($old['date_occurred'] ?? date('Y-m-d')) ?>"
                  class="form-control <?= field_error('date_occurred', $errors) ? 'is-invalid' : '' ?>">
                <div class="invalid-feedback"><?= field_error_text('date_occurred', $errors) ?: 'Date is required.' ?></div>
              </div>
            </div>


            <!-- Title -->
            <div class="mt-3">
              <label for="title" class="form-label fw-semibold">Short Description / Title <span class="text-danger">*</span></label>
              <input type="text" name="title" id="title"
                class="form-control <?= field_error('title', $errors) ? 'is-invalid' : '' ?>"
                placeholder="e.g. Black iPhone 14 in blue case, Set of keys with red fob..."
                value="<?= e($old['title'] ?? '') ?>">
              <div class="invalid-feedback"><?= field_error_text('title', $errors) ?: 'Title is required (min 3 chars).' ?></div>
            </div>

            <!-- Description -->
            <div class="mt-3">
              <label for="description" class="form-label fw-semibold">Detailed Description <span class="text-danger">*</span></label>
              <textarea name="description" id="description" rows="4"
                class="form-control <?= field_error('description', $errors) ? 'is-invalid' : '' ?>"
                placeholder="Colour, brand, model, unique features, scratches, contents, etc..."><?= e($old['description'] ?? '') ?></textarea>
              <div class="invalid-feedback"><?= field_error_text('description', $errors) ?: 'Description is required (min 10 chars).' ?></div>
            </div>

            <div class="text-end mt-4">
              <button type="button" onclick="goToStep2()" class="btn btn-primary btn-lg">
                Next: Verification & Contact <i class="ti ti-arrow-right ms-1"></i>
              </button>
            </div>
          </div>

          <!-- ============ STEP 2 ============ -->
          <div id="step2" class="d-none">
            <h2 class="h4 fw-bold mb-1">Almost done - help verify ownership</h2>
            <p class="text-muted">We just need a few more details to safely reunite this item with its owner.</p>

            <!-- Custody -->
            <div class="mt-4">
              <p class="form-label fw-semibold mb-1">Current Item Location <span class="text-danger">*</span> <span class="text-muted small fw-normal">(not public)</span></p>
              <div id="custody-group" class="mt-2">
                <label class="custody-option <?= ($old['custody'] ?? 'kept_by_me') === 'kept_by_me' ? 'selected' : '' ?>">
                  <input type="radio" name="custody" value="kept_by_me"
                    <?= ($old['custody'] ?? 'kept_by_me') === 'kept_by_me' ? 'checked' : '' ?>
                    onchange="selectCustody(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-user text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">Kept by Me</p>
                    <p class="small text-muted mb-0">I am holding onto the item securely</p>
                  </div>
                </label>
                <label class="custody-option <?= ($old['custody'] ?? '') === 'security_office' ? 'selected' : '' ?>">
                  <input type="radio" name="custody" value="security_office"
                    <?= ($old['custody'] ?? '') === 'security_office' ? 'checked' : '' ?>
                    onchange="selectCustody(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-shield text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">Submitted to Security Office</p>
                    <p class="small text-muted mb-0">Dropped off at the campus security post</p>
                  </div>
                </label>
                <label class="custody-option <?= ($old['custody'] ?? '') === 'department_office' ? 'selected' : '' ?>">
                  <input type="radio" name="custody" value="department_office"
                    <?= ($old['custody'] ?? '') === 'department_office' ? 'checked' : '' ?>
                    onchange="selectCustody(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-building text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">Submitted to Department Office</p>
                    <p class="small text-muted mb-0">Left at the respective faculty or department office</p>
                  </div>
                </label>
              </div>
              <?php if (field_error('custody', $errors)): ?>
                <p class="field-error mb-0"><?= field_error_text('custody', $errors) ?></p>
              <?php endif; ?>
            </div>


            <!-- Verification Detail -->
            <div class="mt-4">
              <label for="ownership_verification" class="form-label fw-semibold">Verification Detail <span class="text-muted small fw-normal">(not public)</span></label>
              <textarea name="ownership_verification" id="ownership_verification" rows="3"
                class="form-control"
                placeholder="e.g. Serial number, password hint, unique scratch, contents inside..."><?= e($old['ownership_verification'] ?? '') ?></textarea>
              <p class="small text-muted mt-2 mb-0"><i class="ti ti-info-circle me-1"></i>This detail is <strong>never shown publicly</strong>. Only administrators see it when reviewing claims to verify ownership.</p>
            </div>

            <!-- Structured Ownership Questions -->
            <div class="mt-4">
              <label class="form-label fw-semibold">Ownership Questions <span class="text-muted small fw-normal">(recommended, not public)</span></label>
              <p class="small text-muted mb-2">Ask 1–3 questions only the real owner can answer. Claimants must answer them without seeing your answers, and reviewers compare them to verify ownership.</p>
              <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="border rounded-3 p-3 mb-2 bg-white">
                  <div class="mb-2">
                    <label class="form-label small mb-1" for="vq_q_<?= $i ?>">Question <?= $i + 1 ?></label>
                    <input type="text" name="vq_q_<?= $i ?>" id="vq_q_<?= $i ?>" class="form-control form-control-sm"
                      placeholder="e.g. What is the lock screen wallpaper?" value="<?= e($old['vq_q_' . $i] ?? '') ?>">
                  </div>
                  <div>
                    <label class="form-label small mb-1" for="vq_a_<?= $i ?>">Your answer (hidden from everyone but reviewers)</label>
                    <input type="text" name="vq_a_<?= $i ?>" id="vq_a_<?= $i ?>" class="form-control form-control-sm"
                      placeholder="e.g. Blue mountains" value="<?= e($old['vq_a_' . $i] ?? '') ?>">
                  </div>
                </div>
              <?php endfor; ?>
            </div>

            <!-- Contact Preference -->
            <div class="mt-4">
              <p class="form-label fw-semibold mb-1">Contact Preference</p>
              <p class="small text-muted mb-2">How should the owner reach you? (shared only when a verified claim is made.)</p>
              <div id="contact-group">
                <label class="contact-option <?= ($old['contact_preference'] ?? 'phone') === 'phone' ? 'selected' : '' ?>">
                  <input type="radio" name="contact_preference" value="phone"
                    <?= ($old['contact_preference'] ?? 'phone') === 'phone' ? 'checked' : '' ?>
                    onchange="selectContact(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-phone text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">Phone</p>
                    <p class="small text-muted mb-0">Share your phone number with the verified owner</p>
                  </div>
                </label>
                <label class="contact-option <?= ($old['contact_preference'] ?? '') === 'email' ? 'selected' : '' ?>">
                  <input type="radio" name="contact_preference" value="email"
                    <?= ($old['contact_preference'] ?? '') === 'email' ? 'checked' : '' ?>
                    onchange="selectContact(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-mail text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">Email</p>
                    <p class="small text-muted mb-0">Share your email address with the verified owner</p>
                  </div>
                </label>
                <label class="contact-option <?= ($old['contact_preference'] ?? '') === 'whatsapp' ? 'selected' : '' ?>">
                  <input type="radio" name="contact_preference" value="whatsapp"
                    <?= ($old['contact_preference'] ?? '') === 'whatsapp' ? 'checked' : '' ?>
                    onchange="selectContact(this)" class="form-check-input mt-1 flex-shrink-0">
                  <i class="ti ti-brand-whatsapp text-muted flex-shrink-0"></i>
                  <div class="flex-grow-1">
                    <p class="fw-semibold mb-0">WhatsApp</p>
                    <p class="small text-muted mb-0">Share your WhatsApp number with the verified owner</p>
                  </div>
                </label>
              </div>
              <div class="mt-3">
                <input type="text" name="contact_value" id="contact_value"
                  class="form-control <?= field_error('contact_value', $errors) ? 'is-invalid' : '' ?>"
                  placeholder="<?= ($old['contact_preference'] ?? 'phone') === 'email' ? 'e.g. you@example.com' : 'e.g. 0712 345 678' ?>"
                  value="<?= e($old['contact_value'] ?? '') ?>">
                <div class="invalid-feedback"><?= field_error_text('contact_value', $errors) ?: 'Please enter your contact details.' ?></div>
              </div>
            </div>

            <!-- Actions -->
            <div class="d-flex gap-3 mt-4">
              <button type="button" onclick="goToStep1()" class="btn btn-outline-secondary fw-bold py-3" style="flex:1">
                <i class="ti ti-arrow-left me-2"></i>Back
              </button>
              <button type="submit" class="btn btn-primary fw-bold py-3" style="flex:2">
                <i class="ti ti-heart me-1"></i>Submit Found Item Report
              </button>
            </div>

            <p class="text-center text-success small mt-4 mb-0"><i class="ti ti-heart me-1"></i>Thank you for helping someone out today.</p>
          </div>

        </form>
      </div>
    </div>
  </div>
</div>


<script>
  // ===== Category Chips =====
  function selectCategory(el) {
    document.querySelectorAll('.chip').forEach(function(c) {
      c.classList.remove('active', 'is-invalid');
    });
    el.classList.add('active');
    document.getElementById('category_id').value = el.dataset.catId;
    var wrap = document.getElementById('category-chips').closest('.mt-4');
    var err = wrap.querySelector('.field-error');
    if (err) err.remove();
  }

  <?php if (!empty($old['category_id'])): ?>
    document.querySelectorAll('.chip').forEach(function(c) {
      if (parseInt(c.dataset.catId) === parseInt(<?= (int)$old['category_id'] ?>)) {
        selectCategory(c);
      }
    });
  <?php else: ?>
    var chips = document.querySelectorAll('.chip');
    if (chips.length >= 3) selectCategory(chips[2]);
  <?php endif; ?>

  // ===== Image Upload =====
  var dropzone = document.getElementById('dropzone');
  var imgInput = document.getElementById('imageInput');
  var previewWrap = document.getElementById('previewWrap');
  var previewImg = document.getElementById('previewImg');
  var removeBtn = document.getElementById('removePreview');

  dropzone.addEventListener('click', function() { imgInput.click(); });

  imgInput.addEventListener('change', function() {
    var file = this.files[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      alert('Only JPG, PNG or WEBP images are allowed.');
      this.value = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      alert('Image must be under 5 MB.');
      this.value = '';
      return;
    }
    var reader = new FileReader();
    reader.onload = function(e) {
      previewImg.src = e.target.result;
      previewWrap.classList.remove('d-none');
      dropzone.classList.add('d-none');
    };
    reader.readAsDataURL(file);
  });

  removeBtn.addEventListener('click', function() {
    imgInput.value = '';
    previewWrap.classList.add('d-none');
    previewImg.src = '';
    dropzone.classList.remove('d-none');
  });

  ['dragenter', 'dragover'].forEach(function(evt) {
    dropzone.addEventListener(evt, function(e) {
      e.preventDefault();
      e.stopPropagation();
      this.classList.add('dragover');
    });
  });
  ['dragleave', 'drop'].forEach(function(evt) {
    dropzone.addEventListener(evt, function(e) {
      e.preventDefault();
      e.stopPropagation();
      this.classList.remove('dragover');
    });
  });


  // ===== Step Navigation =====
  function goToStep2() {
    var valid = true;
    var catId = document.getElementById('category_id').value;
    var loc = document.getElementById('location_id').value;
    var title = document.getElementById('title').value.trim();
    var desc = document.getElementById('description').value.trim();
    var date = document.getElementById('date_occurred').value;
    var custody = document.querySelector('input[name="custody"]:checked');

    document.querySelectorAll('.field-error').forEach(function(e) { e.remove(); });
    document.querySelectorAll('.is-invalid').forEach(function(e) { e.classList.remove('is-invalid'); });

    if (!catId) {
      document.getElementById('category-chips').closest('.mt-4').insertAdjacentHTML('beforeend',
        '<p class="field-error mb-0">Select a category.</p>');
      valid = false;
    }
    if (!loc) {
      document.getElementById('location_id').classList.add('is-invalid');
      valid = false;
    }
    if (title.length < 3) {
      document.getElementById('title').classList.add('is-invalid');
      valid = false;
    }
    if (desc.length < 10) {
      document.getElementById('description').classList.add('is-invalid');
      valid = false;
    }
    if (!date) {
      document.getElementById('date_occurred').classList.add('is-invalid');
      valid = false;
    }
    if (!custody) {
      document.getElementById('custody-group').insertAdjacentHTML('beforeend',
        '<p class="field-error mb-0">Select where the item is currently.</p>');
      valid = false;
    }

    if (!valid) return;

    document.getElementById('step1').classList.add('d-none');
    document.getElementById('step2').classList.remove('d-none');
    document.getElementById('step-title').textContent = 'Step 2 of 2 - Verification & Contact';
    document.getElementById('step-counter').textContent = '2 / 2';
    document.getElementById('progress').style.width = '100%';
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function goToStep1() {
    document.getElementById('step2').classList.add('d-none');
    document.getElementById('step1').classList.remove('d-none');
    document.getElementById('step-title').textContent = 'Step 1 of 2 - Item Details';
    document.getElementById('step-counter').textContent = '1 / 2';
    document.getElementById('progress').style.width = '50%';
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // ===== Custody Selection =====
  function selectCustody(el) {
    document.querySelectorAll('.custody-option').forEach(function(opt) { opt.classList.remove('selected'); });
    el.closest('.custody-option').classList.add('selected');
    var err = document.getElementById('custody-group').querySelector('.field-error');
    if (err) err.remove();
  }

  // ===== Contact Selection =====
  function selectContact(el) {
    document.querySelectorAll('.contact-option').forEach(function(opt) { opt.classList.remove('selected'); });
    el.closest('.contact-option').classList.add('selected');
    var input = document.getElementById('contact_value');
    input.placeholder = el.value === 'email' ? 'e.g. you@example.com' : 'e.g. 0712 345 678';
  }

  // ===== Real-time validation =====
  document.querySelectorAll('#step1 input, #step1 select, #step1 textarea').forEach(function(el) {
    el.addEventListener('blur', function() {
      if (this.classList.contains('is-invalid')) {
        this.classList.remove('is-invalid');
      }
    });
  });

  <?php if (!empty($errors) && !isset($errors['_general'])): ?>
    (function() {
      var hasStep2Errors = <?= (!empty($errors['custody']) || !empty($errors['contact_value'])) ? 'true' : 'false' ?>;
      if (hasStep2Errors) goToStep2();
    })();
  <?php endif; ?>
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

