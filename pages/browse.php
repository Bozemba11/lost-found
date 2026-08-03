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
if ($q)   { 
    $where[] = "(i.title LIKE ? OR i.description LIKE ? OR c.name LIKE ? OR l.name LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($type){ $where[] = "i.type = ?"; $params[] = $type; }
if ($cat) { $where[] = "i.category_id = ?"; $params[] = $cat; }
if ($loc) { $where[] = "i.location_id = ?"; $params[] = $loc; }

$where_sql = implode(' AND ', $where);
if ($where_sql === '') {
    $where_sql = '1';
}

// Total count
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM items i JOIN locations l ON l.id=i.location_id JOIN categories c ON c.id=i.category_id WHERE $where_sql");
$cnt_stmt->execute($params);
$total = (int)$cnt_stmt->fetchColumn();

$pg   = paginate($total, $page_num);

// Build ORDER BY clause
$order_by = "i.created_at $sort";
if ($q) {
    // Add relevance scoring when searching
    $order_by = "(CASE 
        WHEN i.title LIKE ? THEN 3
        WHEN c.name LIKE ? THEN 2
        WHEN l.name LIKE ? THEN 2
        WHEN i.description LIKE ? THEN 1
        ELSE 0
    END) DESC, i.created_at $sort";
    array_unshift($params, "%$q%", "%$q%", "%$q%", "%$q%");
}

$items_stmt = $pdo->prepare("
    SELECT i.*, c.name AS cat_name, c.icon AS cat_icon, l.name AS loc_name, u.full_name AS reporter
    FROM items i
    JOIN categories c ON c.id = i.category_id
    JOIN locations  l ON l.id = i.location_id
    JOIN users      u ON u.id = i.user_id
    WHERE $where_sql
    ORDER BY $order_by
    LIMIT {$pg['per_page']} OFFSET {$pg['offset']}
");
$items_stmt->execute($params);
$items = $items_stmt->fetchAll();

$page_title    = 'Search Reports';
$page_subtitle = 'Search lost and found items on campus.';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row">
  <div class="col-12">
    <div class="mb-4">
      <form method="GET" class="d-flex gap-2">
        <div class="input-group">
          <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
          <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search by title, description, category, or location..." aria-label="Search">
          <button class="btn btn-primary" type="submit">Search</button>
          <?php if ($q): ?>
          <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-outline-secondary">Clear</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <span class="text-muted"><?= $total ?> item<?= $total!=1?'s':'' ?> found</span>
    </div>

    <?php if (empty($items)): ?>
      <div class="text-center py-5 text-muted">
        <i class="ti ti-mood-empty" style="font-size:48px"></i>
        <p class="mt-2">No items match your search.</p>
        <?php if (is_logged_in()): ?>
        <div class="d-flex gap-2 justify-content-center">
          <a href="<?= APP_URL ?>/pages/report_lost.php" class="btn btn-lost btn-sm"><i class="ti ti-search-off me-1"></i>Report Lost</a>
          <a href="<?= APP_URL ?>/pages/report_found.php" class="btn btn-found btn-sm"><i class="ti ti-hand-grab me-1"></i>Report Found</a>
        </div>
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

        // Card type class
        $item_type_class = $item['type'] === 'lost' ? 'item-card--lost' : 'item-card--found';
        $btn_outline     = $item['type'] === 'lost' ? 'btn-outline-danger' : 'btn-outline-success';
      ?>
      <div class="col-md-4 col-sm-6">
        <div class="card h-100 item-card <?= $item_type_class ?>">
          <div class="item-card-image">
            <?php if ($item['image_path']): ?>
              <img src="<?= APP_URL ?>/uploads/items/<?= e($item['image_path']) ?>" alt="<?= e($item['title']) ?>">
            <?php else: ?>
              <div class="item-card-placeholder">
                <img src="<?= category_placeholder_image($item['cat_name']) ?>" alt="<?= e($item['cat_name']) ?>" loading="lazy" onerror="this.style.display='none'">
              </div>
            <?php endif; ?>
            <div class="type-stripe"></div>
            <span class="item-card-badge"><?= ucfirst($item['type']) ?></span>
          </div>
          <div class="item-card-body">
            <h6 class="item-card-title"><?= $hi_title ?></h6>
            <p class="item-card-location mb-1"><i class="ti ti-map-pin"></i><?= e($item['loc_name']) ?></p>
            <p class="item-card-time mb-0"><i class="ti ti-calendar"></i><?= fmt_date($item['date_occurred']) ?></p>
          </div>
          <div class="item-card-footer d-flex gap-2 align-items-center">
            <span class="chip chip--<?= $item['type'] === 'lost' ? 'lost' : 'found' ?>"><?= e($item['cat_name']) ?></span>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm <?= $btn_outline ?> ms-auto">View</a>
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
            <a class="page-link" href="?q=<?= urlencode($q) ?>&page=<?= $p ?>"><?= $p ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
