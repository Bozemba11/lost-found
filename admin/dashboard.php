<?php
// ============================================================
// admin/dashboard.php — Admin panel: stats + claim reviews
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin    = current_user();
$admin_id = (int)$admin['id'];

// ── Approve / reject claims ────────────────────────────────
// Admin and security staff route through the shared review_claim()
// helper (includes/helpers.php), so the atomic approve/reject
// logic + notifications stay identical everywhere.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action  = $_POST['action'] ?? '';
    $claimId = (int)($_POST['claim_id'] ?? 0);

    if ($claimId && in_array($action, ['approve', 'reject'], true)) {
        $reason = trim(sanitize($_POST['reject_reason'] ?? ''));
        $result = review_claim($claimId, $action, $admin_id, $reason);
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        header('Location: ' . APP_URL . '/admin/dashboard.php');
        exit;
    }

    // Weakness 4 — appeal decisions from the reviewer.
    if ($claimId && in_array($action, ['uphold_appeal', 'dismiss_appeal'], true)) {
        $note = trim(sanitize($_POST['appeal_note'] ?? ''));
        $result = review_appeal($claimId, $action === 'uphold_appeal' ? 'uphold' : 'dismiss', $admin_id, $note);
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        header('Location: ' . APP_URL . '/admin/dashboard.php#appeals');
        exit;
    }
}

$stats = get_item_stats();

$pending_claims = $pdo->query(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type, i.is_high_value,
            i.user_id AS finder_id,
            i.ownership_verification AS finder_verification,
            i.verification_questions AS finder_questions,
            u.full_name AS claimant_name, u.email AS claimant_email, u.student_id,
            DATEDIFF(NOW(), cl.created_at) AS age_days
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     WHERE cl.status IN ('pending','appealed')
     ORDER BY FIELD(cl.status,'appealed','pending'), cl.created_at ASC"
)->fetchAll();
$pending_claims = array_map(static function (array $row) use ($admin_id): array {
    $row['is_conflict'] = ((int)$row['claimant_id'] === (int)$admin_id || (int)$row['finder_id'] === (int)$admin_id);
    $row['q'] = is_array($q = json_decode((string)$row['finder_questions'], true)) ? array_values($q) : [];
    $row['a'] = is_array($a = json_decode((string)$row['verification_answers'], true)) ? array_values($a) : [];
    return $row;
}, $pending_claims);
$has_appeals = count(array_filter($pending_claims, static fn ($c) => $c['status'] === 'appealed'));

// ── Analytics (Chart.js) ─────────────────────────────────────
// Claim SLA (days) is editable from admin/settings.php.
$sla_days  = (int)get_setting('claim_sla_days', 7);
$oldestAge = 0;
foreach ($pending_claims as $pc) {
    $oldestAge = max($oldestAge, (int)($pc['age_days'] ?? 0));
}

// 30-day report trend, missing days zero-filled.
$trend_rows = $pdo->query(
    "SELECT DATE(created_at) AS d,
            SUM(type='lost')  AS lost,
            SUM(type='found') AS found
     FROM items
     WHERE is_hidden = 0 AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
     GROUP BY DATE(created_at) ORDER BY d"
)->fetchAll();
$byDay = [];
foreach ($trend_rows as $t) { $byDay[$t['d']] = $t; }
$trend_labels = []; $trend_lost = []; $trend_found = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $trend_labels[] = date('M j', strtotime($d));
    $trend_lost[]   = (int)($byDay[$d]['lost'] ?? 0);
    $trend_found[]  = (int)($byDay[$d]['found'] ?? 0);
}
$has_trend = array_sum($trend_lost) + array_sum($trend_found) > 0;

// Volume by status (donut).
$status_hex = [
    'open'       => '#3fb950',
    'in_custody' => '#e3b341',
    'claimed'    => '#58a6ff',
    'resolved'   => '#bc8cff',
    'archived'   => '#8b949e',
];
$status_map = ['open' => 0, 'in_custody' => 0, 'claimed' => 0, 'resolved' => 0, 'archived' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM items WHERE is_hidden=0 GROUP BY status")->fetchAll() as $sr) {
    $status_map[$sr['status']] = (int)$sr['n'];
}
$status_labels = []; $status_counts = []; $status_colors = [];
foreach (['open' => 'Open', 'in_custody' => 'In Custody', 'claimed' => 'Claimed', 'resolved' => 'Resolved', 'archived' => 'Archived'] as $key => $label) {
    if ($status_map[$key] > 0) {
        $status_labels[] = $label;
        $status_counts[] = $status_map[$key];
        $status_colors[] = $status_hex[$key];
    }
}
$has_status = !empty($status_counts);

