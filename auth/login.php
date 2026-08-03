<?php
// ============================================================
// auth/login.php - Sign in
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    header('Location: ' . APP_URL . home_for_role($_SESSION['user_role'] ?? 'student'));
    exit;
}

$errors = [];
$old    = ['email' => $_POST['email'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors['_general'] = 'Invalid request. Please try again.';
    } else {
        $email    = sanitize($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (!is_aru_email($email)) {
            $errors['email'] = 'Only @aru.ac.tz accounts can access this system.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if (empty($errors)) {
            $user = login_user($email, $password);
            if (!$user) {
                $errors['_general'] = 'Incorrect email or password.';
            } else {
                // Validate redirect target to avoid open redirects.
                $redirect = $_POST['redirect'] ?? '';
                $isSafe   = str_starts_with($redirect, APP_URL) || str_starts_with($redirect, '/');
                if (!$isSafe || str_starts_with($redirect, '//')) {
                    $redirect = home_for_role($user['role']);
                }
                header('Location: ' . ($isSafe && $redirect !== '' && !str_starts_with($redirect, '//') ? $redirect : APP_URL . home_for_role($user['role'])));
                exit;
            }
        }
    }
}

$redirect = sanitize($_GET['redirect'] ?? '');

$page_title       = 'Sign In';
$page_subtitle    = 'Sign in to manage your lost & found reports.';
$hide_page_header = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6 col-xl-5">

    <div class="text-center mb-4">
      <h1 class="h3 mb-1">Welcome back</h1>
      <p class="text-muted small">Sign in to manage your lost &amp; found reports.</p>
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
          <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

          <div class="mb-3">
            <label for="email" class="form-label">ARU Email</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-mail"></i></span>
              <input type="email" name="email" id="email" required autofocus
                placeholder="you@aru.ac.tz"
                value="<?= e($old['email']) ?>"
                class="form-control <?= !empty($errors['email']) ? 'is-invalid' : '' ?>">
              <div class="invalid-feedback"><?= e($errors['email'] ?? 'Please enter your ARU email.') ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="input-group has-validation">
              <span class="input-group-text"><i class="ti ti-lock"></i></span>
              <input type="password" name="password" id="password" required
                class="form-control <?= !empty($errors['password']) ? 'is-invalid' : '' ?>">
              <button type="button" onclick="togglePw()" class="btn btn-outline-secondary" tabindex="-1" aria-label="Toggle password visibility">
                <i class="ti ti-eye" id="eyeIcon"></i>
              </button>
              <div class="invalid-feedback"><?= e($errors['password'] ?? 'Please enter your password.') ?></div>
            </div>
          </div>

          <button type="submit" class="btn btn-success w-100 py-3 fw-bold">
            <i class="ti ti-login me-1"></i>Sign In
          </button>
        </form>

        <div class="text-center small mt-4">
          <a href="<?= APP_URL ?>/auth/forgot_password.php" class="d-block mb-2">Forgot your password?</a>
          <span class="text-muted">New here?</span> <a href="<?= APP_URL ?>/auth/register.php">Create an account</a>
        </div>

        <p class="text-center text-muted small mt-3 mb-0">
          Only official <strong>@aru.ac.tz</strong> addresses can register.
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
