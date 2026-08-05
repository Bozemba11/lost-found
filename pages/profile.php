<?php
// ============================================================
// pages/profile.php — Account & profile settings
// Users can update their full name, phone, student/staff ID,
// and change their password. Email is the login identifier and
// stays immutable (ARU accounts only).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
$pdo    = db();
$user   = current_user();
$uid    = (int)$user['id'];
$errors = [];
$old    = [
    'full_name'  => $user['full_name'],
    'phone'      => $user['phone']  ?? '',
    'student_id' => $user['student_id'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors['_general'] = 'Invalid request. Please try again.';
    } else {
        $fullName  = sanitize($_POST['full_name'] ?? '');
        $phone     = sanitize($_POST['phone'] ?? '');
        $studentId = sanitize($_POST['student_id'] ?? '');
        $curPw     = (string)($_POST['current_password'] ?? '');
        $newPw     = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['new_password_confirm'] ?? '');

        if (strlen($fullName) < 3) {
            $errors['full_name'] = 'Please enter your full name.';
        }
        if ($phone !== '' && !preg_match('/^[\d\s\+\-\(\)]{7,20}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number (or leave blank).';
        }
        if (strlen($studentId) > 40) {
            $errors['student_id'] = 'Registration/Staff number is too long.';
        }

        $changePw = $newPw !== '' || $confirmPw !== '';
        if ($changePw) {
            if (!verify_password($curPw, $user['password'])) {
                $errors['current_password'] = 'Your current password is incorrect.';
            }
            if (strlen($newPw) < 8 || !preg_match('/[A-Za-z]/', $newPw) || !preg_match('/\d/', $newPw)) {
                $errors['new_password'] = 'Password must be at least 8 characters and contain letters and numbers.';
            } elseif ($newPw !== $confirmPw) {
                $errors['new_password_confirm'] = 'Passwords do not match.';
            }
        }

        if (empty($errors)) {
            try {
                if ($changePw) {
                    $pdo->prepare("UPDATE users SET full_name=?, phone=?, student_id=?, password=? WHERE id=?")
                        ->execute([$fullName, $phone ?: null, $studentId ?: null, hash_password($newPw), $uid]);
                } else {
                    $pdo->prepare("UPDATE users SET full_name=?, phone=?, student_id=? WHERE id=?")
                        ->execute([$fullName, $phone ?: null, $studentId ?: null, $uid]);
                }
                set_flash('success', 'Your profile has been updated.');
                header('Location: ' . APP_URL . '/pages/profile.php');
                exit;
            } catch (\PDOException $e) {
                log_exception($e);
                $errors['_general'] = 'Something went wrong while saving your profile. Please try again.';
            }
        }
        $old = compact('fullName', 'phone', 'studentId');
    }
}

