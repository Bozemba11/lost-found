<?php
// ============================================================
// pages/report_found.php — Report a Found Item (Tailwind)
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$pdo       = db();
$submitter = current_user();
$locations = get_locations();
$errors    = [];
$old       = $_POST;

if (!defined('QUICK_CATEGORIES')) define('QUICK_CATEGORIES', [
    ['label' => 'Phone',    'icon' => 'fa-mobile-screen', 'cat_id' => 1],
    ['label' => 'Wallet',   'icon' => 'fa-wallet',        'cat_id' => 7],
    ['label' => 'Laptop',   'icon' => 'fa-laptop',        'cat_id' => 1],
    ['label' => 'Keys',     'icon' => 'fa-key',           'cat_id' => 4],
    ['label' => 'ID Card',  'icon' => 'fa-id-card',       'cat_id' => 2],
    ['label' => 'Backpack', 'icon' => 'fa-backpack',      'cat_id' => 5],
    ['label' => 'Charger',  'icon' => 'fa-plug',          'cat_id' => 1],
    ['label' => 'Other',    'icon' => 'fa-box',           'cat_id' => 9],
]);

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
        // Map 'whatsapp' to 'phone' (DB ENUM only allows phone/email)
        $contact_pref = in_array($raw_pref, ['phone','whatsapp']) ? 'phone' : ($raw_pref === 'email' ? 'email' : 'phone');
        $contact_val = sanitize($_POST['contact_value'] ?? '');
        $verify      = sanitize($_POST['ownership_verification'] ?? '');

        if (!$cat_id) $errors['category_id'] = "Select a category.";
        if (!$loc_id) $errors['location_id'] = "Select a location.";
        if (strlen($title) < 3) $errors['title'] = "Title is required (min 3 chars).";
        if (strlen($desc) < 10) $errors['description'] = "Description is required (min 10 chars).";
        if (!$date) $errors['date_occurred'] = "Date is required.";
        if (!$custody) $errors['custody'] = "Select where the item is currently.";
        if (in_array($contact_pref, ['phone','whatsapp']) && !preg_match('/^[\d\s\+\-\(\)]{7,20}$/', $contact_val)) {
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
                    INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,image_path,custody,contact_preference,contact_value,ownership_verification)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                ")->execute([
                    $uid, 'found',
                    $cat_id, $loc_id, $title, $desc, $date,
                    $img_path, $custody, $contact_pref,
                    $contact_val ?: null, $verify ?: null
                ]);

                $item_id = (int)$pdo->lastInsertId();
                run_match_check($item_id, 'found', $title, $desc, $pdo, $submitter);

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
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Report a Found Item - <?= e(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    .chip { transition: all 0.2s; cursor: pointer; user-select: none; }
    .chip.active { background-color: #22c55e; color: white; border-color: #22c55e; }
    .chip.is-invalid { border-color: #ef4444 !important; }
    .progress-bar { transition: width 0.4s ease; }
    .upload-area { transition: all 0.2s; }
    .upload-area.dragover { border-color: #16a34a; background: #f0fdf4; }
  </style>
</head>
<body class="bg-[#F4F6F8] font-sans antialiased">

  <!-- ===== Navigation Bar ===== -->
  <nav class="bg-white shadow-sm border-b">
    <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
      <a href="<?= APP_URL ?>" class="flex items-center gap-2 text-gray-800 hover:text-green-600 transition">
        <i class="fa-solid fa-arrow-left"></i>
        <span class="font-semibold"><?= e(APP_NAME) ?></span>
      </a>
      <span class="text-sm text-gray-500"><?= e($submitter['full_name'] ?? '') ?></span>
    </div>
  </nav>

  <!-- ===== Hero Header ===== -->
  <div class="relative h-56 bg-cover bg-center" style="background-image: url('<?= APP_URL ?>/assets/images/report-found-banner.png')">
    <div class="absolute inset-0 bg-gradient-to-b from-black/60 to-black/30"></div>
    <div class="absolute top-6 left-1/2 -translate-x-1/2 flex items-center gap-3 text-white">
      <div class="w-12 h-12 bg-green-500 rounded-full flex items-center justify-center text-2xl shadow-lg shadow-green-500/30">
        <i class="fa-solid fa-hand"></i>
      </div>
      <h1 class="text-3xl font-extrabold tracking-tight"><?= e(APP_NAME) ?></h1>
    </div>
  </div>

  <!-- ===== Form Card ===== -->
  <div class="max-w-2xl mx-auto bg-white shadow-lg -mt-8 relative rounded-2xl overflow-hidden mb-12">

    <!-- Progress -->
    <div class="px-8 pt-6">
      <div class="flex justify-between text-sm mb-2 text-gray-600">
        <span id="step-title">Step 1 of 2 — Item Details</span>
        <span id="step-counter">1 / 2</span>
      </div>
      <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
        <div id="progress" class="h-2 bg-green-500 rounded-full w-1/2 progress-bar"></div>
      </div>
    </div>

    <?php if (!empty($errors['_general'])): ?>
      <div class="mx-8 mt-4 bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= e($errors['_general']) ?>
      </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="foundForm">
      <?= csrf_field() ?>

      <div class="p-8 space-y-10">

        <!-- ============ STEP 1 ============ -->
        <div id="step1">

          <h2 class="text-3xl font-extrabold text-gray-800 mb-2">You Found Something? Awesome!</h2>
          <p class="text-gray-500">Thank you for helping reunite someone with their belongings at ARU!</p>

          <!-- Quick Categories -->
          <div class="mt-8">
            <p class="text-sm font-semibold text-gray-700 mb-3">Quick Category <span class="text-red-500">*</span></p>
            <input type="hidden" name="category_id" id="category_id"
              value="<?= e($old['category_id'] ?? '') ?>">
            <div class="flex flex-wrap gap-2" id="category-chips">
              <?php foreach (QUICK_CATEGORIES as $i => $chip): ?>
                <button type="button"
                  class="chip px-5 py-2 rounded-3xl text-sm border font-medium
                    <?= (!empty($old['category_id']) && (int)$old['category_id'] === $chip['cat_id']) || (empty($old['category_id']) && $i === 2) ? 'active bg-green-500 text-white border-green-500' : 'border-gray-300 text-gray-600 hover:border-green-400' ?>
                    <?= field_error('category_id', $errors) ? 'is-invalid' : '' ?>"
                  data-cat-id="<?= $chip['cat_id'] ?>"
                  onclick="selectCategory(this)">
                  <i class="fa-solid <?= $chip['icon'] ?> mr-1.5"></i>
                  <?= $chip['label'] ?>
                </button>
              <?php endforeach; ?>
            </div>
            <?php if (field_error('category_id', $errors)): ?>
              <p class="text-red-500 text-xs mt-1"><?= field_error_text('category_id', $errors) ?></p>
            <?php endif; ?>
          </div>

          <!-- Photo Upload -->
          <div class="mt-8">
            <p class="text-sm font-semibold text-gray-700 mb-3">Photo of the Item</p>
            <div id="dropzone"
              class="upload-area border-2 border-dashed border-green-300 rounded-2xl p-10 text-center hover:border-green-500 transition-colors cursor-pointer">
              <input type="file" name="image" id="imageInput" accept="image/jpeg,image/png,image/webp" class="hidden">
              <i class="fa-solid fa-cloud-arrow-up text-5xl text-green-400 mb-4"></i>
              <p class="font-medium text-gray-700">Drag and drop photos here</p>
              <p class="text-sm text-gray-400 mt-1">or click to browse</p>
              <p class="text-xs text-gray-400 mt-2">Optional, max 5MB</p>
            </div>
            <div id="previewWrap" class="hidden mt-3 relative inline-block">
              <img id="previewImg" src="" alt="Preview" class="h-32 rounded-xl shadow-md">
              <button type="button" id="removePreview"
                class="absolute -top-2 -right-2 w-7 h-7 bg-red-500 text-white rounded-full flex items-center justify-center text-xs shadow hover:bg-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
              </button>
            </div>
            <?php if (field_error('image', $errors)): ?>
              <p class="text-red-500 text-xs mt-1"><?= field_error_text('image', $errors) ?></p>
            <?php endif; ?>
          </div>

          <!-- Where / When -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-8">
            <div>
              <label for="location_id" class="block text-sm font-semibold text-gray-700 mb-1.5">
                Where was it found? <span class="text-red-500">*</span>
              </label>
              <select name="location_id" id="location_id"
                class="w-full border <?= field_error('location_id', $errors) ? 'border-red-400' : 'border-gray-300' ?> rounded-xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 bg-white text-gray-700">
                <option value="">Select campus location...</option>
                <?php foreach ($locations as $l): ?>
                  <option value="<?= $l['id'] ?>" <?= (!empty($old['location_id']) && (int)$old['location_id'] === (int)$l['id']) ? 'selected' : '' ?>>
                    <?= e($l['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <?php if (field_error('location_id', $errors)): ?>
                <p class="text-red-500 text-xs mt-1"><?= field_error_text('location_id', $errors) ?></p>
              <?php endif; ?>
            </div>
            <div>
              <label for="date_occurred" class="block text-sm font-semibold text-gray-700 mb-1.5">
                When did you find it? <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input type="date" name="date_occurred" id="date_occurred"
                  max="<?= date('Y-m-d') ?>"
                  value="<?= e($old['date_occurred'] ?? date('Y-m-d')) ?>"
                  class="w-full border <?= field_error('date_occurred', $errors) ? 'border-red-400' : 'border-gray-300' ?> rounded-xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 text-gray-700">
                <i class="fa-regular fa-calendar absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none"></i>
              </div>
              <?php if (field_error('date_occurred', $errors)): ?>
                <p class="text-red-500 text-xs mt-1"><?= field_error_text('date_occurred', $errors) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- Title -->
          <div class="mt-6">
            <label for="title" class="block text-sm font-semibold text-gray-700 mb-1.5">
              Short Description / Title <span class="text-red-500">*</span>
            </label>
            <input type="text" name="title" id="title"
              placeholder="e.g. Black iPhone 14 in blue case, Set of keys with red fob..."
              value="<?= e($old['title'] ?? '') ?>"
              class="w-full border <?= field_error('title', $errors) ? 'border-red-400' : 'border-gray-300' ?> rounded-xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 text-gray-700">
            <?php if (field_error('title', $errors)): ?>
              <p class="text-red-500 text-xs mt-1"><?= field_error_text('title', $errors) ?></p>
            <?php endif; ?>
          </div>

          <!-- Description -->
          <div class="mt-6">
            <label for="description" class="block text-sm font-semibold text-gray-700 mb-1.5">
              Detailed Description <span class="text-red-500">*</span>
            </label>
            <textarea name="description" id="description" rows="4"
              placeholder="Color, brand, unique marks, scratches, contents inside, etc..."
              class="w-full border <?= field_error('description', $errors) ? 'border-red-400' : 'border-gray-300' ?> rounded-2xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 text-gray-700"><?= e($old['description'] ?? '') ?></textarea>
            <?php if (field_error('description', $errors)): ?>
              <p class="text-red-500 text-xs mt-1"><?= field_error_text('description', $errors) ?></p>
            <?php endif; ?>
          </div>

          <!-- Next Button -->
          <div class="flex justify-end mt-10">
            <button type="button" onclick="goToStep2()"
              class="bg-green-500 hover:bg-green-600 text-white font-bold px-8 py-4 rounded-2xl flex items-center gap-2 transition shadow-lg shadow-green-500/25">
              Next: Contact Details
              <i class="fa-solid fa-arrow-right"></i>
            </button>
          </div>
        </div>

        <!-- ============ STEP 2 ============ -->
        <div id="step2" class="hidden">

          <h2 class="text-3xl font-extrabold text-gray-800 mb-2">Almost Done — Help Verify Ownership</h2>
          <p class="text-gray-500">We just need a few more details to safely reunite this item with its owner.</p>

          <!-- Current Item Location -->
          <div class="mt-8">
            <p class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
              Current Item Location <span class="text-red-500">*</span>
              <span class="text-xs text-gray-400 font-normal">(not public)</span>
            </p>
            <div class="space-y-3" id="custody-group">
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition custody-option
                <?= $old['custody'] === 'kept_by_me' || empty($old['custody']) ? '' : 'border-gray-200 hover:bg-gray-50' ?>
                <?= $old['custody'] === 'kept_by_me' ? 'border-green-500 bg-green-50' : '' ?>">
                <input type="radio" name="custody" value="kept_by_me"
                  <?= $old['custody'] === 'kept_by_me' || empty($old['custody']) ? 'checked' : '' ?>
                  onchange="selectCustody(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-solid fa-user text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">Kept by Me</p>
                  <p class="text-sm text-gray-500">I am holding onto the item securely</p>
                </div>
              </label>
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition custody-option
                <?= ($old['custody'] ?? 'security_office') === 'security_office' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:bg-gray-50' ?>">
                <input type="radio" name="custody" value="security_office"
                  <?= ($old['custody'] ?? 'security_office') === 'security_office' ? 'checked' : '' ?>
                  onchange="selectCustody(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-solid fa-shield-halved text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">Submitted to Security Office</p>
                  <p class="text-sm text-gray-500">Dropped off at the campus security post</p>
                </div>
              </label>
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition custody-option
                <?= ($old['custody'] ?? '') === 'department_office' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:bg-gray-50' ?>">
                <input type="radio" name="custody" value="department_office"
                  <?= ($old['custody'] ?? '') === 'department_office' ? 'checked' : '' ?>
                  onchange="selectCustody(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-solid fa-building text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">Submitted to Department Office</p>
                  <p class="text-sm text-gray-500">Left at the respective faculty or department office</p>
                </div>
              </label>
            </div>
            <?php if (field_error('custody', $errors)): ?>
              <p class="text-red-500 text-xs mt-1"><?= field_error_text('custody', $errors) ?></p>
            <?php endif; ?>
          </div>

          <!-- Verification Detail -->
          <div class="mt-8">
            <label for="ownership_verification" class="block text-sm font-semibold text-gray-700 mb-2">
              Verification Detail
              <span class="text-xs text-gray-400 font-normal">(not public)</span>
            </label>
            <textarea name="ownership_verification" id="ownership_verification" rows="3"
              placeholder="e.g. Serial number, password hint, unique scratch, contents inside..."
              class="w-full border border-gray-300 rounded-2xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 text-gray-700"><?= e($old['ownership_verification'] ?? '') ?></textarea>
            <p class="text-xs text-gray-400 mt-2 flex items-center gap-1">
              <i class="fa-solid fa-circle-info"></i>
              This detail is <strong>never shown publicly</strong>. Only administrators see it when reviewing claims to verify ownership.
            </p>
          </div>

          <!-- Contact Preference -->
          <div class="mt-8">
            <p class="text-sm font-semibold text-gray-700 mb-1">Contact Preference</p>
            <p class="text-xs text-gray-500 mb-3">How should the owner reach you? (shared only when a verified claim is made.)</p>
            <div class="space-y-3" id="contact-group">
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition contact-option
                <?= ($old['contact_preference'] ?? 'phone') === 'phone' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:bg-gray-50' ?>">
                <input type="radio" name="contact_preference" value="phone"
                  <?= ($old['contact_preference'] ?? 'phone') === 'phone' ? 'checked' : '' ?>
                  onchange="selectContact(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-solid fa-phone text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">Phone</p>
                  <p class="text-sm text-gray-500">Share your phone number with the verified owner</p>
                </div>
              </label>
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition contact-option
                <?= ($old['contact_preference'] ?? '') === 'email' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:bg-gray-50' ?>">
                <input type="radio" name="contact_preference" value="email"
                  <?= ($old['contact_preference'] ?? '') === 'email' ? 'checked' : '' ?>
                  onchange="selectContact(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-solid fa-envelope text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">Email</p>
                  <p class="text-sm text-gray-500">Share your email address with the verified owner</p>
                </div>
              </label>
              <label class="flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition contact-option
                <?= ($old['contact_preference'] ?? '') === 'whatsapp' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:bg-gray-50' ?>">
                <input type="radio" name="contact_preference" value="whatsapp"
                  <?= ($old['contact_preference'] ?? '') === 'whatsapp' ? 'checked' : '' ?>
                  onchange="selectContact(this)" class="w-5 h-5 accent-green-500">
                <i class="fa-brands fa-whatsapp text-gray-600 text-lg w-6 text-center"></i>
                <div class="flex-1">
                  <p class="font-medium text-gray-800">WhatsApp</p>
                  <p class="text-sm text-gray-500">Share your WhatsApp number with the verified owner</p>
                </div>
              </label>
            </div>
            <div class="mt-3">
              <input type="text" name="contact_value" id="contact_value"
                placeholder="<?= ($old['contact_preference'] ?? 'phone') === 'email' ? 'e.g. you@example.com' : 'e.g. 0712 345 678' ?>"
                value="<?= e($old['contact_value'] ?? '') ?>"
                class="w-full border <?= field_error('contact_value', $errors) ? 'border-red-400' : 'border-gray-300' ?> rounded-xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-green-500/40 focus:border-green-500 text-gray-700">
              <?php if (field_error('contact_value', $errors)): ?>
                <p class="text-red-500 text-xs mt-1"><?= field_error_text('contact_value', $errors) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- Actions -->
          <div class="flex gap-4 mt-10">
            <button type="button" onclick="goToStep1()"
              class="flex-1 border-2 border-gray-300 hover:bg-gray-50 font-bold py-4 rounded-2xl text-gray-600 transition">
              <i class="fa-solid fa-arrow-left mr-2"></i>Back
            </button>
            <button type="submit"
              class="flex-[2] bg-green-500 hover:bg-green-600 text-white font-bold py-4 rounded-2xl transition shadow-lg shadow-green-500/25 flex items-center justify-center gap-2">
              <i class="fa-solid fa-hand"></i>
              Submit Found Item Report
            </button>
          </div>

          <p class="text-center text-green-600 text-sm mt-6 font-medium flex items-center justify-center gap-1.5">
            <i class="fa-solid fa-heart"></i>
            Thank you for helping someone out today!
          </p>
        </div>

      </div>
    </form>
  </div>

  <script>
    // ===== Category Chips =====
    function selectCategory(el) {
      document.querySelectorAll('.chip').forEach(c => {
        c.classList.remove('active', 'is-invalid');
        c.className = c.className.replace(/bg-green-500 text-white border-green-500/g, '');
        c.classList.add('border-gray-300', 'text-gray-600', 'hover:border-green-400');
      });
      el.classList.remove('border-gray-300', 'text-gray-600', 'hover:border-green-400', 'is-invalid');
      el.classList.add('active', 'bg-green-500', 'text-white', 'border-green-500');
      document.getElementById('category_id').value = el.dataset.catId;
      // Clear error
      var err = el.closest('.mt-8').querySelector('.text-red-500.text-xs');
      if (err) err.remove();
    }

    <?php if (!empty($old['category_id'])): ?>
      document.querySelectorAll('.chip').forEach(function(c) {
        if (parseInt(c.dataset.catId) === parseInt(<?= (int)$old['category_id'] ?>)) {
          selectCategory(c);
        }
      });
    <?php else: ?>
      // Pre-select Laptop (third chip)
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
        previewWrap.classList.remove('hidden');
        dropzone.classList.add('hidden');
      };
      reader.readAsDataURL(file);
    });

    removeBtn.addEventListener('click', function() {
      imgInput.value = '';
      previewWrap.classList.add('hidden');
      previewImg.src = '';
      dropzone.classList.remove('hidden');
    });

    // Drag and drop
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
      // Validate step 1 fields before proceeding
      var valid = true;
      var catId = document.getElementById('category_id').value;
      var loc = document.getElementById('location_id').value;
      var title = document.getElementById('title').value.trim();
      var desc = document.getElementById('description').value.trim();
      var date = document.getElementById('date_occurred').value;

      // Clear previous inline errors
      document.querySelectorAll('.field-error').forEach(function(e) { e.remove(); });
      document.querySelectorAll('.is-invalid').forEach(function(e) { e.classList.remove('is-invalid'); });

      if (!catId) {
        document.querySelector('.chip').closest('.mt-8').insertAdjacentHTML('beforeend',
          '<p class="field-error text-red-500 text-xs mt-1">Select a category.</p>');
        valid = false;
      }
      if (!loc) {
        document.getElementById('location_id').classList.add('is-invalid');
        document.getElementById('location_id').insertAdjacentHTML('afterend',
          '<p class="field-error text-red-500 text-xs mt-1">Select a location.</p>');
        valid = false;
      }
      if (title.length < 3) {
        document.getElementById('title').classList.add('is-invalid');
        document.getElementById('title').insertAdjacentHTML('afterend',
          '<p class="field-error text-red-500 text-xs mt-1">Title is required (min 3 chars).</p>');
        valid = false;
      }
      if (desc.length < 10) {
        document.getElementById('description').classList.add('is-invalid');
        document.getElementById('description').insertAdjacentHTML('afterend',
          '<p class="field-error text-red-500 text-xs mt-1">Description is required (min 10 chars).</p>');
        valid = false;
      }
      if (!date) {
        document.getElementById('date_occurred').classList.add('is-invalid');
        document.getElementById('date_occurred').insertAdjacentHTML('afterend',
          '<p class="field-error text-red-500 text-xs mt-1">Date is required.</p>');
        valid = false;
      }

      if (!valid) return;

      document.getElementById('step1').classList.add('hidden');
      document.getElementById('step2').classList.remove('hidden');
      document.getElementById('step-title').textContent = "Step 2 of 2 — Verification & Contact";
      document.getElementById('step-counter').textContent = "2 / 2";
      document.getElementById('progress').style.width = "100%";
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function goToStep1() {
      document.getElementById('step2').classList.add('hidden');
      document.getElementById('step1').classList.remove('hidden');
      document.getElementById('step-title').textContent = "Step 1 of 2 — Item Details";
      document.getElementById('step-counter').textContent = "1 / 2";
      document.getElementById('progress').style.width = "50%";
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ===== Custody Selection =====
    function selectCustody(el) {
      document.querySelectorAll('.custody-option').forEach(function(opt) {
        opt.className = 'flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition custody-option border-gray-200 hover:bg-gray-50';
      });
      el.closest('.custody-option').classList.remove('border-gray-200', 'hover:bg-gray-50');
      el.closest('.custody-option').classList.add('border-green-500', 'bg-green-50');
    }

    // ===== Contact Selection =====
    function selectContact(el) {
      document.querySelectorAll('.contact-option').forEach(function(opt) {
        opt.className = 'flex items-center gap-4 border p-4 rounded-2xl cursor-pointer transition contact-option border-gray-200 hover:bg-gray-50';
      });
      el.closest('.contact-option').classList.remove('border-gray-200', 'hover:bg-gray-50');
      el.closest('.contact-option').classList.add('border-green-500', 'bg-green-50');

      var input = document.getElementById('contact_value');
      input.placeholder = el.value === 'email' ? 'e.g. you@example.com' : 'e.g. 0712 345 678';
    }

    // ===== Real-time validation =====
    document.querySelectorAll('#step1 input, #step1 select, #step1 textarea').forEach(function(el) {
      el.addEventListener('blur', function() {
        if (this.classList.contains('is-invalid')) {
          this.classList.remove('is-invalid');
          var err = this.parentNode.querySelector('.field-error') || this.parentNode.parentNode.querySelector('.field-error');
          if (err) err.remove();
        }
      });
    });

    // ===== Show server-side step 2 if errors present =====
    <?php if (!empty($errors) && !isset($errors['_general'])): ?>
      (function() {
        var hasStep2Errors = <?= (!empty($errors['custody']) || !empty($errors['contact_value'])) ? 'true' : 'false' ?>;
        if (hasStep2Errors) goToStep2();
      })();
    <?php endif; ?>
  </script>

</body>
</html>
