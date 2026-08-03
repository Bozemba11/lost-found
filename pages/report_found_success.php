<?php
// ============================================================
// pages/report_found_success.php — Report Success (shared)
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$is_lost = ($_GET['type'] ?? '') === 'lost';

// If someone navigates here directly, redirect to appropriate form
if ($is_lost) {
    if (empty($_SESSION['report_success'])) {
        header("Location: " . APP_URL . "/pages/report_lost.php");
        exit;
    }
    unset($_SESSION['report_success']);
} else {
    if (empty($_SESSION['report_found_success'])) {
        header("Location: " . APP_URL . "/pages/report_found.php");
        exit;
    }
    unset($_SESSION['report_found_success']);
}

$page_title    = 'Report Submitted';
$hide_page_header = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="success-page">
  <div class="success-page__icon">
    <i class="ti ti-check"></i>
  </div>
  <h1 class="success-page__title">
    <?= $is_lost ? 'Your lost item report has been submitted successfully!' : 'Your found item report has been published successfully!' ?>
  </h1>
  <p class="success-page__subtitle">
    <?= $is_lost ? "We'll notify you as soon as a matching item is found." : "We'll notify you when someone claims this item." ?>
  </p>
  <div class="success-page__actions">
    <a href="<?= APP_URL ?>/pages/my_reports.php" class="btn btn-submit--found btn-lg">
      <i class="ti ti-file-text me-1"></i>View My Reports
    </a>
    <a href="<?= APP_URL ?>/pages/dashboard.php" class="btn btn-prev">
      <i class="ti ti-layout-dashboard me-1"></i>Go to Dashboard
    </a>
    <a href="<?= APP_URL ?>/index.php" class="btn btn-prev">
      <i class="ti ti-home me-1"></i>Back to Home
    </a>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
