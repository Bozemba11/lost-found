<?php
// ============================================================
// pages/browse.php — Search & browse all items
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$pdo        = db();
$categories = get_categories();
$locations  = get_locations();

$q      = sanitize($_GET['q']       ?? '');
$type   = in_array($_GET['type'] ?? '', ['lost','found']) ? $_GET['type'] : '';
$cat    = (int)($_GET['cat']      ?? 0);
$loc    = (int)($_GET['loc']      ?? 0);
$status = in_array($_GET['status'] ?? '', ['all','open','claimed','resolved','archived']) ? $_GET['status'] : 'open';
$sort   = ($_GET['sort'] ?? '') === 'oldest' ? 'ASC' : 'DESC';
$page_num = max(1, (int)($_GET['page'] ?? 1));

// Build query
$where  = [];
$params = [];

if ($status !== 'all') {
    $where[] = "i.status = ?";
    $params[] = $status;
}
if ($q)   { $where[] = "i.title LIKE ?"; $params[] = "%$q%"; }
if ($type){ $where[] = "i.type = ?"; $params[] = $type; }
if ($cat) { $where[] = "i.category_id = ?"; $params[] = $cat; }
if ($loc) { $where[] = "i.location_id = ?"; $params[] = $loc; }

$where_sql = implode(' AND ', $where);
if ($where_sql === '') {
    $where_sql = '1';
}

// Total count
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM items i JOIN locations l ON l.id=i.location_id WHERE $where_sql");
$cnt_stmt->execute($params);
$total = (int)$cnt_stmt->fetchColumn();

$pg   = paginate($total, $page_num);
$items_stmt = $pdo->prepare("
    SELECT i.*, c.name AS cat_name, c.icon AS cat_icon, l.name AS loc_name, u.full_name AS reporter
    FROM items i
    JOIN categories c ON c.id = i.category_id
    JOIN locations  l ON l.id = i.location_id
    JOIN users      u ON u.id = i.user_id
    WHERE $where_sql
    ORDER BY i.created_at $sort
    LIMIT {$pg['per_page']} OFFSET {$pg['offset']}
");
$items_stmt->execute($params);
$items = $items_stmt->fetchAll();

$page_title    = 'Search Reports';
$page_subtitle = 'Browse open lost and found reports filed on campus.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row">
  <!-- Filters sidebar -->
  <div class="col-md-3">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white fw-semibold">Filters</div>
      <div class="card-body p-3">
        <form method="GET" novalidate>
          <div class="mb-3">
            <label class="form-label small">Title</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Search by title…">
          </div>
          <div class="mb-3">
            <label class="form-label small">Type</label>
            <select name="type" class="form-select form-select-sm">
              <option value="">All</option>
              <option value="lost"  <?= $type==='lost' ?'selected':''?>>Lost</option>
              <option value="found" <?= $type==='found'?'selected':''?>>Found</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small">Status</label>
            <select name="status" class="form-select form-select-sm">
              <option value="all"    <?= $status==='all'?'selected':'' ?>>All</option>
              <option value="open"   <?= $status==='open'?'selected':'' ?>>Open</option>
              <option value="claimed"<?= $status==='claimed'?'selected':'' ?>>Claimed</option>
              <option value="resolved"<?= $status==='resolved'?'selected':'' ?>>Resolved</option>
              <option value="archived"<?= $status==='archived'?'selected':'' ?>>Archived</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small">Category</label>
            <select name="cat" class="form-select form-select-sm">
              <option value="">All</option>
              <?php foreach ($categories as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $cat===$c['id']?'selected':''?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small">Location</label>
            <select name="loc" class="form-select form-select-sm">
              <option value="">All</option>
              <?php foreach ($locations as $l): ?>
              <option value="<?= $l['id'] ?>" <?= $loc===$l['id']?'selected':''?>><?= e($l['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small">Sort By</label>
            <select name="sort" class="form-select form-select-sm">
              <option value="newest" <?= $sort==='DESC'?'selected':''?>>Newest First</option>
              <option value="oldest" <?= $sort==='ASC' ?'selected':''?>>Oldest First</option>
            </select>
          </div>
          <button class="btn btn-primary btn-sm w-100">Apply Filters</button>
          <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-outline-secondary btn-sm w-100 mt-2">Reset</a>
        </form>
      </div>
    </div>
  </div>

  <!-- Results -->
  <div class="col-md-9">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <span class="text-muted"><?= $total ?> item<?= $total!=1?'s':'' ?> found</span>
    </div>

    <?php if (empty($items)): ?>
      <div class="text-center py-5 text-muted">
        <i class="ti ti-mood-empty" style="font-size:48px"></i>
        <p class="mt-2">No items match your search.</p>
        <?php if (is_logged_in()): ?>
        <a href="<?= APP_URL ?>/pages/report.php" class="btn btn-primary btn-sm">Report an Item</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div class="row g-3">
      <?php foreach ($items as $item): ?>
      <?php
        // Highlight keyword in title
        $hi_title = $q
          ? preg_replace('/(' . preg_quote(e($q), '/') . ')/i', '<mark>$1</mark>', e($item['title']))
          : e($item['title']);
      ?>
      <div class="col-md-4 col-sm-6">
        <div class="card h-100 shadow-sm">
          <?php if ($item['image_path']): ?>
            <img src="<?= APP_URL ?>/uploads/items/<?= e($item['image_path']) ?>"
                 class="card-img-top" style="height:140px;object-fit:cover" alt="">
          <?php else: ?>
            <div class="bg-light d-flex align-items-center justify-content-center" style="height:140px">
              <i class="<?= e($item['cat_icon']) ?>" style="font-size:36px;color:#aaa"></i>
            </div>
          <?php endif; ?>
          <div class="card-body pb-1">
            <h6 class="card-title mb-1"><?= $hi_title ?></h6>
            <p class="text-muted small mb-1"><i class="ti ti-map-pin me-1"></i><?= e($item['loc_name']) ?></p>
            <p class="text-muted small mb-2"><i class="ti ti-calendar me-1"></i><?= fmt_date($item['date_occurred']) ?></p>
            <span class="badge bg-<?= item_type_color($item['type']) ?>"><?= ucfirst($item['type']) ?></span>
            <span class="badge bg-secondary ms-1"><?= e($item['cat_name']) ?></span>
          </div>
          <div class="card-footer bg-transparent">
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-primary w-100">View Details</a>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($pg['total_pages'] > 1): ?>
    <nav class="mt-4">
      <ul class="pagination justify-content-center">
        <?php for ($p=1; $p<=$pg['total_pages']; $p++): ?>
          <li class="page-item <?= $p===$pg['page']?'active':'' ?>">
            <a class="page-link" href="?q=<?= urlencode($q) ?>&type=<?= e($type) ?>&status=<?= e($status) ?>&cat=<?= $cat ?>&loc=<?= $loc ?>&sort=<?= $sort==='ASC'?'oldest':'newest' ?>&page=<?= $p ?>"><?= $p ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
