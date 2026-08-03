<?php
// ============================================================
// auth/forgot_password.php
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

if (is_logged_in()) { header("Location: " . APP_URL); exit; }

// NOTE: password_resets is defined in database/schema.sql (and, for
// pre-existing databases, applied via database/migrate.php migration
// 003_create_password_resets.sql). It is no longer created at runtime.

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $email = sanitize($_POST['email'] ?? '');
    $stmt  = db()->prepare("SELECT * FROM users WHERE email=? AND is_active=1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user) {
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        db()->prepare("DELETE FROM password_resets WHERE email=?")->execute([$email]);
        db()->prepare("INSERT INTO password_resets (email,token,expires_at) VALUES (?,?,?)")
            ->execute([$email,$token,$expires]);
        $link = APP_URL . "/auth/reset_password.php?token=$token";
        send_email($email, $user['full_name'], 'Reset your Lost and Found password',
            "<p>Hello {$user['full_name']},</p>
             <p>Click the button below to reset your password. This link expires in 1 hour.</p>
             <a href='$link' class='btn'>Reset Password</a>
             <p>If you did not request this, ignore this email.</p>"
        );
    }
    // Always show the same message — don't leak whether email exists
    set_flash('success', 'If that email is registered, a reset link has been sent.');
    header("Location: " . APP_URL . "/auth/forgot_password.php"); exit;
}

$page_title = 'Forgot Password';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="card shadow">
      <div class="card-body p-4">
        <div class="text-center">
          <img src="<?= APP_URL ?>/assets/images/aru-logo.jpg" alt="Ardhi University Logo" class="auth-card-logo">
        </div>
        <h5 class="mb-3 text-center"><i class="ti ti-lock-open me-1"></i>Forgot Password</h5>
        <form method="POST" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <div class="mb-3">
            <label for="forgotEmail" class="form-label">Your University Email</label>
            <input type="email" name="email" id="forgotEmail" class="form-control" required autofocus>
            <div class="invalid-feedback">Please enter your university email.</div>
          </div>
          <button class="btn btn-primary w-100">Send Reset Link</button>
        </form>
        <p class="text-center mt-3 mb-0 small"><a href="<?= APP_URL ?>/auth/login.php">Back to Login</a></p>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
