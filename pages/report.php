<?php
// ============================================================
// pages/report.php — Report a lost or found item
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$pdo        = db();
$submitter  = current_user();
$categories = get_categories();
$locations  = get_locations();
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { $errors['_general'] = "Invalid request."; }
    else {
        $type     = in_array($_POST['type'] ?? '', ['lost','found']) ? $_POST['type'] : '';
        $cat      = (int)($_POST['category_id']  ?? 0);
        $loc      = (int)($_POST['location_id']  ?? 0);
        $title    = sanitize($_POST['title']      ?? '');
        $desc     = sanitize($_POST['description']?? '');
        $date     = sanitize($_POST['date_occurred'] ?? '');
        $img_path = null;

        if (!$type)          $errors['type'] = "Select lost or found.";
        if (!$cat)           $errors['category_id'] = "Select a category.";
        if (!$loc)           $errors['location_id'] = "Select a location.";
        if (strlen($title)<3)$errors['title'] = "Title is required (min 3 chars).";
        if (strlen($desc)<10)$errors['description'] = "Description is required (min 10 chars).";
        if (!$date)          $errors['date_occurred'] = "Date is required.";

        // Image upload (optional)
        if (!empty($_FILES['image']['name'])) {
            $img_path = upload_image($_FILES['image'], UPLOAD_ITEMS);
            if (!$img_path) $errors['image'] = "Image must be JPG, PNG, or WEBP under 5 MB.";
        }

        if (empty($errors)) {
            try {
                $uid = $_SESSION['user_id'];
                $pdo->prepare("
                    INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,image_path)
                    VALUES (?,?,?,?,?,?,?,?)
                ")->execute([$uid, $type, $cat, $loc, $title, $desc, $date, $img_path]);

                $item_id = (int)$pdo->lastInsertId();

                // ── Auto match check ─────────────────────────────
                run_match_check($item_id, $type, $title, $desc, $pdo, $submitter);
            } catch (\PDOException $e) {
                log_exception($e);
                $errors['_general'] = "Something went wrong while saving your report. Please try again.";
            }

            if (empty($errors)) {
                set_flash('success', 'Item reported successfully! You will be notified if a match is found.');
                header("Location: " . APP_URL . "/pages/my_reports.php"); exit;
            }
        }
    }
}

$default_type = in_array($_GET['type'] ?? '', ['lost', 'found']) ? $_GET['type'] : 'lost';
$selected_type = in_array($_POST['type'] ?? '', ['lost', 'found']) ? $_POST['type'] : $default_type;

$page_title    = 'File a Report';
$page_subtitle = 'Submit a lost or found report with details so others can help reunite the item.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-8">
    <div class="card shadow">
      <div class="card-header bg-white">
        <h5 class="mb-0"><i class="ti ti-plus me-1"></i>Report a Lost or Found Item</h5>
      </div>
      <div class="card-body p-4">
        <?php if (!empty($errors['_general'])): ?><div class="alert alert-danger"><?= e($errors['_general']) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label fw-semibold">Type <span class="text-danger">*</span></label>
            <div class="d-flex gap-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="type" value="lost" id="typeLost"
                  <?= $selected_type === 'lost' ? 'checked' : '' ?> required>
                <label class="form-check-label text-danger fw-bold" for="typeLost">I lost an item</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="type" value="found" id="typeFound"
                  <?= $selected_type === 'found' ? 'checked' : '' ?> required>
                <label class="form-check-label text-success fw-bold" for="typeFound">I Found an item</label>
              </div>
            </div>
            <div class="invalid-feedback d-block" style="<?= field_error('type', $errors) ? '' : 'display:none' ?>"><?= field_error_text('type', $errors) ?></div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="reportCategory" class="form-label">Category <span class="text-danger">*</span></label>
              <select name="category_id" id="reportCategory" class="form-select <?= field_error('category_id', $errors) ?>" required>
                <option value="">Select category…</option>
                <?php foreach ($categories as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= (($_POST['category_id']??0)==$c['id'])?'selected':'' ?>>
                    <?= e($c['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= field_error_text('category_id', $errors) ?: 'Please select a category.' ?></div>
            </div>
            <div class="col-md-6">
              <label for="reportLocation" class="form-label">Campus Location <span class="text-danger">*</span></label>
              <select name="location_id" id="reportLocation" class="form-select <?= field_error('location_id', $errors) ?>" required>
                <option value="">Select location…</option>
                <?php foreach ($locations as $l): ?>
                  <option value="<?= $l['id'] ?>" <?= (($_POST['location_id']??0)==$l['id'])?'selected':'' ?>>
                    <?= e($l['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= field_error_text('location_id', $errors) ?: 'Please select a location.' ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label for="reportTitle" class="form-label">Item Title <span class="text-danger">*</span></label>
            <input type="text" name="title" id="reportTitle" class="form-control <?= field_error('title', $errors) ?>" placeholder="e.g. Black Samsung Galaxy A54"
              value="<?= e($_POST['title'] ?? '') ?>" required>
            <div class="invalid-feedback"><?= field_error_text('title', $errors) ?: 'Title is required (min 3 characters).' ?></div>
          </div>

          <div class="mb-3">
            <label for="reportDesc" class="form-label">Description <span class="text-danger">*</span></label>
            <textarea name="description" id="reportDesc" class="form-control <?= field_error('description', $errors) ?>" rows="4"
              placeholder="Describe the item in detail — color, brand, markings, contents, etc." required minlength="10"><?= e($_POST['description'] ?? '') ?></textarea>
            <div class="invalid-feedback"><?= field_error_text('description', $errors) ?: 'Description is required (min 10 characters).' ?></div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="reportDate" class="form-label">Date Lost/Found <span class="text-danger">*</span></label>
              <input type="date" name="date_occurred" id="reportDate" class="form-control <?= field_error('date_occurred', $errors) ?>"
                max="<?= date('Y-m-d') ?>" value="<?= e($_POST['date_occurred'] ?? date('Y-m-d')) ?>" required>
              <div class="invalid-feedback"><?= field_error_text('date_occurred', $errors) ?: 'Please select a date.' ?></div>
            </div>
            <div class="col-md-6">
              <label for="imageInput" class="form-label">Photo <span class="text-muted small">(optional, max 5 MB)</span></label>
              <input type="file" name="image" id="imageInput" class="form-control <?= field_error('image', $errors) ?>" accept="image/jpeg,image/png,image/webp">
              <div class="invalid-feedback"><?= field_error_text('image', $errors) ?></div>
            </div>
          </div>

          <!-- Image preview -->
          <div id="preview-wrap" class="mb-3 d-none">
            <img id="preview-img" src="" class="img-thumbnail" style="max-height:180px" alt="Image preview">
          </div>

          <button type="submit" class="btn btn-primary px-4"><i class="ti ti-send me-1"></i>Submit Report</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
