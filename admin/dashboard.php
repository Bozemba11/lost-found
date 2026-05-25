<?php
// ============================================================
// admin/dashboard.php — Operations / Management Dashboard
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mailer.php';

require_role('admin');
$pdo = db();

// ── Handle POST actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_custody') {
        try {
            $item_id = (int)($_POST['item_id'] ?? 0);
            $pdo->prepare("UPDATE items SET status='claimed' WHERE id=? AND status='open'")->execute([$item_id]);
            $item_row = $pdo->prepare("SELECT user_id, title FROM items WHERE id=?");
            $item_row->execute([$item_id]);
            $item_info = $item_row->fetch();
            if ($item_info) {
                add_notification($item_info['user_id'], "Found item '{$item_info['title']}' moved to custody.", "/pages/item_detail.php?id=$item_id");
                $reporter = $pdo->prepare("SELECT email, full_name FROM users WHERE id=?");
                $reporter->execute([$item_info['user_id']]);
                $r = $reporter->fetch();
                if ($r) notify_custody($r['email'], $r['full_name'], $item_info['title'], $item_id);
            }
            set_flash('success', 'Item moved to custody.');
        } catch (\PDOException $e) { log_exception($e); set_flash('error', 'Something went wrong.'); }
        header("Location: " . APP_URL . "/admin/dashboard.php"); exit;
    }

    if ($action === 'resolve') {
        try {
            $item_id = (int)($_POST['item_id'] ?? 0);
            $pdo->prepare("UPDATE items SET status='resolved' WHERE id=? AND status='claimed'")->execute([$item_id]);
            $item_row = $pdo->prepare("SELECT user_id, title FROM items WHERE id=?");
            $item_row->execute([$item_id]);
            $item_info = $item_row->fetch();
            if ($item_info) {
                add_notification($item_info['user_id'], "Item '{$item_info['title']}' marked resolved.", "/pages/item_detail.php?id=$item_id");
                $reporter = $pdo->prepare("SELECT email, full_name FROM users WHERE id=?");
                $reporter->execute([$item_info['user_id']]);
                $r = $reporter->fetch();
                if ($r) notify_resolved($r['email'], $r['full_name'], $item_info['title'], $item_id);
            }
            set_flash('success', 'Item marked resolved.');
        } catch (\PDOException $e) { log_exception($e); set_flash('error', 'Error.'); }
        header("Location: " . APP_URL . "/admin/dashboard.php"); exit;
    }

    if ($action === 'delete_item') {
        try {
            $item_id = (int)($_POST['item_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT image_path, title FROM items WHERE id=?");
            $stmt->execute([$item_id]);
            $item = $stmt->fetch();
            if ($item) {
                if ($item['image_path']) {
                    $img_path = UPLOAD_DIR . 'items/' . $item['image_path'];
                    if (file_exists($img_path)) @unlink($img_path);
                }
                $pdo->prepare("DELETE FROM items WHERE id=?")->execute([$item_id]);
                set_flash('success', "Item '{$item['title']}' deleted permanently.");
            } else {
                set_flash('error', 'Item not found.');
            }
        } catch (\PDOException $e) { log_exception($e); set_flash('error', 'Error deleting item.'); }
        header("Location: " . APP_URL . "/admin/dashboard.php"); exit;
    }

    $claim_id = (int)($_POST['claim_id'] ?? 0);
    $note     = sanitize($_POST['admin_note'] ?? '');
    $claim_row = $pdo->prepare("
        SELECT cl.*, i.title AS item_title, i.id AS item_id, u.email, u.full_name
        FROM claims cl JOIN items i ON i.id = cl.item_id JOIN users u ON u.id = cl.claimant_id
        WHERE cl.id = ?
    ");
    $claim_row->execute([$claim_id]);
    $claim = $claim_row->fetch();

    if ($claim) {
        try {
            if ($action === 'approve') {
                $ref = generate_ref();
                $pdo->prepare("UPDATE claims SET status='approved', reference_code=?, admin_note=? WHERE id=?")->execute([$ref, $note, $claim_id]);
                $pdo->prepare("UPDATE items SET status='claimed' WHERE id=?")->execute([$claim['item_id']]);
                add_notification($claim['claimant_id'], "Claim for '{$claim['item_title']}' approved. Ref: $ref", "/pages/item_detail.php?id={$claim['item_id']}");
                notify_claim_approved($claim['email'], $claim['full_name'], $claim['item_title'], $ref);
                set_flash('success', "Approved. Ref: $ref");
            } elseif ($action === 'reject') {
                $pdo->prepare("UPDATE claims SET status='rejected', admin_note=? WHERE id=?")->execute([$note, $claim_id]);
                add_notification($claim['claimant_id'], "Claim for '{$claim['item_title']}' rejected.", "/pages/item_detail.php?id={$claim['item_id']}");
                notify_claim_rejected($claim['email'], $claim['full_name'], $claim['item_title'], $note ?: 'Insufficient proof.');
                set_flash('warning', 'Claim rejected.');
            }
        } catch (\PDOException $e) { log_exception($e); set_flash('error', 'Error processing claim.'); }
        header("Location: " . APP_URL . "/admin/dashboard.php"); exit;
    }
}

// ── Data ──
$stats = get_item_stats();

$pending_claims = $pdo->query("
    SELECT cl.*, i.title AS item_title, i.type AS item_type, i.status AS item_status,
           u.full_name AS claimant_name, u.email AS claimant_email, u.student_id
    FROM claims cl JOIN items i ON i.id = cl.item_id JOIN users u ON u.id = cl.claimant_id
    WHERE cl.status = 'pending' ORDER BY cl.created_at ASC
")->fetchAll();

$custody_items = $pdo->query("
    SELECT i.id, i.title, i.status, i.updated_at, c.name AS cat_name, l.name AS loc_name,
           u.full_name AS reporter
    FROM items i JOIN categories c ON c.id=i.category_id JOIN locations l ON l.id=i.location_id JOIN users u ON u.id=i.user_id
    WHERE i.status = 'claimed' ORDER BY i.updated_at DESC LIMIT 10
")->fetchAll();

$recent_lost = $pdo->query("
    SELECT i.id, i.title, i.type, i.status, i.created_at, c.name AS cat_name, l.name AS loc_name, u.full_name AS reporter
    FROM items i JOIN categories c ON c.id=i.category_id JOIN locations l ON l.id=i.location_id JOIN users u ON u.id=i.user_id
    WHERE i.type='lost' ORDER BY i.created_at DESC LIMIT 8
")->fetchAll();

$recent_found = $pdo->query("
    SELECT i.id, i.title, i.type, i.status, i.created_at, c.name AS cat_name, l.name AS loc_name, u.full_name AS reporter
    FROM items i JOIN categories c ON c.id=i.category_id JOIN locations l ON l.id=i.location_id JOIN users u ON u.id=i.user_id
    WHERE i.type='found' ORDER BY i.created_at DESC LIMIT 8
")->fetchAll();

$activity = $pdo->query("
    SELECT i.id, i.title, i.type, i.status, i.created_at, l.name AS loc_name
    FROM items i JOIN locations l ON l.id = i.location_id
    ORDER BY i.created_at DESC LIMIT 15
")->fetchAll();

$chart_categories = $pdo->query("SELECT c.name, COUNT(i.id) AS count FROM categories c LEFT JOIN items i ON i.category_id = c.id GROUP BY c.id, c.name ORDER BY count DESC")->fetchAll();
$chart_monthly = $pdo->query("SELECT DATE_FORMAT(created_at, '%b %y') AS month, COUNT(*) AS count FROM items WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY month ORDER BY MIN(created_at) ASC")->fetchAll();
$chart_status = $pdo->query("SELECT status, COUNT(*) AS count FROM items GROUP BY status")->fetchAll();
$chart_type = $pdo->query("SELECT type, COUNT(*) AS count FROM items GROUP BY type")->fetchAll();

$chart_monthly_total = array_sum(array_map('intval', array_column($chart_monthly, 'count')));
$chart_categories_active = array_values(array_filter($chart_categories, fn($c) => (int)$c['count'] > 0));
$chart_cat_total = array_sum(array_map('intval', array_column($chart_categories, 'count')));
$chart_type_counts = ['lost' => 0, 'found' => 0];
foreach ($chart_type as $row) {
    if (isset($chart_type_counts[$row['type']])) {
        $chart_type_counts[$row['type']] = (int)$row['count'];
    }
}
$chart_type_total = $chart_type_counts['lost'] + $chart_type_counts['found'];
$chart_status_active = array_values(array_filter($chart_status, fn($s) => (int)$s['count'] > 0));
$chart_status_total = array_sum(array_map('intval', array_column($chart_status, 'count')));

$page_title    = 'Dashboard';
$page_subtitle = 'Operations overview — manage reports, claims, and items in custody.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<!-- Page header -->
<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-ops"><i class="ti ti-users me-1"></i>Users</a>
    <a href="<?= APP_URL ?>/admin/export.php?type=claims" class="btn btn-ops"><i class="ti ti-download me-1"></i>Export</a>
  </div>
</div>

<!-- Status bar -->
<div class="status-bar">
  <span class="status-dot-live"></span>
  <span class="status-bar-text">System online &mdash; <strong><?= (int)$stats['lost_open'] + (int)$stats['found_open'] ?> open</strong> reports &mdash; <?= count($pending_claims) ?> pending claims &mdash; Last updated: <?= date('H:i') ?></span>
</div>

<!-- ── Metrics Row ─────────────────────────────── -->
<div class="metric-row">
  <div class="metric-card metric-card--tone-lost">
    <div class="metric-header">
      <span class="metric-label">Lost Open</span>
      <div class="metric-icon bg-danger-subtle-ops"><i class="ti ti-alert-circle tone-text-lost"></i></div>
    </div>
    <div class="metric-value"><?= (int)$stats['lost_open'] ?></div>
    <div class="metric-desc">Active lost reports</div>
  </div>
  <div class="metric-card metric-card--tone-found">
    <div class="metric-header">
      <span class="metric-label">Found Open</span>
      <div class="metric-icon bg-success-subtle-ops"><i class="ti ti-circle-check tone-text-found"></i></div>
    </div>
    <div class="metric-value"><?= (int)$stats['found_open'] ?></div>
    <div class="metric-desc">Awaiting claims</div>
  </div>
  <div class="metric-card metric-card--tone-custody">
    <div class="metric-header">
      <span class="metric-label">In Custody</span>
      <div class="metric-icon bg-warning-subtle-ops"><i class="ti ti-lock tone-text-custody"></i></div>
    </div>
    <div class="metric-value"><?= (int)$stats['claimed'] ?></div>
    <div class="metric-desc">Held for collection</div>
  </div>
  <div class="metric-card metric-card--tone-resolve">
    <div class="metric-header">
      <span class="metric-label">Resolved</span>
      <div class="metric-icon bg-info-subtle-ops"><i class="ti ti-checks tone-text-resolve"></i></div>
    </div>
    <div class="metric-value"><?= (int)$stats['resolved'] ?></div>
    <div class="metric-desc">Items returned</div>
  </div>
</div>

<!-- ── Queue: Pending Claims + Custody Items ──── -->
<div class="ops-grid">

  <!-- Pending Claims Queue -->
  <div class="panel">
    <div class="panel-header panel-header--tone-pending">
      <span><i class="ti ti-clock me-1"></i>Claim Queue <span class="badge badge-ops badge-ops-pending"><?= count($pending_claims) ?></span></span>
    </div>
    <div class="panel-body">
      <?php if (empty($pending_claims)): ?>
        <div class="ops-empty">
          <i class="ti ti-clipboard-check"></i>
          <p>No pending claims</p>
        </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table ops-table">
          <thead><tr><th>Item</th><th>Claimant</th><th>Age</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($pending_claims as $cl): ?>
          <tr>
            <td>
              <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $cl['item_id'] ?>"><?= e($cl['item_title']) ?></a>
              <span class="badge-ops badge-ops-<?= $cl['item_type'] ?>"><?= $cl['item_type'] ?></span>
            </td>
            <td>
              <span><?= e($cl['claimant_name']) ?></span>
              <span class="text-muted d-block ops-cell-sub"><?= e($cl['student_id'] ?? '') ?></span>
            </td>
            <td><span class="text-muted ops-cell-sub"><?= time_ago($cl['created_at']) ?></span></td>
            <td>
              <button type="button" class="btn btn-ops btn-ops-sm btn-ops-review" data-bs-toggle="modal" data-bs-target="#claimModal<?= $cl['id'] ?>">Review</button>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php foreach ($pending_claims as $cl): ?>
      <div class="modal fade claim-modal" id="claimModal<?= $cl['id'] ?>" tabindex="-1" aria-labelledby="claimModalLabel<?= $cl['id'] ?>" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
          <div class="modal-content">
            <div class="modal-header claim-modal__header">
              <div>
                <h5 class="modal-title" id="claimModalLabel<?= $cl['id'] ?>">Review claim</h5>
                <p class="claim-modal__subtitle mb-0">Submitted <?= time_ago($cl['created_at']) ?></p>
              </div>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body claim-modal__body">
              <div class="claim-detail-grid">
                <div class="claim-detail-block claim-detail-block--tone-<?= $cl['item_type'] === 'found' ? 'found' : 'lost' ?>">
                  <span class="claim-detail-label"><i class="ti ti-package me-1" aria-hidden="true"></i>Reported item</span>
                  <p class="claim-detail-value mb-0"><?= e($cl['item_title']) ?></p>
                  <span class="badge-ops badge-ops-<?= $cl['item_type'] ?> mt-1"><?= $cl['item_type'] ?> report</span>
                </div>
                <div class="claim-detail-block claim-detail-block--tone-brand">
                  <span class="claim-detail-label"><i class="ti ti-user me-1" aria-hidden="true"></i>Claimant</span>
                  <p class="claim-detail-value mb-0"><?= e($cl['claimant_name']) ?></p>
                  <p class="claim-detail-meta mb-0"><?= e($cl['claimant_email']) ?></p>
                  <?php if (!empty($cl['student_id'])): ?>
                  <p class="claim-detail-meta mb-0">ID: <?= e($cl['student_id']) ?></p>
                  <?php endif; ?>
                </div>
              </div>
              <div class="claim-detail-block claim-detail-block--proof">
                <span class="claim-detail-label"><i class="ti ti-file-description me-1" aria-hidden="true"></i>Ownership proof</span>
                <div class="claim-proof-text"><?= nl2br(e($cl['proof_description'])) ?></div>
                <?php if ($cl['proof_image']): ?>
                <div class="claim-proof-image mt-2">
                  <img src="<?= APP_URL ?>/uploads/claims/<?= e($cl['proof_image']) ?>" alt="Claim proof image" class="img-fluid">
                </div>
                <?php endif; ?>
              </div>
              <form method="POST" class="claim-review-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= $cl['id'] ?>">
                <label for="adminNote<?= $cl['id'] ?>" class="claim-detail-label">Admin note <span class="text-muted fw-normal">(optional)</span></label>
                <textarea name="admin_note" id="adminNote<?= $cl['id'] ?>" class="form-control admin-form-control mb-3" rows="2" placeholder="Note for the claimant if rejecting, or internal reference…"></textarea>
                <div class="claim-modal__actions">
                  <button type="submit" name="action" value="approve" class="btn btn-claim-approve">
                    <i class="ti ti-check me-1" aria-hidden="true"></i>Approve claim
                  </button>
                  <button type="submit" name="action" value="reject" class="btn btn-claim-reject btn-ops-reject" data-confirm="Reject this claim?">
                    <i class="ti ti-x me-1" aria-hidden="true"></i>Reject
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- Custody / Collection Queue -->
  <div class="panel">
    <div class="panel-header panel-header--tone-custody">
      <span><i class="ti ti-lock me-1"></i>Custody Queue <span class="badge badge-ops badge-ops-claimed"><?= count($custody_items) ?></span></span>
    </div>
    <div class="panel-body">
      <?php if (empty($custody_items)): ?>
        <div class="ops-empty">
          <i class="ti ti-package"></i>
          <p>No items in custody</p>
        </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table ops-table">
          <thead><tr><th>Item</th><th>Location</th><th>Since</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($custody_items as $item): ?>
          <tr>
            <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($item['loc_name']) ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= time_ago($item['updated_at']) ?></span></td>
            <td>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <button type="submit" name="action" value="resolve" class="btn btn-ops btn-ops-sm btn-ops-resolve" data-confirm="Mark as resolved?">Resolve</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── Incoming Reports ─────────────────────────── -->
<div class="ops-grid">
  <div class="panel">
    <div class="panel-header">
      <span><i class="ti ti-alert-triangle me-1 tone-text-lost"></i>Lost Reports <span class="badge badge-ops badge-ops-lost"><?= count($recent_lost) ?></span></span>
      <a href="<?= APP_URL ?>/pages/browse.php?type=lost" class="btn btn-ops btn-ops-sm">All</a>
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="table ops-table">
          <thead><tr><th>Title</th><th>Location</th><th>Reporter</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($recent_lost as $item): ?>
          <tr>
            <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($item['loc_name']) ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($item['reporter']) ?></span></td>
            <td><span class="badge-ops badge-ops-<?= $item['status'] ?>"><?= $item['status'] ?></span></td>
            <td>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <button type="submit" name="action" value="delete_item" class="btn btn-ops btn-ops-sm btn-ops-delete" data-confirm="Delete this item permanently?">Delete</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($recent_lost)): ?>
            <tr><td colspan="5" class="ops-empty"><p>None</p></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <span><i class="ti ti-circle-check me-1 tone-text-found"></i>Found Reports <span class="badge badge-ops badge-ops-found"><?= count($recent_found) ?></span></span>
      <a href="<?= APP_URL ?>/pages/browse.php?type=found" class="btn btn-ops btn-ops-sm">All</a>
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="table ops-table">
          <thead><tr><th>Title</th><th>Location</th><th>Reporter</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($recent_found as $item): ?>
          <tr>
            <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($item['loc_name']) ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($item['reporter']) ?></span></td>
            <td><span class="badge-ops badge-ops-<?= $item['status'] ?>"><?= $item['status'] ?></span></td>
            <td>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <button type="submit" name="action" value="delete_item" class="btn btn-ops btn-ops-sm btn-ops-delete" data-confirm="Delete this item permanently?">Delete</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($recent_found)): ?>
            <tr><td colspan="5" class="ops-empty"><p>None</p></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ── Analytics ────────────────────────────────── -->
<section class="analytics-section" aria-labelledby="analytics-heading">
  <div class="analytics-section__intro">
    <h2 id="analytics-heading" class="analytics-section__title">Reporting insights</h2>
    <p class="analytics-section__desc">Track report volume, categories, lost vs found balance, and case outcomes.</p>
  </div>

  <div class="analytics-grid">
    <article class="chart-panel chart-panel--tone-brand">
      <header class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span>
          <div>
            <h3 class="chart-panel__title">Reports per month</h3>
            <p class="chart-panel__subtitle">Last 6 months</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= (int)$chart_monthly_total ?> total</span>
      </header>
      <div class="chart-panel__legend">
        <span class="chart-legend-chip chart-legend-chip--brand"><span class="chart-legend-dot"></span>All reports</span>
      </div>
      <div class="chart-panel__body" data-chart-for="chartMonthly">
        <div class="chart-box"><canvas id="chartMonthly" role="img" aria-label="Bar chart of reports per month"></canvas></div>
        <div class="chart-empty" <?= $chart_monthly_total > 0 ? 'hidden' : '' ?>>
          <i class="ti ti-chart-bar-off" aria-hidden="true"></i>
          <p>No reports in the last 6 months yet.</p>
        </div>
      </div>
    </article>

    <article class="chart-panel chart-panel--tone-neutral">
      <header class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-category" aria-hidden="true"></i></span>
          <div>
            <h3 class="chart-panel__title">By category</h3>
            <p class="chart-panel__subtitle">Item types reported</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= (int)$chart_cat_total ?> items</span>
      </header>
      <div class="chart-panel__legend chart-panel__legend--wrap">
        <span class="chart-legend-chip chart-legend-chip--lost"><span class="chart-legend-dot"></span>Lost</span>
        <span class="chart-legend-chip chart-legend-chip--found"><span class="chart-legend-dot"></span>Found</span>
        <span class="chart-legend-chip chart-legend-chip--brand"><span class="chart-legend-dot"></span>Other categories</span>
      </div>
      <div class="chart-panel__body" data-chart-for="chartCategories">
        <div class="chart-box chart-box--donut"><canvas id="chartCategories" role="img" aria-label="Doughnut chart of reports by category"></canvas></div>
        <div class="chart-empty" <?= $chart_cat_total > 0 ? 'hidden' : '' ?>>
          <i class="ti ti-chart-pie-off" aria-hidden="true"></i>
          <p>No categorized reports yet.</p>
        </div>
      </div>
    </article>

    <article class="chart-panel chart-panel--tone-lost">
      <header class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-arrows-left-right" aria-hidden="true"></i></span>
          <div>
            <h3 class="chart-panel__title">Lost vs found</h3>
            <p class="chart-panel__subtitle">Report type split</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= (int)$chart_type_total ?> total</span>
      </header>
      <div class="chart-panel__legend">
        <span class="chart-legend-chip chart-legend-chip--lost"><span class="chart-legend-dot"></span>Lost (<?= (int)$chart_type_counts['lost'] ?>)</span>
        <span class="chart-legend-chip chart-legend-chip--found"><span class="chart-legend-dot"></span>Found (<?= (int)$chart_type_counts['found'] ?>)</span>
      </div>
      <div class="chart-panel__body" data-chart-for="chartType">
        <div class="chart-box"><canvas id="chartType" role="img" aria-label="Bar chart comparing lost and found reports"></canvas></div>
        <div class="chart-empty" <?= $chart_type_total > 0 ? 'hidden' : '' ?>>
          <i class="ti ti-chart-bar-off" aria-hidden="true"></i>
          <p>No lost or found reports filed yet.</p>
        </div>
      </div>
    </article>

    <article class="chart-panel chart-panel--tone-resolve">
      <header class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-chart-donut" aria-hidden="true"></i></span>
          <div>
            <h3 class="chart-panel__title">Status distribution</h3>
            <p class="chart-panel__subtitle">Open · custody · resolved</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= (int)$chart_status_total ?> items</span>
      </header>
      <div class="chart-panel__legend chart-panel__legend--wrap">
        <span class="chart-legend-chip chart-legend-chip--neutral"><span class="chart-legend-dot"></span>Open</span>
        <span class="chart-legend-chip chart-legend-chip--custody"><span class="chart-legend-dot"></span>Custody</span>
        <span class="chart-legend-chip chart-legend-chip--resolve"><span class="chart-legend-dot"></span>Resolved</span>
        <span class="chart-legend-chip chart-legend-chip--neutral"><span class="chart-legend-dot"></span>Archived</span>
      </div>
      <div class="chart-panel__body" data-chart-for="chartStatus">
        <div class="chart-box chart-box--donut"><canvas id="chartStatus" role="img" aria-label="Doughnut chart of report status"></canvas></div>
        <div class="chart-empty" <?= $chart_status_total > 0 ? 'hidden' : '' ?>>
          <i class="ti ti-chart-pie-off" aria-hidden="true"></i>
          <p>No status data yet.</p>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- ── Activity Feed (collapsible) ──────────────── -->
<div class="panel">
  <div class="panel-header" role="button" data-bs-toggle="collapse" data-bs-target="#collapseActivityFeed" aria-expanded="false" tabindex="0" style="cursor:pointer">
    <span><i class="ti ti-activity me-1 tone-text-resolve"></i>System Activity</span>
    <i class="ti ti-chevron-down collapse-chevron"></i>
  </div>
  <div class="collapse" id="collapseActivityFeed">
    <div class="panel-body">
      <div class="ops-feed">
        <?php foreach ($activity as $act): ?>
        <?php
          $ind = in_array($act['status'], ['resolved','claimed']) ? 'feed-indicator-resolved' : ($act['type'] === 'found' ? 'feed-indicator-found' : 'feed-indicator-lost');
          $label = in_array($act['status'], ['resolved','claimed']) ? 'resolved' : $act['type'];
        ?>
        <div class="ops-feed-item">
          <div class="feed-indicator <?= $ind ?>"></div>
          <div class="feed-content">
            <strong><?= e($act['title']) ?></strong>
            <span class="text-muted"> &mdash; <?= $label ?> &middot; <?= e($act['loc_name']) ?></span>
          </div>
          <div class="feed-time"><?= time_ago($act['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($activity)): ?>
          <div class="ops-empty">
            <i class="ti ti-history"></i>
            <p>No activity recorded</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- ── Chart.js ─────────────────────────────────── -->
<script>
document.addEventListener('DOMContentLoaded', function () {
  const tone = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
  const gridColor = isDark ? '#30363d' : 'rgba(31, 56, 100, 0.12)';
  const tickColor = isDark ? '#8b949e' : '#6c7a95';
  const legendColor = tickColor;

  const palette = {
    brand:   tone('--tone-brand')   || '#1F3864',
    lost:    tone('--tone-lost')    || '#dc3545',
    found:   tone('--tone-found')   || '#198754',
    custody: tone('--tone-custody') || '#d29922',
    resolve: tone('--tone-resolve') || '#0d6efd',
    pending: tone('--tone-pending') || '#e67e22',
    neutral: tone('--tone-neutral') || '#6c757d',
    brandLt: tone('--aru-blue-light') || '#2E5496',
  };

  const categoryPalette = [palette.brand, palette.found, palette.lost, palette.custody, palette.resolve, palette.brandLt, palette.pending, palette.neutral];

  const barOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: isDark ? '#161b22' : '#fff',
        titleColor: isDark ? '#e6edf3' : '#1f2a44',
        bodyColor: isDark ? '#c9d1d9' : '#36435d',
        borderColor: isDark ? '#30363d' : 'rgba(31,56,100,0.15)',
        borderWidth: 1,
      },
    },
    scales: {
      x: { grid: { display: false }, ticks: { color: tickColor, font: { size: 11, weight: '600' } } },
      y: {
        grid: { color: gridColor },
        ticks: { color: tickColor, font: { size: 11 }, stepSize: 1, precision: 0 },
        beginAtZero: true,
      },
    },
  };

  const donutOptions = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '58%',
    plugins: {
      legend: {
        position: 'bottom',
        labels: {
          color: legendColor,
          padding: 14,
          font: { size: 11 },
          usePointStyle: true,
          pointStyleWidth: 8,
        },
      },
      tooltip: {
        backgroundColor: isDark ? '#161b22' : '#fff',
        titleColor: isDark ? '#e6edf3' : '#1f2a44',
        bodyColor: isDark ? '#c9d1d9' : '#36435d',
        borderColor: isDark ? '#30363d' : 'rgba(31,56,100,0.15)',
        borderWidth: 1,
      },
    },
  };

  function mountChart(canvasId, config, hasData) {
    const wrap = document.querySelector('[data-chart-for="' + canvasId + '"]');
    const canvas = document.getElementById(canvasId);
    const empty = wrap && wrap.querySelector('.chart-empty');
    if (!canvas || !hasData) {
      if (canvas) canvas.style.display = 'none';
      if (empty) empty.hidden = false;
      return;
    }
    if (empty) empty.hidden = true;
    canvas.style.display = 'block';
    new Chart(canvas, config);
  }

  const monthlyLabels = <?= json_encode(array_column($chart_monthly, 'month')) ?>;
  const monthlyData = <?= json_encode(array_map('intval', array_column($chart_monthly, 'count'))) ?>;
  mountChart('chartMonthly', {
    type: 'bar',
    data: {
      labels: monthlyLabels.length ? monthlyLabels : ['—'],
      datasets: [{
        label: 'Reports',
        data: monthlyData.length ? monthlyData : [0],
        backgroundColor: monthlyData.map(() => palette.brand + (isDark ? '99' : 'CC')),
        borderColor: palette.brand,
        borderWidth: 1,
        borderRadius: 6,
        maxBarThickness: 48,
      }],
    },
    options: barOptions,
  }, <?= (int)$chart_monthly_total ?> > 0);

  const catLabels = <?= json_encode(array_column($chart_categories_active, 'name')) ?>;
  const catData = <?= json_encode(array_map('intval', array_column($chart_categories_active, 'count'))) ?>;
  mountChart('chartCategories', {
    type: 'doughnut',
    data: {
      labels: catLabels,
      datasets: [{
        data: catData,
        backgroundColor: catData.map((_, i) => categoryPalette[i % categoryPalette.length]),
        borderWidth: 2,
        borderColor: isDark ? '#161b22' : '#ffffff',
        hoverOffset: 6,
      }],
    },
    options: donutOptions,
  }, <?= (int)$chart_cat_total ?> > 0);

  mountChart('chartType', {
    type: 'bar',
    data: {
      labels: ['Lost', 'Found'],
      datasets: [{
        label: 'Reports',
        data: [<?= (int)$chart_type_counts['lost'] ?>, <?= (int)$chart_type_counts['found'] ?>],
        backgroundColor: [palette.lost + (isDark ? '99' : 'CC'), palette.found + (isDark ? '99' : 'CC')],
        borderColor: [palette.lost, palette.found],
        borderWidth: 1,
        borderRadius: 6,
        maxBarThickness: 64,
      }],
    },
    options: barOptions,
  }, <?= (int)$chart_type_total ?> > 0);

  const statusRows = <?= json_encode($chart_status_active) ?>;
  const statusLabels = statusRows.map(r => r.status.charAt(0).toUpperCase() + r.status.slice(1));
  const statusData = statusRows.map(r => parseInt(r.count, 10));
  const statusColors = {
    open: palette.neutral,
    claimed: palette.custody,
    resolved: palette.resolve,
    archived: palette.neutral + '88',
  };
  mountChart('chartStatus', {
    type: 'doughnut',
    data: {
      labels: statusLabels,
      datasets: [{
        data: statusData,
        backgroundColor: statusRows.map(r => statusColors[r.status] || palette.neutral),
        borderWidth: 2,
        borderColor: isDark ? '#161b22' : '#ffffff',
        hoverOffset: 6,
      }],
    },
    options: donutOptions,
  }, <?= (int)$chart_status_total ?> > 0);
});
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
