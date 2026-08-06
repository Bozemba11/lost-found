<?php
// ============================================================
// pages/dashboard.php - User dashboard
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$pdo = db();
$user = current_user();
$uid = (int)$user['id'];
$first_name = explode(' ', trim($user['full_name']))[0] ?: $user['full_name'];

// Stats
$cnt_lost  = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id=? AND type='lost'  AND status='open'");
$cnt_lost->execute([$uid]);  $active_lost  = (int)$cnt_lost->fetchColumn();
$cnt_found = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id=? AND type='found' AND status='open'");
$cnt_found->execute([$uid]); $active_found = (int)$cnt_found->fetchColumn();
$active_total = $active_lost + $active_found;

$unread = unread_count($uid);

$stats = get_item_stats();
$impact_total = (int)($stats['resolved'] ?? 0);

$semester_start = date('Y') . '-' . (date('n') <= 6 ? '01-01' : '07-01');
$sem = $pdo->prepare("SELECT COUNT(*) FROM items WHERE status='resolved' AND updated_at >= ?");
$sem->execute([$semester_start]); $reunited = (int)$sem->fetchColumn();

// My active listings
$my_active = $pdo->prepare("
  SELECT i.id, i.title, i.type, i.status, i.created_at, l.name AS loc_name
  FROM items i
  JOIN locations l ON l.id = i.location_id
  WHERE i.user_id = ? AND i.status='open'
  ORDER BY i.created_at DESC
  LIMIT 5
");
$my_active->execute([$uid]);
$my_active = $my_active->fetchAll();

// Recent activity (latest open item)
$recent = $pdo->query("
  SELECT i.id, i.title, i.type, i.image_path, i.created_at, l.name AS loc_name, c.name AS cat_name
  FROM items i
  JOIN locations l ON l.id = i.location_id
  JOIN categories c ON c.id = i.category_id
  WHERE i.status='open' AND i.is_hidden = 0
  ORDER BY i.created_at DESC
  LIMIT 1
")->fetch();

// Progress bar width for impact
$impact_pct = $impact_total > 0 ? min(90, 10 + $impact_total * 5) : 8;

$page_title    = 'Dashboard';
$page_subtitle = 'Track your reports and stay up to date.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row align-items-center mb-4">
  <div class="col-md-8">
    <h1 class="h3 mb-1">Welcome back, <?= e($first_name) ?>!</h1>
    <p class="text-muted mb-0">
      <?= $active_total ?> active listing<?= $active_total !== 1 ? 's' : '' ?> &bull;
      <?= $unread ?> new notification<?= $unread !== 1 ? 's' : '' ?>
    </p>
  </div>
  <div class="col-md-4 text-md-end text-muted small"><?= date('l, F j, Y') ?></div>
</div>

<form method="GET" action="<?= APP_URL ?>/pages/browse.php" class="mb-4">
  <div class="col-lg-5 col-md-7 p-0">
    <div class="input-group">
      <span class="input-group-text"><i class="ti ti-search"></i></span>
      <input type="text" name="q" class="form-control" placeholder="Search for lost or found items...">
    </div>
  </div>
</form>

<div class="row g-4">

  <!-- Quick Actions -->
  <div class="col-lg-5">
    <h5 class="fw-semibold mb-3">Quick Actions</h5>
    <div class="d-flex flex-column gap-3 h-100">
      <a href="<?= APP_URL ?>/pages/report_lost.php" class="card card-hover text-decoration-none text-body">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="icon-circle icon-circle--green"><i class="ti ti-magnifying-glass"></i></div>
          <div>
            <p class="fw-semibold mb-0">Report Lost Item</p>
            <p class="text-muted small mb-0">Lost something? Don't worry, we're here to help the community recover your belongings!</p>
          </div>
        </div>
      </a>
      <a href="<?= APP_URL ?>/pages/browse.php" class="card card-hover text-decoration-none text-body">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="icon-circle icon-circle--lime"><i class="ti ti-search"></i></div>
          <div>
            <p class="fw-semibold mb-0">Browse Found Items</p>
            <p class="text-muted small mb-0">Explore the central repository for your missing belongings and reunite with them.</p>
          </div>
        </div>
      </a>
    </div>
  </div>

  <!-- Community Impact -->
  <div class="col-lg-3">
    <div class="card impact-card text-white h-100 card-hover">
      <div class="card-body d-flex flex-column justify-content-between">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <p class="text-uppercase small opacity-75 mb-1">Community Impact</p>
            <p class="display-5 fw-bold mb-1"><?= number_format($reunited) ?></p>
            <p class="mb-0">Items reunited this semester</p>
          </div>
          <i class="ti ti-hands-clapping display-5 opacity-75"></i>
        </div>
        <div class="impact-card__bar mt-3 overflow-hidden">
          <div style="width: <?= $impact_pct ?>%"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Recent Activity -->
  <div class="col-lg-4">
    <div class="d-flex flex-column h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-semibold mb-0">Recent Activity</h5>
        <a href="<?= APP_URL ?>/pages/browse.php" class="text-success small">View all</a>
      </div>
      <?php if ($recent): ?>
        <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$recent['id'] ?>" class="card card-hover text-decoration-none text-body flex-grow-1">
          <div class="card-body d-flex flex-column">
            <div class="d-flex gap-3">
              <?php if (!empty($recent['image_path'])): ?>
                <img src="<?= image_src('items', $recent['image_path'], 'thumb') ?>" alt="<?= e($recent['title']) ?>" class="rounded-3" style="width:80px;height:80px;object-fit:cover" loading="lazy" decoding="async">
              <?php else: ?>
                <img src="<?= category_placeholder_image($recent['cat_name']) ?>" alt="<?= e($recent['title']) ?>" class="rounded-3" style="width:80px;height:80px;object-fit:cover"
                  onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                <div class="d-none align-items-center justify-content-center bg-light text-muted rounded-3" style="width:80px;height:80px"><i class="ti ti-photo"></i></div>
              <?php endif; ?>
              <div class="flex-grow-1">
                <span class="badge bg-success-subtle text-success text-uppercase mb-2"><?= e($recent['type']) ?></span>
                <p class="fw-semibold mb-1"><?= e($recent['title']) ?></p>
                <p class="text-muted small mb-0"><?= e($recent['loc_name']) ?> &bull; <?= time_ago($recent['created_at']) ?></p>
                <p class="btn btn-primary w-100 mt-3 py-2 small fw-semibold mb-0">View Details</p>
              </div>
            </div>
          </div>
        </a>
      <?php else: ?>
        <div class="card flex-grow-1">
          <div class="card-body text-center text-muted d-flex flex-column justify-content-center py-5">
            <i class="ti ti-inbox fs-1 d-block mb-2"></i>
            <p class="mb-0">No recent activity</p>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>


<!-- My Active Listings -->
<div class="mt-5">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-semibold mb-0">My Active Listings</h5>
    <a href="<?= APP_URL ?>/pages/my_reports.php" class="text-success small">View all</a>
  </div>

  <?php if (!empty($my_active)): ?>
  <div class="row g-4">
    <?php foreach ($my_active as $row): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card h-100 card-hover overflow-hidden">
          <?php if ($row['type'] === 'lost'): ?>
            <div class="report-topbar report-topbar--lost"></div>
          <?php else: ?>
            <div class="report-topbar report-topbar--found"></div>
          <?php endif; ?>
          <div class="card-body">
            <div class="d-flex align-items-center gap-2 mb-3">
              <span class="badge <?= $row['type'] === 'lost' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' ?>"><?= e(ucfirst($row['type'])) ?></span>
              <span class="badge bg-primary-subtle text-primary"><?= e(ucfirst($row['status'])) ?></span>
            </div>
            <p class="fw-semibold text-truncate mb-1"><?= e($row['title']) ?></p>
            <p class="text-muted small mb-1"><i class="ti ti-map-pin me-1"></i><?= e($row['loc_name']) ?></p>
            <p class="text-muted small mb-3"><?= fmt_date($row['created_at']) ?></p>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$row['id'] ?>" class="btn btn-outline-secondary w-100">View Details</a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="card">
    <div class="card-body text-center text-muted py-5">No active items yet.</div>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

