<?php
// ============================================================
// includes/admin_header.php — Admin panel sidebar + topbar
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = current_user();
$unread = unread_count($user['id']);
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script>
    (function() {
      var theme = localStorage.getItem('adminTheme');
      if (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        theme = 'dark';
      }
      if (theme) {
        document.documentElement.setAttribute('data-bs-theme', theme);
        if (theme === 'light') document.documentElement.classList.add('light');
        else document.documentElement.classList.remove('light');
      }
    })();
  </script>
  <title><?= e($page_title ?? 'Admin') ?> | Lost and Found</title>
  <link href="<?= APP_URL ?>/assets/vendor/bootstrap/5.3.2/bootstrap.min.css" rel="stylesheet">
  <link href="<?= APP_URL ?>/assets/vendor/tabler/tabler-icons.min.css" rel="stylesheet">
  <link href="<?= APP_URL ?>/assets/vendor/chart/4.4.0/chart.min.css" rel="stylesheet">
  <link href="<?= APP_URL ?>/assets/css/style.min.css?v=<?= e(APP_VERSION) ?>" rel="stylesheet">
  <link href="<?= APP_URL ?>/assets/css/admin.min.css?v=<?= e(APP_VERSION) ?>" rel="stylesheet">
</head>
<body class="admin-body">

