<?php
// ============================================================
// pages/browse.php — Search & browse all items
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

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
$date_from = sanitize($_GET['from'] ?? '');
$date_to   = sanitize($_GET['to'] ?? '');
$date_from = $date_from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) ? $date_from : '';
$date_to   = $date_to   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)   ? $date_to   : '';

// ── Save this search (notify-me) ─────────────────────────────
$search_saved = false;
$search_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    require_login();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_search') {
        $label = sanitize($_POST['label'] ?? '');
        save_search((int)current_user()['id'], $label, compact('q', 'type', 'cat', 'loc'));
        $search_saved = true;
    } elseif ($action === 'delete_search') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("DELETE FROM saved_searches WHERE id=? AND user_id=?")
            ->execute([$id, (int)current_user()['id']]);
        $search_saved = true;
    }
}

// Build query
$where  = [];
$params = [];

// Moderated (hidden) items never appear in public search.
$where[] = "i.is_hidden = 0";

if ($status !== 'all') {
    $where[] = "i.status = ?";
    $params[] = $status;
}
if ($q) {
    // Keyword search. Big change from the old 4-way %LIKE% full scan:
    //   – items.title/description  → FULLTEXT MATCH (boolean OR) via the
    //     ft_items_search index (falls back to LIKE if the index is absent).
    //   – categories/locations     → tiny lookup tables; resolve name hits
    //     to ids up-front and filter items by id instead of joining and
    //     scanning c.name/l.name per row.
    $ftAvailable = false;
    $q_ft = trim(preg_replace('/[+\-<>()~*"@]+/', ' ', (string)$q));
    if ($q_ft !== '') {
        $ftAvailable = items_fulltext_available();
    }
    $or = [];
    if ($ftAvailable) {
        $or[] = "MATCH(i.title, i.description) AGAINST(? IN BOOLEAN MODE)";
        $params[] = $q_ft;
    } elseif ($q_ft !== '') {
        $or[] = "(i.title LIKE ? OR i.description LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
    }

    $like = '%' . $q . '%';
    $catStmt = $pdo->prepare('SELECT id FROM categories WHERE name LIKE ?');
    $catStmt->execute([$like]);
    $catIds = array_map('intval', $catStmt->fetchAll(PDO::FETCH_COLUMN));
    $locStmt = $pdo->prepare('SELECT id FROM locations WHERE name LIKE ?');
    $locStmt->execute([$like]);
    $locIds = array_map('intval', $locStmt->fetchAll(PDO::FETCH_COLUMN));
    if ($catIds) {
        $or[] = 'i.category_id IN (' . implode(',', $catIds) . ')';
    }
    if ($locIds) {
        $or[] = 'i.location_id IN (' . implode(',', $locIds) . ')';
    }
    if (!$or) {
        $or[] = '1=0'; // nothing can match this query
    }
    $where[] = '(' . implode(' OR ', $or) . ')';
}
if ($type){ $where[] = "i.type = ?"; $params[] = $type; }
if ($cat) { $where[] = "i.category_id = ?"; $params[] = $cat; }
if ($loc) { $where[] = "i.location_id = ?"; $params[] = $loc; }
if ($date_from) { $where[] = "i.date_occurred >= ?"; $params[] = $date_from; }
if ($date_to)   { $where[] = "i.date_occurred <= ?"; $params[] = $date_to; }

$where_sql = implode(' AND ', $where);
if ($where_sql === '') {
    $where_sql = '1';
}

// Total count — only filters on items, so no joins are needed.
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM items i WHERE $where_sql");
$cnt_stmt->execute($params);
$total = (int)$cnt_stmt->fetchColumn();

$pg   = paginate($total, $page_num);