// Top categories & locations.
$cat_stats = $pdo->query(
    "SELECT c.name, COUNT(*) AS n
     FROM items i JOIN categories c ON c.id=i.category_id
     WHERE i.is_hidden = 0
     GROUP BY c.id ORDER BY n DESC, c.name ASC LIMIT 8"
)->fetchAll();

$loc_stats = $pdo->query(
    "SELECT l.name, COUNT(*) AS n
     FROM items i JOIN locations l ON l.id=i.location_id
     WHERE i.is_hidden = 0
     GROUP BY l.id ORDER BY n DESC, l.name ASC LIMIT 8"
)->fetchAll();

// Resolution rate (resolved ÷ all reports, archived included).
$rate_row = $pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(status='resolved'),0) AS resolved FROM items WHERE is_hidden=0")->fetch();
$resolution_rate = $rate_row['total'] > 0 ? (int)round($rate_row['resolved'] / $rate_row['total'] * 100) : 0;

// JSON-encode data for the inline chart script with HTML hex-escaping so
// DB-controlled strings (category/location names) can never break out of
// the <script> context, even if an admin names one '</script>'.
$JX = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$recent_items = $pdo->query(
    "SELECT i.id, i.title, i.type, i.status, l.name AS loc_name, u.full_name AS reporter
     FROM items i
     JOIN locations l ON l.id = i.location_id
     JOIN users     u ON u.id = i.user_id
     ORDER BY i.created_at DESC LIMIT 8"
)->fetchAll();

