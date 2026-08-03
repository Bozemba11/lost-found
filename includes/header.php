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
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.31.0/dist/tabler-icons.min.css" rel="stylesheet">
  <style>
    :root { --aru-blue:#1e3a8a; --aru-green:#16a34a; }
    body { background:#f4f6f8; font-family:'Segoe UI',system-ui,-apple-system,sans-serif; }
    .auth-card-logo { display:block; width:64px; height:64px; margin:0 auto 1rem; border-radius:14px; object-fit:cover; }
    .navbar-aru { background:var(--aru-blue); }
    .navbar-aru .navbar-brand { font-weight:700; letter-spacing:.2px; }
    .navbar-aru .nav-link { color:#cbd5e1; }
    .navbar-aru .nav-link:hover { color:#fff; }
    .navbar-aru .nav-link.active { color:#fff; font-weight:600; }
    .badge-count { font-size:.62rem; }

    /* ── stats summary ── */
    .stats-summary { background:#fff; border-radius:14px; box-shadow:0 1px 3px rgba(0,0,0,.08); padding:1rem 1.25rem; }
    .stats-summary__head { display:flex; align-items:baseline; gap:.75rem; margin-bottom:.75rem; }
    .stats-summary__title { font-size:1.05rem; font-weight:700; margin:0; }
    .stats-summary__hint { color:#6c757d; font-size:.8rem; }
    .stats-summary__grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:.75rem; }
    .stats-summary__card { border:1px solid #e9ecef; border-radius:12px; padding:.9rem 1rem; }
    .stats-summary__card-head { display:flex; align-items:center; gap:.5rem; color:#495057; font-size:.82rem; }
    .stats-summary__icon { font-size:1.05rem; }
    .stats-summary__value { font-size:1.7rem; font-weight:800; margin-top:.15rem; }
    .stats-summary__card--lost  .stats-summary__icon { color:#dc3545; }
    .stats-summary__card--found .stats-summary__icon { color:#198754; }
    .stats-summary__card--resolve .stats-summary__icon { color:#0d6efd; }

    /* ── item cards ── */
    .item-card { border:0; border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.09); transition:transform .15s ease, box-shadow .15s ease; }
    .item-card:hover { transform:translateY(-3px); box-shadow:0 10px 22px rgba(0,0,0,.12); }
    .item-card-image { position:relative; height:150px; background:#eef2f7; display:flex; align-items:center; justify-content:center; overflow:hidden; }
    .item-card-image img { width:100%; height:100%; object-fit:cover; }
    .item-card-placeholder img { width:64px; height:64px; opacity:.75; }
    .item-card-badge { position:absolute; top:.6rem; left:.6rem; background:rgba(17,24,39,.75); color:#fff; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.4px; padding:.22rem .6rem; border-radius:999px; }
    .type-stripe { position:absolute; bottom:0; left:0; right:0; height:4px; }
    .item-card--lost .type-stripe { background:#dc3545; }
    .item-card--found .type-stripe { background:#198754; }
    .item-card-body { padding:1rem 1rem .5rem; }
    .item-card-title { font-weight:600; margin-bottom:.35rem; }
    .item-card-title mark { background:#fef08a; padding:0 2px; border-radius:3px; }
    .item-card-location, .item-card-time { color:#6c757d; font-size:.82rem; }
    .item-card-desc { color:#6c757d; font-size:.78rem; margin-bottom:.5rem; }
    .item-card-desc mark { background:#fef08a; padding:0 2px; border-radius:3px; }
    .item-card-location i, .item-card-time i { margin-right:.3rem; }
    .item-card-footer { padding:.4rem 1rem 1rem; }

    /* ── chips ── */
    .chip { display:inline-flex; align-items:center; gap:.3rem; font-size:.75rem; font-weight:600; padding:.28rem .7rem; border-radius:999px; background:#f1f3f5; color:#495057; }
    .chip--lost { background:#fde8e8; color:#b02a37; }
    .chip--found { background:#dff5e8; color:#146c43; }
    .chip--success { background:#dff5e8; color:#146c43; }
    .chip--warning { background:#fff3cd; color:#856404; }
    .chip--info { background:#d1ecf1; color:#0c5460; }
    .chip--secondary { background:#e9ecef; color:#495057; }

    /* ── success page ── */
    .success-page { text-align:center; padding:3rem 1rem 2rem; max-width:560px; margin:0 auto; }
    .success-page__icon { width:84px; height:84px; margin:0 auto 1.25rem; border-radius:50%; background:#dff5e8; color:#198754; font-size:2.4rem; display:flex; align-items:center; justify-content:center; }
    .success-page__title { font-weight:800; font-size:1.45rem; }
    .success-page__subtitle { color:#6c757d; margin:.5rem 0 1.5rem; }
    .success-page__actions { display:flex; gap:.6rem; justify-content:center; flex-wrap:wrap; }

    /* ── buttons ── */
    .btn-lost { background:#dc3545; border-color:#dc3545; color:#fff; }
    .btn-lost:hover { background:#bb2d3b; color:#fff; }
    .btn-found { background:#198754; border-color:#198754; color:#fff; }
    .btn-found:hover { background:#146c43; color:#fff; }
    .btn-prev { background:#fff; border:1px solid #dee2e6; color:#495057; }
    .btn-prev:hover { background:#f8f9fa; color:#212529; }
    .btn-submit--found { background:#198754; color:#fff; }
    .btn-submit--found:hover { background:#146c43; color:#fff; }

    /* ── stat cards (security/admin) ── */
    .card-stat { border-top:3px solid transparent; }
    .card-stat.border-success { border-top-color:#198754; }
    .card-stat.border-danger  { border-top-color:#dc3545; }
    .card-stat.border-primary { border-top-color:#0d6efd; }

    /* ── card radios (edit page) ── */
    .card-radio-group { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:.8rem; }
    .card-radio { position:relative; cursor:pointer; }
    .card-radio input { position:absolute; opacity:0; pointer-events:none; }
    .card-radio__icon { position:relative; display:block; height:92px; border-radius:12px; overflow:hidden; margin-bottom:.4rem; }
    .card-radio__icon img { width:100%; height:100%; object-fit:cover; }
    .card-radio__icon i { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:1.6rem; color:#fff; background:rgba(30,58,138,.45); }
    .card-radio__check { position:absolute; top:.4rem; right:.4rem; width:22px; height:22px; border-radius:50%; background:#fff; color:#16a34a; display:none; align-items:center; justify-content:center; font-size:.9rem; box-shadow:0 1px 3px rgba(0,0,0,.25); }
    .card-radio__label { display:block; font-weight:600; font-size:.88rem; }
    .card-radio__desc { display:block; color:#6c757d; font-size:.75rem; }
    .card-radio--tone { display:block; border:2px solid transparent; border-radius:14px; padding:.5rem; transition:border-color .15s; }
    .card-radio--tone:hover { border-color:#d1d5db; }
    .card-radio--tone input:checked ~ .card-radio__check { display:flex; }
    .card-radio--tone input:checked { border-color:#16a34a; }
    .card-radio--contact { display:block; border:2px solid #e5e7eb; border-radius:14px; padding:.9rem; transition:border-color .15s, background .15s; }
    .card-radio--contact:hover { border-color:#d1d5db; background:#f9fafb; }
    .card-radio--contact input:checked { border-color:#16a34a; background:#f0fdf4; }
    .card-radio--contact input:checked ~ .card-radio__label { color:#15803d; }
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-aru shadow-sm">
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
            <a class="nav-link position-relative" href="<?= APP_URL ?>/pages/notifications.php">
              <i class="ti ti-bell fs-5"></i>
              <?php if ($__unread > 0): ?>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger badge-count"><?= $__unread > 9 ? '9+' : $__unread ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/auth/logout.php"><i class="ti ti-logout me-1"></i>Sign out</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/auth/login.php"><i class="ti ti-login me-1"></i>Login</a></li>
          <li class="nav-item"><a class="nav-link active" href="<?= APP_URL ?>/auth/register.php"><i class="ti ti-user-plus me-1"></i>Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<main class="container py-4">
  <?php foreach ($__flashes as $__type => $__msg): ?>
    <div class="alert alert-<?= in_array($__type, ['success','danger','warning','info'], true) ? $__type : 'info' ?> alert-dismissible fade show flash-alert" role="alert">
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
