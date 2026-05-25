<?php
// ============================================================
// includes/header.php — HTML <head> + navbar
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
$user  = current_user();
$notif = $user ? unread_count($user['id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= e(APP_TAGLINE) ?> — report lost items, submit found items, and search open reports at Ardhi University.">
  <title><?= !empty($page_title) ? e($page_title) . ' | ' : '' ?><?= e(APP_NAME) ?></title>
  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Tabler Icons -->
  <link href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.44.0/tabler-icons.min.css" rel="stylesheet">
  <!-- Custom -->
  <link href="<?= APP_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="aru-app-body">

<a class="skip-link" href="#main-content">Skip to main content</a>

<nav class="navbar navbar-expand-lg navbar-dark aru-navbar" role="navigation" aria-label="Main navigation">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-column flex-lg-row align-items-start align-items-lg-center gap-2">
      <a class="navbar-brand fw-bold d-flex align-items-center" href="<?= APP_URL ?>" aria-label="<?= e(APP_NAME) ?> home">
        <div class="aru-brand-icon" aria-hidden="true"><i class="ti ti-package"></i></div>
        <div>
          <div class="d-flex align-items-center gap-2">
            <span class="h6 mb-0"><?= e(APP_NAME) ?></span>
          </div>
          <div class="navbar-tagline text-white-75 small"><?= e(APP_TAGLINE) ?></div>
        </div>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
    </div>

    <!-- Nav Content -->
    <div class="collapse navbar-collapse" id="navMain">
      <!-- Primary Links -->
      <ul class="navbar-nav me-auto gap-lg-1">
        <li class="nav-item">
          <a class="nav-link <?= basename($_SERVER['SCRIPT_NAME']) === 'index.php' ? 'active' : '' ?>" href="<?= APP_URL ?>/index.php" aria-current="<?= basename($_SERVER['SCRIPT_NAME']) === 'index.php' ? 'page' : 'false' ?>">
            <i class="ti ti-home me-1"></i>Home
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= strpos($_SERVER['SCRIPT_NAME'], '/pages/browse.php') !== false ? 'active' : '' ?>" href="<?= APP_URL ?>/pages/browse.php" aria-current="<?= strpos($_SERVER['SCRIPT_NAME'], '/pages/browse.php') !== false ? 'page' : 'false' ?>">
            <i class="ti ti-list-search me-1"></i>Browse
          </a>
        </li>
        <?php if ($user): ?>
        <li class="nav-item">
          <a class="nav-link <?= strpos($_SERVER['SCRIPT_NAME'], '/pages/report.php') !== false ? 'active' : '' ?>" href="<?= APP_URL ?>/pages/report.php" aria-current="<?= strpos($_SERVER['SCRIPT_NAME'], '/pages/report.php') !== false ? 'page' : 'false' ?>">
            <i class="ti ti-file-plus me-1"></i>File Report
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= strpos($_SERVER['SCRIPT_NAME'], '/pages/my_reports.php') !== false ? 'active' : '' ?>" href="<?= APP_URL ?>/pages/my_reports.php" aria-current="<?= strpos($_SERVER['SCRIPT_NAME'], '/pages/my_reports.php') !== false ? 'page' : 'false' ?>">
            <i class="ti ti-file-text me-1"></i>My Reports
          </a>
        </li>
        <?php endif; ?>
      </ul>

      <!-- Secondary Links -->
      <ul class="navbar-nav ms-auto align-items-center gap-lg-1">
        <?php if ($user): ?>
          <!-- Notifications -->
          <li class="nav-item">
            <a class="nav-link position-relative" href="<?= APP_URL ?>/pages/notifications.php" aria-label="Notifications<?= $notif > 0 ? " ($notif unread)" : '' ?>" title="View notifications">
              <i class="ti ti-bell fs-5"></i>
              <?php if ($notif > 0): ?>
                <span class="notification-badge" aria-label="<?= $notif ?> unread notifications"><?= $notif ?></span>
              <?php endif; ?>
            </a>
          </li>

          <!-- User Dropdown -->
          <li class="nav-item dropdown">
            <a class="nav-link nav-user-profile dropdown-toggle" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" id="userDropdown" title="User menu">
              <i class="ti ti-user-circle fs-5 me-1" aria-hidden="true"></i>
              <span class="d-none d-md-inline"><?= e($user['full_name']) ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end aru-dropdown" aria-labelledby="userDropdown">
              <li>
                <span class="dropdown-header">
                  <small class="text-muted">Role: <?= e(ucfirst($user['role'])) ?></small>
                </span>
              </li>
              <li><hr class="dropdown-divider"></li>
              <?php if (in_array($user['role'], ['admin'])): ?>
              <li><a class="dropdown-item" href="<?= APP_URL ?>/admin/dashboard.php"><i class="ti ti-layout-dashboard me-2" aria-hidden="true"></i>Admin Panel</a></li>
              <?php endif; ?>
              <?php if ($user['role'] === 'security'): ?>
              <li><a class="dropdown-item" href="<?= APP_URL ?>/security/dashboard.php"><i class="ti ti-shield me-2" aria-hidden="true"></i>Security Panel</a></li>
              <?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="<?= APP_URL ?>/auth/logout.php"><i class="ti ti-logout me-2" aria-hidden="true"></i>Sign Out</a></li>
            </ul>
          </li>
        <?php else: ?>
          <!-- Auth Links -->
          <li class="nav-item">
            <a class="btn btn-outline-light btn-sm me-2" href="<?= APP_URL ?>/auth/login.php" role="button">
              <i class="ti ti-login me-1"></i>Login
            </a>
          </li>
          <li class="nav-item">
            <a class="btn btn-light btn-sm" href="<?= APP_URL ?>/auth/register.php" role="button">
              <i class="ti ti-user-plus me-1"></i>Register
            </a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<?php if (!empty($page_title) && empty($hide_page_header)): ?>
  <section class="aru-page-header py-4 border-bottom bg-white">
    <div class="container-fluid px-3 px-lg-4">
      <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div>
          <p class="aru-page-eyebrow mb-1"><?= e(APP_TAGLINE) ?></p>
          <h1 class="h3 mb-1 text-dark"><?= e($page_title) ?></h1>
          <p class="text-muted mb-0"><?= e($page_subtitle ?? 'Search, file, and track lost and found reports across campus.') ?></p>
        </div>
        <?php if ($user): ?>
          <div class="text-muted small">Signed in as <?= e($user['full_name']) ?></div>
        <?php endif; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<main class="container py-4" id="main-content">
<?= flash_html() ?>