$page_title    = 'Profile & Settings';
$page_subtitle = 'Manage your account details and contact information.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-8 col-lg-7">

    <?php if (!empty($errors['_general'])): ?>
      <div class="alert alert-danger d-flex align-items-center gap-2">
        <i class="ti ti-alert-circle"></i><span><?= e($errors['_general']) ?></span>
      </div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
      <div class="card-body p-4">
        <div class="d-flex align-items-center gap-3 mb-4">
          <div class="icon-circle"><i class="ti ti-user"></i></div>
          <div>
            <h5 class="mb-0 fw-bold"><?= e($user['full_name']) ?></h5>
            <p class="text-muted mb-0 small"><?= e($user['email']) ?>
              <?php if (!empty($user['student_id'])): ?> &middot; <?= e($user['student_id']) ?><?php endif; ?>
            </p>
          </div>
        </div>

        <form method="POST" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="pfFullName" class="form-label fw-semibold">Full Name</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-user"></i></span>
              <input type="text" name="full_name" id="pfFullName" required autocomplete="name"
                value="<?= e($old['full_name']) ?>"
                class="form-control <?= field_error('full_name', $errors) ?>">
              <div class="invalid-feedback"><?= field_error_text('full_name', $errors) ?: 'Please enter your full name.' ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label for="pfEmail" class="form-label fw-semibold">ARU Email</label>
            <div class="input-group">
              <span class="input-group-text"><i class="ti ti-mail"></i></span>
              <input type="email" id="pfEmail" class="form-control" value="<?= e($user['email']) ?>" disabled>
            </div>
            <p class="small text-muted mt-1 mb-0"><i class="ti ti-lock me-1"></i>Your email is your login and cannot be changed.</p>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="pfPhone" class="form-label fw-semibold">Phone / WhatsApp</label>
              <div class="input-group has-validation">
                <span class="input-group-text"><i class="ti ti-phone"></i></span>
                <input type="tel" name="phone" id="pfPhone" autocomplete="tel"
                  placeholder="e.g. 0712 345 678"
                  value="<?= e($old['phone']) ?>"
                  class="form-control <?= field_error('phone', $errors) ?>">
                <div class="invalid-feedback"><?= field_error_text('phone', $errors) ?: 'Enter a valid phone number.' ?></div>
              </div>
              <p class="small text-muted mt-1 mb-0">Used for WhatsApp alerts and as your default contact.</p>
            </div>
            <div class="col-md-6">
              <label for="pfStudentId" class="form-label fw-semibold">Registration / Staff No.</label>
              <div class="input-group has-validation">
                <span class="input-group-text"><i class="ti ti-id"></i></span>
                <input type="text" name="student_id" id="pfStudentId"
                  placeholder="e.g. BSc-ARU-2023-0123"
                  value="<?= e($old['student_id']) ?>"
                  class="form-control <?= field_error('student_id', $errors) ?>">
                <div class="invalid-feedback"><?= field_error_text('student_id', $errors) ?></div>
              </div>
            </div>
          </div>

          <hr class="my-4">

          <h6 class="fw-bold mb-3"><i class="ti ti-lock me-1"></i>Change Password</h6>
          <p class="small text-muted mb-3">Leave these fields blank to keep your current password.</p>

          <div class="mb-3">
            <label for="pfCurrentPw" class="form-label fw-semibold">Current Password</label>
            <input type="password" name="current_password" id="pfCurrentPw" autocomplete="current-password"
              class="form-control <?= field_error('current_password', $errors) ?>">
            <div class="invalid-feedback"><?= field_error_text('current_password', $errors) ?></div>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="pfNewPw" class="form-label fw-semibold">New Password</label>
              <input type="password" name="new_password" id="pfNewPw" autocomplete="new-password"
                class="form-control <?= field_error('new_password', $errors) ?>">
              <div class="invalid-feedback"><?= field_error_text('new_password', $errors) ?: 'At least 8 characters with letters and numbers.' ?></div>
            </div>
            <div class="col-md-6">
              <label for="pfNewPwConfirm" class="form-label fw-semibold">Confirm New Password</label>
              <input type="password" name="new_password_confirm" id="pfNewPwConfirm" autocomplete="new-password"
                class="form-control <?= field_error('new_password_confirm', $errors) ?>">
              <div class="invalid-feedback"><?= field_error_text('new_password_confirm', $errors) ?></div>
            </div>
          </div>

          <button type="submit" class="btn btn-primary mt-4">
            <i class="ti ti-device-floppy me-1"></i>Save Changes
          </button>
        </form>
      </div>
    </div>

    <div class="card shadow-sm">
      <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <h6 class="mb-1 fw-bold"><i class="ti ti-bell me-1"></i>Notification preferences</h6>
          <p class="text-muted small mb-0">Choose which alerts you receive and on which channels.</p>
        </div>
        <a href="<?= APP_URL ?>/pages/notification_settings.php" class="btn btn-outline-primary">
          <i class="ti ti-settings me-1"></i>Notification Settings
        </a>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