// Build ORDER BY clause
$order_by = "i.created_at $sort";
if ($q) {
    // Relevance: FULLTEXT score dominates; category/location name hits get
    // a fixed bonus (mirrors the old CASE weights). These params are
    // APPENDED after the WHERE params because ORDER BY comes last in the
    // statement text (the old array_unshift bound them out of order).
    $score_parts = [];
    if (!empty($catIds)) {
        $score_parts[] = 'CASE WHEN i.category_id IN (' . implode(',', $catIds) . ') THEN 2 ELSE 0 END';
    }
    if (!empty($locIds)) {
        $score_parts[] = 'CASE WHEN i.location_id IN (' . implode(',', $locIds) . ') THEN 2 ELSE 0 END';
    }
    if ($ftAvailable) {
        $score_parts[] = 'MATCH(i.title, i.description) AGAINST(? IN BOOLEAN MODE)';
        $params[] = $q_ft;
    }
    if ($score_parts) {
        $order_by = '(' . implode(' + ', $score_parts) . ') DESC, i.created_at ' . $sort;
    }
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
<?php if ($search_saved): ?>
  <div class="alert alert-success alert-dismissible fade show" role="status" aria-live="polite">
    <i class="ti ti-circle-check me-1"></i>Search saved. You'll be notified when new items match.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>
<div class="row">
  <div class="col-12">
    <div class="mb-4">
  <form method="GET" class="d-flex gap-2 flex-wrap">
    <div class="input-group flex-grow-1">
      <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
      <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search by title, description, category, or location..." aria-label="Search">
      <button class="btn btn-primary" type="submit">Search</button>
      <?php if ($q): ?>
      <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-outline-secondary">Clear</a>
      <?php endif; ?>
    </div>
  </form>
  <form method="GET" class="row g-2 mt-2 align-items-end">
    <div class="col-6 col-md-3">
      <label for="browseFrom" class="form-label small text-muted mb-1">Lost/found from</label>
      <input type="date" name="from" id="browseFrom" class="form-control form-control-sm" value="<?= e($date_from) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label for="browseTo" class="form-label small text-muted mb-1">to</label>
      <input type="date" name="to" id="browseTo" class="form-control form-control-sm" value="<?= e($date_to) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label for="browseType" class="form-label small text-muted mb-1">Type</label>
      <select name="type" id="browseType" class="form-select form-select-sm">
        <option value="">All types</option>
        <option value="lost" <?= $type==='lost'?'selected':'' ?>>Lost</option>
        <option value="found" <?= $type==='found'?'selected':'' ?>>Found</option>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label for="browseStatus" class="form-label small text-muted mb-1">Status</label>
      <select name="status" id="browseStatus" class="form-select form-select-sm">
        <?php foreach (['open'=>'Open only','all'=>'All statuses','claimed'=>'Claimed','resolved'=>'Resolved','archived'=>'Archived'] as $sv=>$sl): ?>
          <option value="<?= $sv ?>" <?= $status===$sv?'selected':'' ?>><?= $sl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-outline-secondary w-100"><i class="ti ti-adjustments me-1"></i>Apply Filters</button>
    </div>
  </form>
</div>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <span class="text-muted"><?= $total ?> item<?= $total!=1?'s':'' ?> found</span>
  <?php if (is_logged_in()): ?>
  <div class="d-flex gap-2 align-items-center">
    <form method="POST" class="d-inline">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_search">
      <div class="input-group input-group-sm">
        <input type="text" name="label" class="form-control" placeholder="Save this search as… (e.g. lost iPhone)" aria-label="Saved search name" value="">
        <button class="btn btn-outline-primary" type="submit"><i class="ti ti-bell-plus me-1"></i>Notify me</button>
      </div>
    </form>
    <?php
      $my_searches = get_saved_searches((int)current_user()['id']);
      if (!empty($my_searches)):
    ?>
    <div class="dropdown">
      <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="ti ti-bell-ringing me-1"></i>My searches (<?= count($my_searches) ?>)
      </button>
      <ul class="dropdown-menu dropdown-menu-end p-2" style="min-width:260px">
        <?php foreach ($my_searches as $ss): ?>
        <li class="d-flex justify-content-between align-items-center gap-2 small mb-1">
          <span class="dropdown-item-text text-truncate">
            <i class="ti ti-bell text-muted me-1"></i>
            <?= e($ss['label'] ?: ($ss['q'] ?: 'Saved search')) ?>
            <?php if ($ss['type']): ?><span class="badge bg-<?= $ss['type']==='lost'?'danger':'success' ?> ms-1"><?= $ss['type'] ?></span><?php endif; ?>
          </span>
          <form method="POST" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_search">
            <input type="hidden" name="id" value="<?= (int)$ss['id'] ?>">
            <button class="btn btn-link btn-sm text-danger p-0" aria-label="Delete saved search" title="Delete"><i class="ti ti-trash"></i></button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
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
              <img src="<?= image_src('items', $item['image_path'], 'thumb') ?>" alt="<?= e($item['title']) ?>" loading="lazy" decoding="async">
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
    <?php
        $qs = http_build_query(array_filter([
            'q'      => $q,
            'type'   => $_GET['type'] ?? '',
            'cat'    => $cat > 0 ? $cat : '',
            'loc'    => $loc > 0 ? $loc : '',
            'status' => $status !== 'open' ? $status : '',
            'sort'   => $sort === 'ASC' ? 'oldest' : '',
            'from'   => $date_from,
            'to'     => $date_to,
        ], static fn($v) => !is_array($v) && $v !== '' && $v !== null));
    ?>
    <nav class="mt-4">
      <ul class="pagination justify-content-center">
        <?php for ($p=1; $p<=$pg['total_pages']; $p++): ?>
          <li class="page-item <?= $p===$pg['page']?'active':'' ?>">
            <a class="page-link" href="?<?= $qs ?>&page=<?= $p ?>"><?= $p ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
