<?php
// ============================================================
// auth/register.php - Create an account
// Access is restricted to official @aru.ac.tz email addresses.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    header('Location: ' . APP_URL . home_for_role($_SESSION['user_role'] ?? 'student'));
    exit;
}

$errors = [];
$old    = [
    'full_name'  => $_POST['full_name']  ?? '',
    'email'      => $_POST['email']      ?? '',
    'student_id' => $_POST['student_id'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors['_general'] = 'Invalid request. Please try again.';
    } else {
        $fullName   = sanitize($_POST['full_name'] ?? '');
        $email      = strtolower(sanitize($_POST['email'] ?? ''));
        $studentId  = sanitize($_POST['student_id'] ?? '');
        $password   = (string)($_POST['password'] ?? '');
        $confirm    = (string)($_POST['password_confirm'] ?? '');

        if (strlen($fullName) < 3) {
            $errors['full_name'] = 'Please enter your full name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (!is_aru_email($email)) {
            $errors['email'] = 'Registration is restricted to official @aru.ac.tz addresses.';
        } else {
            $dup = db()->prepare('SELECT id FROM users WHERE email=?');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                $errors['email'] = 'An account with this email already exists.';
            }
        }
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters and contain letters and numbers.';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            try {
                db()->prepare(
                    "INSERT INTO users (full_name, email, password, role, student_id)
                     VALUES (?,?,?, 'student', ?)"
                )->execute([$fullName, $email, hash_password($password), $studentId ?: null]);

                $uid = (int)db()->lastInsertId();
                invalidate_stats_cache();
                // Default notification preferences row.
                db()->prepare(
                    "INSERT INTO notification_preferences (user_id) VALUES (?)"
                )->execute([$uid]);

                $user = login_user($email, $password);
                set_flash('success', 'Welcome to ' . APP_NAME . ', ' . explode(' ', $fullName)[0] . '!');
                header('Location: ' . APP_URL . '/pages/dashboard.php');
                exit;
            } catch (PDOException $e) {
                log_exception($e);
                $errors['_general'] = 'Something went wrong while creating your account. Please try again.';
            }
        }
    }
}

$page_title       = 'Create an Account';
$page_subtitle    = 'Join the ARU community to report and reunite lost items.';
$hide_page_header = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6 col-xl-5">

    <div class="text-center mb-4">
      <h1 class="h3 mb-1">Create an account</h1>
      <p class="text-muted small">Register with your official ARU email to get started.</p>
    </div>

    <div class="card shadow-sm">
      <div class="card-body p-4">
        <?php if (!empty($errors['_general'])): ?>
          <div class="alert alert-danger d-flex align-items-center gap-2 small">
            <i class="ti ti-alert-circle"></i><span><?= e($errors['_general']) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="full_name" class="form-label">Full Name</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-user"></i></span>
              <input type="text" name="full_name" id="full_name" required
                autocomplete="name"
                value="<?= e($old['full_name']) ?>"
                class="form-control <?= !empty($errors['full_name']) ? 'is-invalid' : '' ?>">
              <div class="invalid-feedback"><?= e($errors['full_name'] ?? 'Please enter your full name.') ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label">ARU Email</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-mail"></i></span>
              <input type="email" name="email" id="email" required
                title="Must be an official @aru.ac.tz address"
                placeholder="you@aru.ac.tz"
                value="<?= e($old['email']) ?>"
                class="form-control <?= !empty($errors['email']) ? 'is-invalid' : '' ?>">
              <div class="invalid-feedback"><?= e($errors['email'] ?? 'Enter your official ARU email.') ?></div>
            </div>
            <p class="small text-muted mt-1 mb-0"><i class="ti ti-shield me-1"></i>Restricted to official ARU addresses for campus safety.</p>
          </div>

          <div class="mb-3">
            <label for="student_id" class="form-label">Registration / Staff No. <span class="text-muted fw-normal small">(optional)</span></label>
            <div class="input-group">
              <span class="input-group-text"><i class="ti ti-id"></i></span>
              <input type="text" name="student_id" id="student_id"
                placeholder="e.g. BSc-ARU-2023-0123"
                value="<?= e($old['student_id']) ?>"
                class="form-control">
            </div>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-lock"></i></span>
              <input type="password" name="password" id="password" required
                autocomplete="new-password"
                class="form-control <?= !empty($errors['password']) ? 'is-invalid' : '' ?>">
              <button type="button" onclick="togglePw()" class="btn btn-outline-secondary" tabindex="-1" aria-label="Toggle password visibility">
                <i class="ti ti-eye" id="eyeIcon"></i>
              </button>
              <div class="invalid-feedback"><?= e($errors['password'] ?? 'At least 8 characters with letters and numbers.') ?></div>
            </div>
            <p class="small text-muted mt-1 mb-0">At least 8 characters with letters and numbers.</p>
          </div>

          <div class="mb-3">
            <label for="password_confirm" class="form-label">Confirm Password</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-lock"></i></span>
              <input type="password" name="password_confirm" id="password_confirm" required
                autocomplete="new-password"
                class="form-control <?= !empty($errors['password_confirm']) ? 'is-invalid' : '' ?>">
              <div class="invalid-feedback"><?= e($errors['password_confirm'] ?? 'Please confirm your password.') ?></div>
            </div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-3 fw-bold">
            <i class="ti ti-user-plus me-1"></i>Create Account
          </button>
        </form>

        <p class="text-center small mt-4 mb-0">
          <span class="text-muted">Already have an account?</span>
          <a href="<?= APP_URL ?>/auth/login.php">Sign in</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script>
  function togglePw() {
    var el = document.getElementById('password');
    var icon = document.getElementById('eyeIcon');
    if (el.type === 'password') { el.type = 'text'; icon.className = 'ti ti-eye-off'; }
    else { el.type = 'password'; icon.className = 'ti ti-eye'; }
  }
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

