<?php
// ============================================================
// index.php — Homepage
// ============================================================
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$page_title       = '';
$hide_page_header = true;

// Stats for banner
$pdo   = db();
$stats = get_item_stats();

// Latest 6 found items
$recent_found = $pdo->query("
    SELECT i.*, c.name AS cat_name, c.icon AS cat_icon, l.name AS loc_name
    FROM items i
    JOIN categories c ON c.id = i.category_id
    JOIN locations  l ON l.id = i.location_id
    WHERE i.type='found' AND i.status='open'
    ORDER BY i.created_at DESC LIMIT 6
")->fetchAll();

// Latest 6 lost items
$recent_lost = $pdo->query("
    SELECT i.*, c.name AS cat_name, c.icon AS cat_icon, l.name AS loc_name
    FROM items i
    JOIN categories c ON c.id = i.category_id
    JOIN locations  l ON l.id = i.location_id
    WHERE i.type='lost' AND i.status='open'
    ORDER BY i.created_at DESC LIMIT 6
")->fetchAll();

// Recent activity feed
$activity = $pdo->query("
    (SELECT i.id, i.title, i.type, i.status, i.date_occurred, i.created_at, l.name AS loc_name,
            'report' AS activity_type
     FROM items i
     JOIN locations l ON l.id = i.location_id
     ORDER BY i.created_at DESC LIMIT 8)
")->fetchAll();

require_once __DIR__ . '/includes/header.php';

// Load categories and locations for search filters
$categories = get_categories();
$locations  = get_locations();
?>

<!-- Hero -->
<section class="hero-section text-white rounded-3 shadow mb-4" aria-labelledby="hero-heading">
  <div class="hero-section-inner p-4 p-lg-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <p class="hero-eyebrow mb-2"><i class="ti ti-building-community me-1" aria-hidden="true"></i><?= e(APP_TAGLINE) ?></p>
        <h1 id="hero-heading" class="display-6 fw-bold mb-3">Report, search, and reunite lost belongings</h1>
        <p class="lead hero-lead mb-4">File a <strong>lost</strong> or <strong>found</strong> report with photos and location details. We match open reports and notify you when something similar appears on campus.</p>
        <div class="d-flex flex-wrap gap-2 hero-actions">
          <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-light"><i class="ti ti-list-search me-1" aria-hidden="true"></i>Search open reports</a>
          <?php if (is_logged_in()): ?>
          <a href="<?= APP_URL ?>/pages/report.php?type=lost" class="btn btn-lost"><i class="ti ti-search-off me-1" aria-hidden="true"></i>Report lost item</a>
          <a href="<?= APP_URL ?>/pages/report.php?type=found" class="btn btn-found"><i class="ti ti-hand-grab me-1" aria-hidden="true"></i>Report found item</a>
          <?php else: ?>
          <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-warning"><i class="ti ti-user-plus me-1" aria-hidden="true"></i>Create account to report</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="hero-report-paths">
          <div class="hero-path hero-path--lost">
            <span class="hero-path-icon" aria-hidden="true"><i class="ti ti-alert-circle"></i></span>
            <div>
              <strong>Lost something?</strong>
              <p class="mb-0 small">Submit a lost report so finders and security can match it.</p>
            </div>
          </div>
          <div class="hero-path hero-path--found">
            <span class="hero-path-icon" aria-hidden="true"><i class="ti ti-circle-check"></i></span>
            <div>
              <strong>Found something?</strong>
              <p class="mb-0 small">Log a found report — help return it to the owner safely.</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- How It Works -->
<section class="mb-4 reveal" aria-labelledby="how-it-works-heading">
  <div class="card how-it-works-card shadow-sm">
  <div class="card-body p-4">
      <h2 id="how-it-works-heading" class="h5 section-title text-center mb-1"><i class="ti ti-route me-2" aria-hidden="true"></i>How reporting works</h2>
      <p class="text-center text-muted small mb-4">Three steps from report to reunion</p>
      <div class="row g-4">
        <div class="col-md-4 text-center">
          <div class="how-it-works-step mx-auto mb-3">1</div>
          <h6 class="fw-bold">Report an Item</h6>
          <p class="text-muted small mb-0">Lost or found something? Create a report with details and a photo.</p>
        </div>
        <div class="col-md-4 text-center">
          <div class="how-it-works-step mx-auto mb-3">2</div>
          <h6 class="fw-bold">Get Matched</h6>
          <p class="text-muted small mb-0">Our system automatically matches lost items with found reports.</p>
        </div>
        <div class="col-md-4 text-center">
          <div class="how-it-works-step mx-auto mb-3">3</div>
          <h6 class="fw-bold">Reclaim Your Item</h6>
          <p class="text-muted small mb-0">Connect with the finder securely and get your belongings back.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Live report summary -->
<section class="stats-summary reveal" aria-labelledby="stats-heading">
  <div class="stats-summary__head">
    <h2 id="stats-heading" class="stats-summary__title">Live report summary</h2>
    <p class="stats-summary__hint">Campus-wide open reports right now</p>
  </div>
  <div class="stats-summary__grid">
    <article class="stats-summary__card stats-summary__card--lost">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-alert-circle"></i></span>
      <div class="stats-summary__content">
        <span class="stats-summary__value"><?= (int)$stats['lost_open'] ?></span>
        <span class="stats-summary__label">Open lost</span>
      </div>
    </article>
    <article class="stats-summary__card stats-summary__card--found">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-circle-check"></i></span>
      <div class="stats-summary__content">
        <span class="stats-summary__value"><?= (int)$stats['found_open'] ?></span>
        <span class="stats-summary__label">Open found</span>
      </div>
    </article>
    <article class="stats-summary__card stats-summary__card--resolve">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-rosette"></i></span>
      <div class="stats-summary__content">
        <span class="stats-summary__value"><?= (int)$stats['resolved'] ?></span>
        <span class="stats-summary__label">Reunited</span>
      </div>
    </article>
  </div>
</section>

<!-- Search panel -->
<section class="search-section mb-4" aria-labelledby="search-heading">
  <div class="search-panel shadow-sm">
    <div class="search-panel__layout">
      <div class="search-panel__intro">
        <div class="search-panel__icon" aria-hidden="true">
          <i class="ti ti-list-search"></i>
        </div>
        <h2 id="search-heading" class="search-panel__title">Search reports</h2>
        <p class="search-panel__desc">Find open lost or found reports by keyword, type, category, or campus location.</p>
      </div>
      <div class="search-panel__body">
        <form action="<?= APP_URL ?>/pages/browse.php" method="GET" class="search-form" novalidate>
          <div class="search-panel__query">
            <label for="home-search-q" class="search-field__label">Keyword</label>
            <div class="search-input-group">
              <i class="ti ti-search search-icon-inside" aria-hidden="true"></i>
              <input type="text" name="q" id="home-search-q" class="form-control search-input-lg"
                placeholder="e.g. black phone, student ID, wallet…"
                aria-label="Search reports by keyword">
            </div>
          </div>
          <div class="search-panel__filters">
            <div class="search-field">
              <label for="home-search-type" class="search-field__label">Report type</label>
              <select name="type" id="home-search-type" class="form-select">
                <option value="">All types</option>
                <option value="lost">Lost</option>
                <option value="found">Found</option>
              </select>
            </div>
            <div class="search-field">
              <label for="home-search-cat" class="search-field__label">Category</label>
              <select name="cat" id="home-search-cat" class="form-select">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="search-field">
              <label for="home-search-loc" class="search-field__label">Location</label>
              <select name="loc" id="home-search-loc" class="form-select">
                <option value="">All locations</option>
                <?php foreach ($locations as $loc): ?>
                <option value="<?= $loc['id'] ?>"><?= e($loc['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="search-field search-field--action">
              <button type="submit" class="btn btn-primary btn-search-submit w-100">
                <i class="ti ti-search me-1" aria-hidden="true"></i>Search reports
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>

<!-- Tabbed Items -->
<section class="mb-4 reveal" aria-labelledby="reports-heading" data-report-tab-group>
  <h2 id="reports-heading" class="section-title h6 text-muted text-uppercase mb-3">Latest campus reports</h2>
  <div class="card shadow-sm">
    <div class="card-body p-3">
      <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-outline-success tab-toggle active" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFound" aria-expanded="true">
          <i class="ti ti-circle-check me-1"></i>Recently Found <span class="badge bg-success ms-1"><?= count($recent_found) ?></span>
        </button>
        <button class="btn btn-outline-danger tab-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#collapseLost" aria-expanded="false">
          <i class="ti ti-alert-circle me-1"></i>Recently Lost <span class="badge bg-danger ms-1"><?= count($recent_lost) ?></span>
        </button>
        <button class="btn btn-outline-secondary tab-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#collapseActivity" aria-expanded="false">
          <i class="ti ti-activity me-1"></i>Recent Activity
        </button>
        <a href="<?= APP_URL ?>/pages/browse.php" class="btn btn-outline-primary ms-auto"><i class="ti ti-list me-1"></i>Browse All</a>
      </div>
    </div>
  </div>

  <!-- Found items -->
  <div class="collapse show mt-3" id="collapseFound">
    <div class="row g-3">
      <?php foreach ($recent_found as $item): ?>
      <div class="col-md-4 col-sm-6">
        <div class="card h-100 item-card shadow-sm">
          <div class="item-card-image">
            <?php if ($item['image_path']): ?>
              <img src="<?= APP_URL ?>/uploads/items/<?= e($item['image_path']) ?>" alt="<?= e($item['title']) ?>">
            <?php else: ?>
              <div class="item-card-placeholder">
                <i class="<?= e($item['cat_icon']) ?>"></i>
              </div>
            <?php endif; ?>
            <span class="item-card-badge badge bg-success">Found</span>
          </div>
          <div class="card-body">
            <h6 class="item-card-title"><?= e($item['title']) ?></h6>
            <p class="item-card-location text-muted small mb-1"><i class="ti ti-map-pin me-1"></i><?= e($item['loc_name']) ?></p>
            <p class="item-card-time text-muted smaller mb-0"><i class="ti ti-clock me-1"></i><?= time_ago($item['created_at']) ?></p>
          </div>
          <div class="card-footer bg-transparent border-top-0">
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-primary w-100">View Details</a>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($recent_found)): ?>
      <div class="col-12">
        <div class="empty-state text-center py-4">
          <div class="empty-state-icon mb-3"><i class="ti ti-package"></i></div>
          <h5 class="text-muted">No found items yet</h5>
          <p class="text-muted mb-3">Be the first to help someone recover their belongings.</p>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Lost items -->
  <div class="collapse mt-3" id="collapseLost">
    <div class="row g-3">
      <?php foreach ($recent_lost as $item): ?>
      <div class="col-md-4 col-sm-6">
        <div class="card h-100 item-card shadow-sm">
          <div class="item-card-image">
            <?php if ($item['image_path']): ?>
              <img src="<?= APP_URL ?>/uploads/items/<?= e($item['image_path']) ?>" alt="<?= e($item['title']) ?>">
            <?php else: ?>
              <div class="item-card-placeholder">
                <i class="<?= e($item['cat_icon']) ?>"></i>
              </div>
            <?php endif; ?>
            <span class="item-card-badge badge bg-danger">Lost</span>
          </div>
          <div class="card-body">
            <h6 class="item-card-title"><?= e($item['title']) ?></h6>
            <p class="item-card-location text-muted small mb-1"><i class="ti ti-map-pin me-1"></i><?= e($item['loc_name']) ?></p>
            <p class="item-card-time text-muted smaller mb-0"><i class="ti ti-clock me-1"></i><?= time_ago($item['created_at']) ?></p>
          </div>
          <div class="card-footer bg-transparent border-top-0">
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-danger w-100">View Details</a>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($recent_lost)): ?>
      <div class="col-12">
        <div class="empty-state text-center py-4">
          <div class="empty-state-icon mb-3"><i class="ti ti-search"></i></div>
          <h5 class="text-muted">No lost items reported yet</h5>
          <p class="text-muted mb-3">Lost something? Report it here and we'll help you find it.</p>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Recent Activity -->
  <div class="collapse mt-3" id="collapseActivity">
    <div class="card shadow-sm">
      <div class="card-body p-0">
        <div class="activity-feed">
          <?php foreach ($activity as $act): ?>
          <?php
            $is_found = $act['type'] === 'found';
            $is_resolved = $act['status'] === 'resolved' || $act['status'] === 'claimed';
            $icon = $is_resolved ? 'ti ti-circle-check text-success' : ($is_found ? 'ti ti-hand-rock text-success' : 'ti ti-alert-triangle text-danger');
            $label = $is_resolved ? 'Reunited' : ($is_found ? 'Found' : 'Lost');
            $badge_color = $is_resolved ? 'bg-success' : ($is_found ? 'bg-success' : 'bg-danger');
          ?>
          <div class="activity-item">
            <div class="activity-icon"><i class="<?= $icon ?>"></i></div>
            <div class="activity-content">
              <span class="activity-badge badge <?= $badge_color ?> me-1"><?= $label ?></span>
              <strong><?= e($act['title']) ?></strong>
              <span class="text-muted small">near <?= e($act['loc_name']) ?></span>
            </div>
            <div class="activity-time text-muted smaller">
              <i class="ti ti-clock me-1"></i><?= time_ago($act['created_at']) ?>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if (empty($activity)): ?>
          <div class="text-center py-4">
            <div class="empty-state-icon mb-3"><i class="ti ti-history"></i></div>
            <h5 class="text-muted">No activity yet</h5>
            <p class="text-muted mb-0">Be the first to report an item and get things started!</p>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