$recent_users = $pdo->query(
    "SELECT id, full_name, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="status-bar">
  <span class="status-dot-live"></span>
  <span class="status-bar-text">Operations live — <strong><?= (int)count($pending_claims) ?> claim<?= count($pending_claims) == 1 ? '' : 's' ?></strong> awaiting review
    <?= $has_appeals ? ' &middot; <strong>' . (int)$has_appeals . ' appeal(s)</strong>' : '' ?>
    <?= $oldestAge ? ' &middot; oldest ' . $oldestAge . 'd old' : '' ?><?= $sla_days ? ' &middot; SLA ' . $sla_days . 'd' : '' ?></span>
</div>



<div class="metric-row">
  <?php
    $metrics = [
        ['Open Lost',      (int)$stats['lost_open'],  'ti-alert-circle', 'tone-lost',    'open lost reports'],
        ['Open Found',     (int)$stats['found_open'], 'ti-box',          'tone-found',   'open found reports'],
        ['Pending Claims', (int)$stats['pending_claims'], 'ti-file-check', 'tone-custody', 'awaiting review'],
        ['Resolution Rate', $resolution_rate . '%',  'ti-percentage',   'tone-resolve', 'resolved vs all reports'],
    ];
    foreach ($metrics as [$label, $value, $icon, $tone, $desc]):
  ?>
  <div class="metric-card metric-card--<?= $tone ?>">
    <div class="metric-header">
      <span class="metric-label"><?= $label ?></span>
      <span class="metric-icon"><i class="ti <?= $icon ?>"></i></span>
    </div>
    <div class="metric-value"><?= is_string($value) ? $value : number_format((int)$value) ?></div>
    <div class="metric-desc"><?= $desc ?></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="quick-actions">
  <a href="<?= APP_URL ?>/admin/claims.php?status=pending" class="btn btn-ops btn-ops-sm"><i class="ti ti-file-text me-1"></i>All Claims</a>
  <a href="<?= APP_URL ?>/admin/return.php" class="btn btn-ops btn-ops-sm"><i class="ti ti-circle-check me-1"></i>Returns</a>
  <a href="<?= APP_URL ?>/admin/audit_log.php" class="btn btn-ops btn-ops-sm"><i class="ti ti-history me-1"></i>Audit Log</a>
  <a href="<?= APP_URL ?>/admin/export.php?type=open" class="btn btn-ops btn-ops-sm"><i class="ti ti-table-export me-1"></i>Export Items</a>
</div>

<!-- ── Analytics (Chart.js) ───────────────────────────────────── -->
<div class="analytics-section">
  <div class="analytics-section__intro">
    <h5 class="analytics-section__title">Platform Analytics</h5>
    <p class="analytics-section__desc">Report flow over the last 30 days, current volume by status, and where items are reported.</p>
  </div>
  <div class="analytics-grid">

    <!-- 30-day trend -->
    <div class="chart-panel chart-panel--tone-brand">
      <div class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-chart-line"></i></span>
          <div>
            <p class="chart-panel__title">Reports — Last 30 Days</p>
            <p class="chart-panel__subtitle">New lost vs found reports per day</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= array_sum($trend_lost) + array_sum($trend_found) ?> new</span>
      </div>
      <div class="chart-panel__body">
        <div class="chart-box">
          <canvas id="trendChart" aria-label="Daily lost and found reports"></canvas>
          <div class="chart-empty" id="trendChartEmpty" <?= $has_trend ? 'hidden' : '' ?>><i class="ti ti-chart-line"></i><p>No reports in the last 30 days.</p></div>
        </div>
      </div>
      <div class="chart-panel__legend">
        <span class="chart-legend-chip chart-legend-chip--lost"><span class="chart-legend-dot"></span>Lost</span>
        <span class="chart-legend-chip chart-legend-chip--found"><span class="chart-legend-dot"></span>Found</span>
      </div>
    </div>

    <!-- Status donut -->
    <div class="chart-panel chart-panel--tone-resolve">
      <div class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-chart-donut"></i></span>
          <div>
            <p class="chart-panel__title">Volume by Status</p>
            <p class="chart-panel__subtitle">All non-hidden reports</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= $resolution_rate ?>% resolved</span>
      </div>
      <div class="chart-panel__body">
        <div class="chart-box chart-box--donut">
          <canvas id="statusChart" aria-label="Reports by status"></canvas>
          <div class="chart-empty" id="statusChartEmpty" <?= $has_status ? 'hidden' : '' ?>><i class="ti ti-chart-donut"></i><p>No reports yet.</p></div>
        </div>
      </div>
    </div>

    <!-- Category breakdown -->
    <div class="chart-panel chart-panel--tone-found">
      <div class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-tags"></i></span>
          <div>
            <p class="chart-panel__title">Top Categories</p>
            <p class="chart-panel__subtitle">Reports by category</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= array_sum(array_column($cat_stats, 'n')) ?> reports</span>
      </div>
      <div class="chart-panel__body">
        <div class="chart-box">
          <canvas id="catChart" aria-label="Reports by category"></canvas>
          <div class="chart-empty" id="catChartEmpty" <?= $cat_stats ? 'hidden' : '' ?>><i class="ti ti-tags"></i><p>No reports yet.</p></div>
        </div>
      </div>
    </div>

    <!-- Location breakdown -->
    <div class="chart-panel chart-panel--tone-lost">
      <div class="chart-panel__header">
        <div class="chart-panel__title-wrap">
          <span class="chart-panel__icon"><i class="ti ti-map-pin"></i></span>
          <div>
            <p class="chart-panel__title">Top Locations</p>
            <p class="chart-panel__subtitle">Where items are reported</p>
          </div>
        </div>
        <span class="chart-panel__stat"><?= array_sum(array_column($loc_stats, 'n')) ?> reports</span>
      </div>
      <div class="chart-panel__body">
        <div class="chart-box">
          <canvas id="locChart" aria-label="Reports by location"></canvas>
          <div class="chart-empty" id="locChartEmpty" <?= $loc_stats ? 'hidden' : '' ?>><i class="ti ti-map-pin"></i><p>No reports yet.</p></div>
        </div>
      </div>
    </div>

  </div>
</div>

<div class="panel">
  <div class="panel-header">
    <span><i class="ti ti-file-check me-1"></i>Claims Awaiting Review<?= $has_appeals ? ' &middot; Appeals First' : '' ?></span>
    <span class="badge-ops badge-ops-pending"><?= count($pending_claims) ?></span>
  </div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
<thead><tr>
          <th>#</th><th>Item</th><th>Claimant</th><th class="d-none d-lg-table-cell">Reg No.</th><th>Proof</th><th class="d-none d-xl-table-cell">Verification</th><th>Score</th><th class="d-none d-xl-table-cell">Finder</th><th>Submitted</th><th class="text-end">Action</th>
        </tr></thead>
        <tbody>
        <?php foreach ($pending_claims as $cl): ?>
        <tr class="<?= $cl['status'] === 'appealed' ? 'table-info' : '' ?>">
          <td>
            <?= (int)$cl['id'] ?>
            <?php if ($cl['status'] === 'appealed'): ?><br><span class="badge-ops badge-ops-pending"><i class="ti ti-alert-triangle"></i> appeal</span><?php endif; ?>
            <?php if ((int)$cl['is_high_value'] === 1): ?><br><span class="badge-ops badge-ops-lost" title="High-value item — requires finder input"><i class="ti ti-diamond"></i> high-value</span><?php endif; ?>
          </td>
          <td>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$cl['item_id'] ?>"><?= e($cl['item_title']) ?></a>
            <span class="badge-ops <?= $cl['item_type'] === 'lost' ? 'badge-ops-lost' : 'badge-ops-found' ?> ms-1"><?= e($cl['item_type']) ?></span>
          </td>
          <td><?= e($cl['claimant_name']) ?><br><small class="text-muted"><?= e($cl['claimant_email']) ?></small></td>
          <td class="d-none d-lg-table-cell"><span class="text-muted" style="font-size:0.78rem"><?= e($cl['student_id'] ?? '—') ?></span></td>
          <td style="max-width:200px">
            <span class="d-inline-block text-truncate" style="max-width:170px" title="<?= e($cl['proof_description']) ?>"><?= e($cl['proof_description']) ?></span>
            <?php if ($cl['proof_image']): ?>
              <a href="<?= image_src('claims', $cl['proof_image']) ?>" target="_blank" class="small ms-1"><i class="ti ti-photo me-1"></i></a>
            <?php endif; ?>
          </td>
          <td style="max-width:240px" class="d-none d-xl-table-cell">
            <?php if (!empty($cl['q'])): ?>
              <?php foreach ($cl['q'] as $i => $qa): $aq = trim((string)($qa['q'] ?? '')); if ($aq === '') continue; ?>
                <div class="small mb-1">
                  <span class="text-muted">Q: <?= e($aq) ?></span><br>
                  <span class="fw-semibold">A: <?= e($cl['a'][$i] ?? '—') ?></span>
                  <span class="text-muted" title="Finder's expected answer"> <i class="ti ti-eye-off"></i><?= e($qa['a'] ?? '') ?></span>
                </div>
              <?php endforeach; ?>
              <div class="small text-muted">Finder's clue: <?= e(mb_strimwidth((string)$cl['finder_verification'], 0, 60, '…')) ?></div>
            <?php elseif (!empty($cl['finder_verification'])): ?>
              <span class="d-inline-block text-truncate" style="max-width:170px" title="<?= e($cl['finder_verification']) ?>"><i class="ti ti-key me-1"></i><?= e($cl['finder_verification']) ?></span>
            <?php else: ?>
              <span class="text-muted" style="font-size:0.78rem">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php $conf = (int)$cl['confidence_score']; ?>
            <span class="badge-ops <?= $conf >= 70 ? 'badge-ops-found' : ($conf >= 40 ? 'badge-ops-pending' : 'badge-ops-lost') ?>" title="Structured ownership answer match (0–100)">
              <?= $conf ?>%
            </span>
          </td>
          <td class="d-none d-xl-table-cell">
            <?php
              $op = $cl['finder_opinion'] ?? 'pending';
              $opBadge = match ($op) { 'confirm' => 'badge-ops-found', 'object' => 'badge-ops-lost', 'no_opinion' => 'badge-ops-pending', default => 'badge-ops-pending' };
              $opLabel = match ($op) { 'confirm' => 'Confirmed', 'object' => 'Objected', 'no_opinion' => 'No opinion', default => 'No response' };
            ?>
            <span class="badge-ops <?= $opBadge ?>"><?= $opLabel ?></span>
            <?php if (!empty($cl['finder_opinion_note'])): ?>
              <small class="d-block text-muted" style="font-size:0.72rem" title="<?= e($cl['finder_opinion_note']) ?>"><?= e(mb_strimwidth($cl['finder_opinion_note'], 0, 40, '…')) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?php $age = (int)($cl['age_days'] ?? 0); ?>
            <span class="badge-ops <?= $age > $sla_days ? 'badge-ops-lost' : 'badge-ops-pending' ?>" title="SLA: <?= (int)$sla_days ?> days">
              <?= $age ?>d<?= $age > $sla_days ? ' <i class="ti ti-alert-triangle"></i>' : '' ?>
            </span>
          </td>
          <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($cl['created_at']) ?></span></td>
          <td class="text-end text-nowrap">
            <div class="d-inline-flex gap-1">
              <?php if ($cl['status'] === 'appealed'): ?>
                <form method="POST" class="d-inline" data-confirm="Uphold this appeal and approve the claim?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                  <button type="submit" name="action" value="uphold_appeal" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> class="btn btn-ops btn-ops-sm btn-ops-review"><i class="ti ti-circle-check me-1"></i>Uphold</button>
                </form>
                <button class="btn btn-ops btn-ops-sm btn-ops-reject" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> data-bs-toggle="modal" data-bs-target="#appealDismiss<?= (int)$cl['id'] ?>"><i class="ti ti-circle-x me-1"></i>Dismiss</button>
                <div class="modal fade" id="appealDismiss<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
                  <div class="modal-dialog"><div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="dismiss_appeal">
                      <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Dismiss Appeal #<?= (int)$cl['id'] ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <p class="small text-muted">The rejection stands. Reason the claimant gave:</p>
                        <p class="small"><?= e($cl['appeal_reason'] ?? '—') ?></p>
                        <label class="form-label small">Note (shown to the claimant)</label>
                        <textarea name="appeal_note" rows="2" class="form-control form-control-sm admin-form-control" placeholder="e.g. Proof still does not match the recorded details"></textarea>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-reject">Dismiss Appeal</button>
                      </div>
                    </form>
                  </div></div>
                </div>
              <?php else: ?>
              <form method="POST" class="d-inline" data-confirm="Approve this claim and mark the item as claimed?">
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                <button type="submit" name="action" value="approve" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> class="btn btn-ops btn-ops-sm btn-ops-review"><i class="ti ti-circle-check me-1"></i>Approve</button>
              </form>
              <button class="btn btn-ops btn-ops-sm btn-ops-reject" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> data-bs-toggle="modal" data-bs-target="#rejectModal<?= (int)$cl['id'] ?>"><i class="ti ti-circle-x me-1"></i>Reject</button>

              <div class="modal fade" id="rejectModal<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="reject">
                      <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Reject Claim #<?= (int)$cl['id'] ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <label class="form-label small">Reason (shown to the claimant)</label>
                        <textarea name="reject_reason" rows="3" class="form-control form-control-sm admin-form-control" placeholder="e.g. Proof did not match the item details"></textarea>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-reject">Reject Claim</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($pending_claims)): ?>
          <tr><td colspan="10" class="text-center text-muted py-4 ops-empty"><i class="ti ti-circle-check"></i><p>No pending claims. 🎉</p></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="ops-grid">
  <div class="panel">
    <div class="panel-header"><span><i class="ti ti-pulse me-1"></i>Recent Activity</span></div>
    <div class="panel-body has-padding">
      <div class="ops-feed">
        <?php foreach ($recent_items as $ri): ?>
        <div class="ops-feed-item">
          <span class="feed-indicator <?= $ri['type'] === 'lost' ? 'feed-indicator-lost' : 'feed-indicator-found' ?>"></span>
          <span class="feed-content">
            <strong><?= e($ri['title']) ?></strong> <span class="text-muted">• <?= e(ucfirst($ri['type'])) ?> at <?= e($ri['loc_name']) ?> by <?= e($ri['reporter']) ?></span>
          </span>
          <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$ri['id'] ?>" class="btn btn-ops btn-ops-sm ms-2"><i class="ti ti-eye"></i></a>
        </div>
        <?php endforeach; ?>
        <?php if (empty($recent_items)): ?>
          <div class="ops-empty"><i class="ti ti-inbox"></i><p>No items reported yet.</p></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <span><i class="ti ti-users me-1"></i>Recent Users</span>
      <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-ops btn-ops-sm"><i class="ti ti-arrow-right me-1"></i></a>
    </div>
    <div class="panel-body">
      <table class="table ops-table">
        <tbody>
        <?php foreach ($recent_users as $ru): ?>
        <tr>
          <td>
            <?= e($ru['full_name']) ?><br>
            <small class="text-muted"><?= e($ru['email']) ?></small>
          </td>
          <td class="text-end">
            <span class="badge-ops <?= $ru['role'] === 'admin' ? 'badge-ops-lost' : ($ru['role'] === 'security' ? 'badge-ops-claimed' : 'badge-ops-open') ?>"><?= e($ru['role']) ?></span>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($recent_users)): ?>
          <tr><td class="text-center text-muted py-4">No users yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  function cssVar(name, fallback) {
    var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return v || fallback;
  }
  var textColor = cssVar('--bs-secondary-color', '#6c7a95');
  var gridColor = cssVar('--bs-border-color', 'rgba(31,56,100,0.1)');
  var lost      = cssVar('--tone-lost', '#f85149');
  var found     = cssVar('--tone-found', '#3fb950');
  var palette   = ['#58a6ff', '#3fb950', '#e3b341', '#bc8cff', '#f0883e', '#f85149', '#39c5cf', '#8b949e'];

  function makeChart(id, config) {
    var el = document.getElementById(id);
    if (!el || typeof Chart === 'undefined') return null;
    return new Chart(el.getContext('2d'), config);
  }

  function barConfig(rows) {
    return {
      type: 'bar',
      data: {
        labels: rows.map(function (d) { return d.name; }),
        datasets: [{
          data: rows.map(function (d) { return d.n; }),
          backgroundColor: palette.slice(0, rows.length),
          borderRadius: 6,
          maxBarThickness: 16
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { color: textColor, precision: 0 }, grid: { color: gridColor } },
          y: { ticks: { color: textColor, autoSkip: false }, grid: { display: false } }
        }
      }
    };
  }    document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart === 'undefined') return;

    if (<?= $has_trend ? 'true' : 'false' ?>) {
      makeChart('trendChart', {
        type: 'line',
        data: {
          labels: <?= json_encode($trend_labels, $JX) ?>,
          datasets: [
            { label: 'Lost',  data: <?= json_encode($trend_lost, $JX)  ?>, borderColor: lost,  backgroundColor: 'rgba(248,81,73,0.12)', fill: true, tension: 0.35, pointRadius: 0, borderWidth: 2 },
            { label: 'Found', data: <?= json_encode($trend_found, $JX) ?>, borderColor: found, backgroundColor: 'rgba(63,185,80,0.12)', fill: true, tension: 0.35, pointRadius: 0, borderWidth: 2 }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: { legend: { display: false } },
          scales: {
            x: { ticks: { color: textColor, maxTicksLimit: 10, maxRotation: 0 }, grid: { display: false } },
            y: { beginAtZero: true, ticks: { color: textColor, precision: 0 }, grid: { color: gridColor } }
          }
        }
      });
    }

    if (<?= $has_status ? 'true' : 'false' ?>) {
      makeChart('statusChart', {
        type: 'doughnut',
        data: {
          labels: <?= json_encode($status_labels, $JX) ?>,
          datasets: [{
            data: <?= json_encode($status_counts, $JX) ?>,
            backgroundColor: <?= json_encode($status_colors, $JX) ?>,
            borderWidth: 0,
            hoverOffset: 6
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '62%',
          plugins: {
            legend: { position: 'bottom', labels: { color: textColor, boxWidth: 10, padding: 12, font: { size: 11 } } }
          }
        }
      });
    }

    if (<?= $cat_stats ? 'true' : 'false' ?>) makeChart('catChart', barConfig(<?= json_encode($cat_stats, $JX) ?>));
    if (<?= $loc_stats ? 'true' : 'false' ?>) makeChart('locChart', barConfig(<?= json_encode($loc_stats, $JX) ?>));
  });
})();
</script>
<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
