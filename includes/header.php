<?php
// ============================================================
// includes/header.php — Shared layout top (Bootstrap + Tabler)
//
// Expects: $page_title (string), optional $page_subtitle,
//          optional $hide_page_header (bool)
// ============================================================

declare(strict_types=1);

if (!isset($page_title)) {
    $page_title = APP_NAME;
}
$__user     = is_logged_in() ? current_user() : null;
$__unread   = $__user ? unread_count((int)$__user['id']) : 0;
$__flashes  = consume_flashes();
$__isAdmin  = $__user && $__user['role'] === 'admin';
$__isSec    = $__user && in_array($__user['role'], ['security', 'admin'], true);
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page_title) ?> — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;650;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.31.0/dist/tabler-icons.min.css" rel="stylesheet">
  <link href="<?= APP_URL ?>/assets/css/public.min.css?v=<?= e(APP_VERSION) ?>" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<nav class="navbar navbar-expand-lg navbar-light navbar-aru sticky-top">
  <div class="container">
    <a class="navbar-brand" href="<?= APP_URL ?>/index.php">
      <i class="ti ti-building-skyscraper me-1"></i><?= e(APP_NAME) ?>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/pages/browse.php"><i class="ti ti-search me-1"></i>Browse</a></li>
        <?php if ($__user): ?>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/pages/report_lost.php"><i class="ti ti-alert-circle me-1"></i>Report Lost</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/pages/report_found.php"><i class="ti ti-hand-grab me-1"></i>Report Found</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/pages/my_reports.php"><i class="ti ti-clipboard-list me-1"></i>My Reports</a></li>
          <?php if ($__isSec): ?>
            <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/security/dashboard.php"><i class="ti ti-shield me-1"></i>Security</a></li>
          <?php endif; ?>
          <?php if ($__isAdmin): ?>
            <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/admin/dashboard.php"><i class="ti ti-user-shield me-1"></i>Admin</a></li>
          <?php endif; ?>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav ms-auto align-items-lg-center">
        <?php if ($__user): ?>
          <li class="nav-item me-lg-2">
            <a class="nav-link" href="<?= APP_URL ?>/pages/profile.php"><i class="ti ti-user-circle fs-5"></i></a>
          </li>
          <li class="nav-item me-lg-2">
            <a class="nav-link position-relative" href="<?= APP_URL ?>/pages/notifications.php">
              <i class="ti ti-bell fs-5"></i>
              <?php if ($__unread > 0): ?>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger badge-count"><?= $__unread > 9 ? '9+' : $__unread ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/pages/profile.php"><i class="ti ti-user me-1"></i>Profile</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/auth/logout.php"><i class="ti ti-logout me-1"></i>Sign out</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/auth/login.php"><i class="ti ti-login me-1"></i>Login</a></li>
          <li class="nav-item"><a class="nav-link active" href="<?= APP_URL ?>/auth/register.php"><i class="ti ti-user-plus me-1"></i>Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<main class="container py-4" id="main-content">
  <?php foreach ($__flashes as $__type => $__msg): ?>
    <div class="alert alert-<?= in_array($__type, ['success','danger','warning','info'], true) ? $__type : 'info' ?> alert-dismissible fade show flash-alert" role="status" aria-live="polite">
      <?= e($__msg) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endforeach; ?>

  <?php if (empty($hide_page_header)): ?>
    <div class="mb-4">
      <h1 class="h3 fw-bold mb-1"><?= $page_title ?></h1>
      <?php if (!empty($page_subtitle)): ?>
        <p class="text-muted mb-0"><?= e($page_subtitle) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
