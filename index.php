<?php
// ============================================================
// index.php - Public homepage
// ============================================================
require_once __DIR__ . '/includes/bootstrap.php';

$pdo   = db();
$stats = get_item_stats();
$user  = current_user();
$unread = $user ? unread_count((int)$user['id']) : 0;

// Recent open items for the preview strip
$recent_items = $pdo->query(
    "SELECT i.id, i.title, i.type, i.image_path, l.name AS loc_name
     FROM items i
     JOIN locations l ON l.id = i.location_id
     WHERE i.status='open'
     ORDER BY i.created_at DESC
     LIMIT 6"
)->fetchAll();

$first_name = $user ? (explode(' ', trim($user['full_name']))[0] ?: $user['full_name']) : '';

$page_title       = 'Home';
$page_subtitle    = APP_TAGLINE;
$hide_page_header = true;
require_once __DIR__ . '/includes/header.php';
?>
<!-- Hero -->
<section class="home-hero text-white rounded-4 mb-5 overflow-hidden">
  <div class="px-3 py-5 text-center position-relative" style="padding-top:4rem!important;padding-bottom:4rem!important">
    <span class="home-hero__eyebrow"><i class="ti ti-map-pin me-1"></i>Ardhi University - Campus Community</span>
    <h1 class="display-5 fw-bold mt-3 mb-0">Lost something? <span class="text-success fw-bold">Let's reunite it.</span></h1>
    <p class="text-white-50 mx-auto mt-3 mb-0" style="max-width:560px">Report lost or found items on campus and help the ARU community bring belongings home.</p>

    <form method="GET" action="<?= APP_URL ?>/pages/browse.php" class="mx-auto mt-4" style="max-width:560px">
      <div class="input-group shadow-lg">
        <span class="input-group-text bg-white border-0"><i class="ti ti-search text-muted"></i></span>
        <input type="text" name="q" class="form-control border-0" placeholder="Search for a phone, wallet, laptop, ID card...">
        <button type="submit" class="btn btn-success fw-semibold">Search</button>
      </div>
    </form>

    <div class="row g-3 mt-4 mx-auto" style="max-width:760px">
      <?php
        $statCards = [
            ['label' => 'Open Lost',        'value' => (int)$stats['lost_open'],       'icon' => 'ti-question-mark'],
            ['label' => 'Open Found',       'value' => (int)$stats['found_open'],      'icon' => 'ti-circle-check'],
            ['label' => 'Reunited',         'value' => (int)$stats['resolved'],        'icon' => 'ti-heart'],
            ['label' => 'Community',        'value' => (int)$stats['total_users'],     'icon' => 'ti-users'],
        ];
      ?>
      <?php foreach ($statCards as $sc): ?>
        <div class="col-6 col-md-3">
          <div class="home-stat">
            <i class="ti <?= $sc['icon'] ?>"></i>
            <p class="fs-3 fw-bold mb-0 mt-1"><?= number_format($sc['value']) ?></p>
            <span class="text-uppercase small text-white-50"><?= $sc['label'] ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Quick actions -->
<section class="py-4">
  <div class="row g-4">
    <div class="col-md-4">
      <a href="<?= APP_URL ?>/pages/report_lost.php" class="card card-hover h-100 text-decoration-none text-body">
        <div class="card-body p-4">
          <div class="icon-circle icon-circle--lost mb-3"><i class="ti ti-search"></i></div>
          <h5 class="fw-bold">Report a Lost Item</h5>
          <p class="text-muted small">Lost your phone, wallet or ID? File a report and we'll notify you the moment a match is found.</p>
          <span class="text-danger fw-semibold small">Get started <i class="ti ti-arrow-right ms-1"></i></span>
        </div>
      </a>
    </div>
    <div class="col-md-4">
      <a href="<?= APP_URL ?>/pages/report_found.php" class="card card-hover h-100 text-decoration-none text-body">
        <div class="card-body p-4">
          <div class="icon-circle icon-circle--found mb-3"><i class="ti ti-hand"></i></div>
          <h5 class="fw-bold">Report a Found Item</h5>
          <p class="text-muted small">Found something on campus? Publish it here so the owner can claim it - securely, with proof.</p>
          <span class="text-success fw-semibold small">Help someone <i class="ti ti-arrow-right ms-1"></i></span>
        </div>
      </a>
    </div>
    <div class="col-md-4">
      <a href="<?= APP_URL ?>/pages/browse.php" class="card card-hover h-100 text-decoration-none text-body">
        <div class="card-body p-4">
          <div class="icon-circle icon-circle--info mb-3"><i class="ti ti-box"></i></div>
          <h5 class="fw-bold">Browse the Repository</h5>
          <p class="text-muted small">Search all open lost &amp; found reports by keyword, category or campus location.</p>
          <span class="text-primary fw-semibold small">Explore <i class="ti ti-arrow-right ms-1"></i></span>
        </div>
      </a>
    </div>
  </div>
