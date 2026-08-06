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
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if (empty($errors)) {
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
            if (login_attempt_blocked($email, $ip)) {
                $errors['_general'] = 'Too many failed attempts. Please try again in 15 minutes.';
            } else {
                $user = login_user($email, $password);
                if (!$user) {
                    record_failed_login($email, $ip);
                    $errors['_general'] = 'Incorrect email or password.';
                } else {
                    clear_failed_login($email, $ip);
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
}

$redirect = sanitize($_GET['redirect'] ?? '');

$page_title       = 'Sign In';
$page_subtitle    = 'Sign in to manage your lost & found reports.';
$hide_page_header = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="auth-page py-5">
  <style>
    .auth-grid {
      display: grid;
      grid-template-columns: 1.7fr 1fr;
      gap: 2.5rem;
      align-items: center;
      max-width: 1040px;
      margin-inline: auto;
    }
    .auth-brand__logo { width: 88px; height: 88px; object-fit: contain; }
    @media (max-width: 991.98px) {
      .auth-grid { grid-template-columns: 1fr; gap: 1.75rem; }
      .auth-brand__logo { width: 72px; height: 72px; }
    }
  </style>

  <div class="container">
    <!-- Left: branding + capabilities -->
    <div class="auth-grid">

      <div class="auth-brand">
        <img src="<?= APP_URL ?>/assets/images/aru-logo.png"
             alt="<?= e(APP_NAME) ?> logo"
             class="auth-brand__logo">
        <h1 class="h3 fw-bold mt-4 mb-1"><?= e(APP_NAME) ?> (LFMS)</h1>
        <p class="text-muted mb-0" style="max-width:480px">
          Ardhi University Lost &amp; Found is a campus platform created to help the community
          report, search and safely reunite lost items.
        </p>

        <ul class="list-unstyled d-grid gap-4 pt-4 mt-4 mb-0 border-top">
          <li class="d-flex align-items-start gap-3">
            <i class="ti ti-circle-check fs-5 text-success mt-1 flex-shrink-0"></i>
            <div>
              <p class="fw-semibold mb-1">Report lost &amp; found</p>
              <p class="text-muted small mb-0">File a report in minutes for anything lost or found on campus.</p>
            </div>
          </li>
          <li class="d-flex align-items-start gap-3">
            <i class="ti ti-shield-lock fs-5 text-success mt-1 flex-shrink-0"></i>
            <div>
              <p class="fw-semibold mb-1">Secure ownership verification</p>
              <p class="text-muted small mb-0">Claims are verified before items are handed over to anyone.</p>
            </div>
          </li>
          <li class="d-flex align-items-start gap-3">
            <i class="ti ti-bell-ringing fs-5 text-success mt-1 flex-shrink-0"></i>
            <div>
              <p class="fw-semibold mb-1">Instant match alerts</p>
              <p class="text-muted small mb-0">Get notified the moment a match is found for your item.</p>
            </div>
          </li>
          <li class="d-flex align-items-start gap-3">
            <i class="ti ti-map-search fs-5 text-success mt-1 flex-shrink-0"></i>
            <div>
              <p class="fw-semibold mb-1">Campus-wide repository</p>
              <p class="text-muted small mb-0">Browse open reports by keyword, category or location.</p>
            </div>
          </li>
        </ul>
      </div>

      <!-- Right: sign-in form -->
      <div class="card shadow-sm border-0">
        <div class="card-body p-4 p-md-5">
          <h2 class="h5 fw-bold mb-3">Provide your credentials to login the system</h2>

          <?php if (!empty($errors['_general'])): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 small">
              <i class="ti ti-alert-circle"></i><span><?= e($errors['_general']) ?></span>
            </div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

            <div class="mb-3">
              <label for="email" class="form-label">Username / ARU Email</label>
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

            <button type="submit" class="btn btn-primary w-100 py-3 fw-bold">
              <i class="ti ti-login me-1"></i>Sign In
            </button>
          </form>

          <div class="text-center small mt-4">
            <a href="<?= APP_URL ?>/auth/forgot_password.php" class="d-block mb-2">Forgot your password? Click here to reset.</a>
            <span class="text-muted">New here?</span> <a href="<?= APP_URL ?>/auth/register.php">Create an account</a>
          </div>

        </div>
      </div>

    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
