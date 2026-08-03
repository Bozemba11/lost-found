<?php
// ============================================================
// auth/reset_password.php
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

$token  = sanitize($_GET['token'] ?? '');
$errors = [];
$general_errors = [];
$valid  = false;
$row    = null;

if ($token) {
    $stmt = db()->prepare("SELECT * FROM password_resets WHERE token=? AND expires_at > NOW()");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if ($row) $valid = true;
}

if (!$valid) {
    set_flash('error','This reset link is invalid or has expired. Please request a new one.');
    header("Location: " . APP_URL . "/auth/forgot_password.php"); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $pass  = $_POST['password']  ?? '';
    $pass2 = $_POST['password2'] ?? '';
    if (strlen($pass) < 8)  $errors['password'] = "Password must be at least 8 characters.";
    if ($pass !== $pass2)   $errors['password2'] = "Passwords do not match.";

    if (empty($errors)) {
        db()->prepare("UPDATE users SET password=? WHERE email=?")
            ->execute([hash_password($pass), $row['email']]);
        db()->prepare("DELETE FROM password_resets WHERE token=?")->execute([$token]);
        set_flash('success','Password reset successfully. Please log in.');
        header("Location: " . APP_URL . "/auth/login.php"); exit;
    }
}

$page_title = 'Reset Password';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="card shadow">
      <div class="card-body p-4">
        <div class="text-center">
          <img src="<?= APP_URL ?>/assets/images/aru-logo.jpg" alt="Ardhi University Logo" class="auth-card-logo">
        </div>
        <h5 class="mb-3 text-center"><i class="ti ti-lock me-1"></i>Reset Password</h5>
        <?php if (!empty($general_errors)): foreach ($general_errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; endif; ?>
        <form method="POST" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <div class="mb-3">
            <label for="resetPass" class="form-label">New Password</label>
            <input type="password" name="password" id="resetPass" class="form-control <?= field_error('password', $errors) ?>" required minlength="8" autofocus>
            <div class="invalid-feedback"><?= field_error_text('password', $errors) ?: 'Password must be at least 8 characters.' ?></div>
          </div>
          <div class="mb-3">
            <label for="resetPass2" class="form-label">Confirm New Password</label>
            <input type="password" name="password2" id="resetPass2" class="form-control <?= field_error('password2', $errors) ?>" required>
            <div class="invalid-feedback"><?= field_error_text('password2', $errors) ?: 'Please confirm your password.' ?></div>
          </div>
          <button class="btn btn-primary w-100">Set New Password</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