</section>

<!-- Recent items -->
<?php if (!empty($recent_items)): ?>
<section class="py-4">
  <div class="d-flex align-items-end justify-content-between mb-4">
    <h2 class="h4 fw-bold mb-0">Recently reported</h2>
    <a href="<?= APP_URL ?>/pages/browse.php" class="text-success small fw-medium">View all <i class="ti ti-arrow-right ms-1"></i></a>
  </div>
  <div class="row g-3">
    <?php foreach ($recent_items as $ri): ?>
      <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$ri['id'] ?>" class="card card-hover h-100 text-decoration-none text-body overflow-hidden">
          <div class="bg-light d-flex align-items-center justify-content-center overflow-hidden" style="height:120px">
            <?php if (!empty($ri['image_path'])): ?>
              <img src="<?= APP_URL ?>/uploads/items/<?= e($ri['image_path']) ?>" alt="<?= e($ri['title']) ?>" style="width:100%;height:100%;object-fit:cover">
            <?php else: ?>
              <i class="ti <?= $ri['type'] === 'lost' ? 'ti-question-mark text-danger' : 'ti-circle-check text-success' ?> fs-1"></i>
            <?php endif; ?>
          </div>
          <div class="card-body p-3">
            <p class="small fw-bold text-uppercase mb-1 <?= $ri['type'] === 'lost' ? 'text-danger' : 'text-success' ?>">
              <i class="ti <?= $ri['type'] === 'lost' ? 'ti-question-mark' : 'ti-circle-check' ?> me-1"></i><?= e($ri['type']) ?>
            </p>
            <p class="small fw-semibold text-truncate mb-1"><?= e($ri['title']) ?></p>
            <p class="small text-muted text-truncate mb-0"><i class="ti ti-map-pin me-1"></i><?= e($ri['loc_name']) ?></p>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>


<!-- How it works -->
<section class="py-5">
  <h2 class="h4 fw-bold text-center mb-4">How it works</h2>
  <div class="row g-4 text-center">
    <div class="col-md-4">
      <div class="icon-circle icon-circle--lost mx-auto"><span class="fw-bold fs-5">1</span></div>
      <h6 class="fw-bold mt-3">Report it</h6>
      <p class="small text-muted">File a lost or found report with a photo, location and description.</p>
    </div>
    <div class="col-md-4">
      <div class="icon-circle icon-circle--found mx-auto"><span class="fw-bold fs-5 text-white">2</span></div>
      <h6 class="fw-bold mt-3">Get matched</h6>
      <p class="small text-muted">Our system finds potential matches and notifies both sides instantly.</p>
    </div>
    <div class="col-md-4">
      <div class="icon-circle icon-circle--info mx-auto"><span class="fw-bold fs-5">3</span></div>
      <h6 class="fw-bold mt-3">Claim securely</h6>
      <p class="small text-muted">Owners prove ownership, an administrator approves, and the item is reunited.</p>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="py-4">
  <div class="card impact-card text-white">
    <div class="card-body text-center p-5">
      <h2 class="fw-bold"><?= $user ? 'Welcome back, ' . e($first_name) . '!' : 'Ready to help your community?' ?></h2>
      <p class="text-white-50 mt-2 mb-4" style="max-width:540px;margin-left:auto;margin-right:auto">
        <?= $user ? 'Head to your dashboard to manage your reports and notifications.' : 'Create your free account with your ARU email and start reporting today.' ?>
      </p>
      <div class="d-flex flex-wrap gap-3 justify-content-center">
        <?php if ($user): ?>
          <a href="<?= APP_URL ?>/pages/dashboard.php" class="btn btn-light fw-bold px-4 py-3"><i class="ti ti-layout-dashboard me-2"></i>Open Dashboard</a>
        <?php else: ?>
          <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-light fw-bold px-4 py-3"><i class="ti ti-user-plus me-2"></i>Create Free Account</a>
          <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-outline-light fw-bold px-4 py-3"><i class="ti ti-login me-2"></i>Login</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

