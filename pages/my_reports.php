<?php
// ============================================================
// pages/my_reports.php — User's own reports and claims
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
$pdo = db();
$uid = $_SESSION['user_id'];

$my_items = $pdo->prepare("
    SELECT i.*, c.name AS cat_name, l.name AS loc_name
    FROM items i
    JOIN categories c ON c.id=i.category_id
    JOIN locations  l ON l.id=i.location_id
    WHERE i.user_id = ?
    ORDER BY i.created_at DESC
");
$my_items->execute([$uid]);
$my_items = $my_items->fetchAll();

$my_claims = $pdo->prepare("
    SELECT cl.*, i.title AS item_title, i.id AS item_id,
           i.contact_preference, i.contact_value
    FROM claims cl
    JOIN items i ON i.id = cl.item_id
    WHERE cl.claimant_id = ?
    ORDER BY cl.created_at DESC
");
$my_claims->execute([$uid]);
$my_claims = $my_claims->fetchAll();

$user_stats = $pdo->prepare("
    SELECT
      SUM(status='open' AND type='lost')   AS lost_open,
      SUM(status='open' AND type='found')  AS found_open,
      SUM(status='resolved')               AS resolved
    FROM items WHERE user_id = ?
");
$user_stats->execute([$uid]);
$user_stats = $user_stats->fetch() ?: ['lost_open' => 0, 'found_open' => 0, 'resolved' => 0];

$page_title = 'My Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5 class="mb-0"><i class="ti ti-clipboard-list me-1"></i>My Reports &amp; Claims</h5>
  <a href="<?= APP_URL ?>/pages/report_lost.php" class="btn btn-lost btn-sm me-1"><i class="ti ti-search-off me-1"></i>Report Lost</a>
  <a href="<?= APP_URL ?>/pages/report_found.php" class="btn btn-found btn-sm"><i class="ti ti-hand-grab me-1"></i>Report Found</a>
</div>

<section class="stats-summary stats-summary--personal mb-3" aria-labelledby="my-stats-heading">
  <div class="stats-summary__head">
    <h2 id="my-stats-heading" class="stats-summary__title">Your report summary</h2>
    <p class="stats-summary__hint">Your filed reports only</p>
  </div>
  <div class="stats-summary__grid">
    <article class="stats-summary__card stats-summary__card--lost">
      <div class="stats-summary__card-head">
        <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-alert-circle"></i></span>
        <span class="stats-summary__label">Open lost</span>
      </div>
      <div class="stats-summary__value"><?= (int)$user_stats['lost_open'] ?></div>
    </article>
    <article class="stats-summary__card stats-summary__card--found">
      <div class="stats-summary__card-head">
        <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-circle-check"></i></span>
        <span class="stats-summary__label">Open found</span>
      </div>
      <div class="stats-summary__value"><?= (int)$user_stats['found_open'] ?></div>
    </article>
    <article class="stats-summary__card stats-summary__card--resolve">
      <div class="stats-summary__card-head">
        <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-rosette"></i></span>
        <span class="stats-summary__label">Reunited</span>
      </div>
      <div class="stats-summary__value"><?= (int)$user_stats['resolved'] ?></div>
    </article>
  </div>
</section>

<!-- My Reports -->
<h6 class="text-muted mb-2">Items I Reported</h6>
<?php if (empty($my_items)): ?>
  <div class="text-center py-4 text-muted">
    <i class="ti ti-clipboard-list" style="font-size:36px"></i>
    <p class="mt-2">You haven't reported any items yet.</p>
    <a href="<?= APP_URL ?>/pages/report_lost.php" class="btn btn-lost btn-sm me-1"><i class="ti ti-search-off me-1"></i>Report Lost</a>
    <a href="<?= APP_URL ?>/pages/report_found.php" class="btn btn-found btn-sm"><i class="ti ti-hand-grab me-1"></i>Report Found</a>
  </div>
<?php else: ?>
<div class="table-responsive mb-4">
  <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>Title</th><th>Type</th><th>Category</th><th>Location</th><th>Date</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($my_items as $item): ?>
    <tr>
      <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
      <td><span class="badge bg-<?= item_type_color($item['type']) ?>"><?= $item['type'] ?></span></td>
      <td><?= e($item['cat_name']) ?></td>
      <td><?= e($item['loc_name']) ?></td>
      <td><?= fmt_date($item['date_occurred']) ?></td>
      <td><span class="badge bg-<?= item_status_color($item['status']) ?>"><?= $item['status'] ?></span></td>
      <td class="text-nowrap">
        <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-primary me-1"><i class="ti ti-eye"></i></a>
        <a href="<?= APP_URL ?>/pages/edit_report.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="ti ti-edit"></i></a>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- My Claims -->
<h6 class="text-muted mb-2">Claims I Submitted</h6>
<?php if (empty($my_claims)): ?>
  <div class="text-center py-4 text-muted">
    <i class="ti ti-file-check" style="font-size:36px"></i>
    <p class="mt-2">You haven't submitted any claims yet.</p>
  </div>
<?php else: ?>
<div class="table-responsive">
  <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>Item Claimed</th><th>Status</th><th>Reference Code</th><th>Date</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($my_claims as $cl): ?>
    <tr>
      <td>
        <div><?= e($cl['item_title']) ?></div>
        <?php if ($cl['status'] === 'approved' && $cl['contact_preference']): ?>
          <?php
            $pref_labels = [
              'phone' => ['Phone', 'phone'],
              'email' => ['Email', 'mail'],
            ];
            $cp = $pref_labels[$cl['contact_preference']] ?? ['Phone', 'phone'];
          ?>
          <div class="small text-success mt-1">
            <i class="ti ti-<?= $cp[1] ?> me-1"></i>
            <?= e($cl['contact_value'] ? "{$cp[0]}: {$cl['contact_value']}" : $cp[0]) ?>
          </div>
        <?php endif; ?>
      </td>
      <td>
        <span class="badge bg-<?= claim_status_color($cl['status']) ?>">
          <?= ucfirst($cl['status']) ?>
        </span>
      </td>
      <td><?= $cl['reference_code'] ? '<strong>'.e($cl['reference_code']).'</strong>' : '—' ?></td>
      <td><?= fmt_date($cl['created_at']) ?></td>
      <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $cl['item_id'] ?>" class="btn btn-sm btn-outline-secondary">View Item</a></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