<div class="admin-wrapper">
  <!-- Sidebar -->
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-header">
      <a href="<?= APP_URL ?>/admin/dashboard.php" class="sidebar-brand">
        <img src="<?= APP_URL ?>/assets/images/aru-logo.jpg" alt="Ardhi University Logo" class="aru-logo-sidebar me-2">
        <span class="sidebar-brand-text">
          <span class="sidebar-brand-name"><?= e(APP_NAME) ?></span>
          <span class="sidebar-brand-tagline">Admin</span>
        </span>
      </a>
      <button class="sidebar-toggle d-md-none" id="sidebarToggle" aria-label="Toggle sidebar">
        <i class="ti ti-x"></i>
      </button>
    </div>
    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/admin/dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
        <i class="ti ti-layout-dashboard"></i><span>Dashboard</span>
      </a>
      <a href="<?= APP_URL ?>/admin/users.php" class="nav-item <?= $current_page === 'users.php' ? 'active' : '' ?>">
        <i class="ti ti-users"></i><span>Users</span>
      </a>
      <a href="<?= APP_URL ?>/admin/categories.php" class="nav-item <?= $current_page === 'categories.php' ? 'active' : '' ?>">
        <i class="ti ti-tags"></i><span>Categories</span>
      </a>
      <a href="<?= APP_URL ?>/admin/locations.php" class="nav-item <?= $current_page === 'locations.php' ? 'active' : '' ?>">
        <i class="ti ti-map-pin"></i><span>Locations</span>
      </a>
      <a href="<?= APP_URL ?>/admin/claims.php" class="nav-item <?= $current_page === 'claims.php' ? 'active' : '' ?>">
        <i class="ti ti-file-text"></i><span>Claim History</span>
      </a>
      <a href="<?= APP_URL ?>/admin/return.php" class="nav-item <?= $current_page === 'return.php' ? 'active' : '' ?>">
        <i class="ti ti-circle-check"></i><span>Returns</span>
      </a>
      <a href="<?= APP_URL ?>/admin/matches.php" class="nav-item <?= $current_page === 'matches.php' ? 'active' : '' ?>">
        <i class="ti ti-git-merge"></i><span>Matches</span>
      </a>
      <a href="<?= APP_URL ?>/admin/moderation.php" class="nav-item <?= $current_page === 'moderation.php' ? 'active' : '' ?>">
        <i class="ti ti-eye-off"></i><span>Moderation</span>
      </a>
      <a href="<?= APP_URL ?>/admin/audit_log.php" class="nav-item <?= $current_page === 'audit_log.php' ? 'active' : '' ?>">
        <i class="ti ti-history"></i><span>Audit Log</span>
      </a>
      <a href="<?= APP_URL ?>/admin/settings.php" class="nav-item <?= $current_page === 'settings.php' ? 'active' : '' ?>">
        <i class="ti ti-adjustments"></i><span>Settings</span>
      </a>
      <a href="<?= APP_URL ?>/admin/health.php" class="nav-item <?= $current_page === 'health.php' ? 'active' : '' ?>">
        <i class="ti ti-heartbeat"></i><span>System Health</span>
      </a>
      <a href="<?= APP_URL ?>/admin/backup.php" class="nav-item <?= $current_page === 'backup.php' ? 'active' : '' ?>">
        <i class="ti ti-database-export"></i><span>Backup &amp; Restore</span>
      </a>
      <?php if (is_dev_env()): ?>
      <a href="<?= APP_URL ?>/dev/mailbox.php" class="nav-item">
        <i class="ti ti-mailbox"></i><span>Dev Mailbox</span>
      </a>
      <?php endif; ?>
      <a href="<?= APP_URL ?>/pages/browse.php" class="nav-item" target="_blank">
        <i class="ti ti-eye"></i><span>Browse Items</span>
      </a>
      <a href="<?= APP_URL ?>/admin/export.php?type=claims" class="nav-item">
        <i class="ti ti-file-export"></i><span>Export Claims</span>
      </a>
      <a href="<?= APP_URL ?>/admin/export.php?type=open" class="nav-item">
        <i class="ti ti-table-export"></i><span>Export Items</span>
      </a>
      <div class="sidebar-divider"></div>
      <a href="<?= APP_URL ?>" class="nav-item">
        <i class="ti ti-external-link"></i><span>Public Site</span>
      </a>
    </nav>
    <div class="sidebar-footer">
      <a href="<?= APP_URL ?>/auth/logout.php" class="nav-item">
        <i class="ti ti-logout"></i><span>Sign Out</span>
      </a>
    </div>
  </aside>

  <!-- Main content area -->
  <div class="admin-main">
    <!-- Topbar -->
    <header class="admin-topbar">
      <div class="d-flex align-items-center gap-3">
        <button class="sidebar-toggle d-md-none" id="topbarToggle" aria-label="Open sidebar">
          <i class="ti ti-menu-2"></i>
        </button>
        <div class="topbar-search">
          <i class="ti ti-search"></i>
          <input type="text" placeholder="Search items, users…" id="globalSearch" onkeydown="if(event.key==='Enter'){const v=this.value.trim();if(v)window.location.href='<?= APP_URL ?>/pages/browse.php?q='+encodeURIComponent(v)}">
        </div>
      </div>
      <div class="topbar-actions align-items-center">
        <button id="themeToggle" type="button" class="topbar-icon" aria-label="Toggle dark mode">
          <i id="themeToggleIcon" class="ti ti-moon"></i>
        </button>
        <a href="<?= APP_URL ?>/pages/notifications.php" class="topbar-icon position-relative" aria-label="Notifications">
          <i class="ti ti-bell"></i>
          <?php if ($unread > 0): ?>
          <span class="notif-badge"><?= $unread ?></span>
          <?php endif; ?>
        </a>
        <div class="topbar-user dropdown">
          <a href="#" data-bs-toggle="dropdown" class="d-flex align-items-center gap-2 text-decoration-none topbar-user-toggle">
            <div class="topbar-avatar"><?= strtoupper(substr($user['full_name'], 0, 1)) ?></div>
            <span class="d-none d-lg-inline topbar-user-name"><?= e($user['full_name']) ?></span>
            <i class="ti ti-chevron-down topbar-user-caret"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end topbar-dropdown-menu">
            <li><span class="dropdown-item-text text-muted small"><?= e(ucfirst($user['role'])) ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/pages/profile.php"><i class="ti ti-user me-1"></i>My Profile</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/pages/notification_settings.php"><i class="ti ti-bell me-1"></i>Notification Settings</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/auth/logout.php"><i class="ti ti-logout me-1"></i>Sign Out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <!-- Page content -->
    <main class="admin-content">
    <?= flash_html() ?>
