<?php
// ============================================================
// security/dashboard.php — Security staff dashboard
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mailer.php';

require_role('security');
$pdo = db();

// Handle custody intake and resolution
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
                add_notification($item_info['user_id'],
                    "The found item '{$item_info['title']}' has been moved to custody.",
                    "/pages/item_detail.php?id=$item_id",
                    'claims_updates'
                );
                $reporter = $pdo->prepare("SELECT email, full_name FROM users WHERE id=?");
                $reporter->execute([$item_info['user_id']]);
                $r = $reporter->fetch();
                if ($r && check_email_pref($item_info['user_id'], 'claims_updates')) {
                    notify_custody($r['email'], $r['full_name'], $item_info['title'], $item_id);
                }
            }
            set_flash('success', 'Item marked as in custody.');
        } catch (\PDOException $e) {
            log_exception($e);
            set_flash('error', 'Something went wrong.');
        }
        header("Location: " . APP_URL . "/security/dashboard.php"); exit;
    }

    if ($action === 'resolve') {
        try {
            $item_id = (int)($_POST['item_id'] ?? 0);
            $pdo->prepare("UPDATE items SET status='resolved' WHERE id=? AND status='claimed'")->execute([$item_id]);
            $item_row = $pdo->prepare("SELECT user_id, title FROM items WHERE id=?");
            $item_row->execute([$item_id]);
            $item_info = $item_row->fetch();
            if ($item_info) {
                add_notification($item_info['user_id'],
                    "Your item '{$item_info['title']}' has been marked as resolved.",
                    "/pages/item_detail.php?id=$item_id",
                    'claims_updates'
                );
                $reporter = $pdo->prepare("SELECT email, full_name FROM users WHERE id=?");
                $reporter->execute([$item_info['user_id']]);
                $r = $reporter->fetch();
                if ($r && check_email_pref($item_info['user_id'], 'claims_updates')) {
                    notify_resolved($r['email'], $r['full_name'], $item_info['title'], $item_id);
                }
            }
            $claimant_row = $pdo->prepare(
                "SELECT cl.claimant_id, u.email, u.full_name
                 FROM claims cl
                 JOIN users u ON u.id = cl.claimant_id
                 WHERE cl.item_id=? AND cl.status='approved'
                 LIMIT 1"
            );
            $claimant_row->execute([$item_id]);
            $claimant = $claimant_row->fetch();
            if ($claimant) {
                add_notification($claimant['claimant_id'],
                    "Your claim for this item has been finalized. Item marked as resolved.",
                    "/pages/item_detail.php?id=$item_id",
                    'claims_updates'
                );
            }
            set_flash('success', 'Item marked as resolved.');
        } catch (\PDOException $e) {
            log_exception($e);
            set_flash('error', 'Something went wrong. Please try again.');
        }
        header("Location: " . APP_URL . "/security/dashboard.php"); exit;
    }
}

$stats = get_item_stats();

$found_items = $pdo->query(
    "SELECT i.*, c.name AS cat_name, l.name AS loc_name, u.full_name AS reporter
     FROM items i
     JOIN categories c ON c.id=i.category_id
     JOIN locations  l ON l.id=i.location_id
     JOIN users      u ON u.id=i.user_id
     WHERE i.type='found' AND i.status='open'
     ORDER BY i.created_at DESC"
)->fetchAll();

$pending_claims = $pdo->query(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type,
            u.full_name AS claimant_name, u.student_id
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     WHERE cl.status = 'pending'
     ORDER BY cl.created_at ASC"
)->fetchAll();

$page_title = 'Security Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <div class="d-flex align-items-center gap-3">
    <img src="<?= APP_URL ?>/assets/images/aru-logo.jpg" alt="Ardhi University Logo" class="aru-logo-nav" style="height:40px;width:auto;">
    <div>
      <h4><i class="ti ti-shield me-1"></i>Security Dashboard</h4>
      <p class="text-muted small mb-0">Process incoming found items and track the custody workflow.</p>
    </div>
  </div>
  <a href="<?= APP_URL ?>/auth/logout.php" class="btn btn-sm btn-outline-secondary"><i class="ti ti-logout me-1"></i>Sign Out</a>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Open Found', count($found_items), 'success', 'ti-search'],
    ['Pending Claims', count($pending_claims), 'danger', 'ti-file-check'],
    ['Resolved', $stats['resolved'], 'primary', 'ti-rosette'],
  ] as [$label, $val, $color, $icon]): ?>
  <div class="col-md-4">
    <div class="card card-stat border-<?= $color ?> text-center py-3">
      <i class="ti <?= $icon ?> text-<?= $color ?>" style="font-size:32px"></i>
      <div class="display-6 fw-bold text-<?= $color ?>"><?= (int)$val ?></div>
      <div class="text-muted small"><?= $label ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="card shadow-sm mb-4" id="open-found-items">
  <div class="card-header bg-white fw-semibold">
    <i class="ti ti-box me-1"></i>Open Found Items — Move to Custody
    <span class="badge bg-success ms-1"><?= count($found_items) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr><th>Item</th><th>Category</th><th>Location</th><th>Reporter</th><th>Date</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($found_items as $item): ?>
      <tr>
        <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
        <td><?= e($item['cat_name']) ?></td>
        <td><?= e($item['loc_name']) ?></td>
        <td><?= e($item['reporter']) ?></td>
        <td><?= fmt_date($item['date_occurred']) ?></td>
        <td>
          <form method="POST" class="d-inline" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
            <button type="submit" name="action" value="mark_custody" class="btn btn-sm btn-warning"
              data-confirm="Mark this item as in custody?"><i class="ti ti-shield me-1"></i>In Custody</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (empty($found_items)): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">No open found items.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">
    <i class="ti ti-file-check me-1"></i>Pending Claims (View Only)
    <span class="badge bg-danger ms-1"><?= count($pending_claims) ?></span>
  </div>
  <div class="card-body p-3">
    <p class="small text-muted mb-3">Security staff can review claim details but approvals must be completed by an administrator.</p>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light"><tr>
          <th>Item</th><th>Claimant</th><th>Reg No.</th><th>Submitted</th><th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($pending_claims as $cl): ?>
        <tr>
          <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $cl['item_id'] ?>"><?= e($cl['item_title']) ?></a></td>
          <td><?= e($cl['claimant_name']) ?></td>
          <td><?= e($cl['student_id'] ?? '—') ?></td>
          <td><?= fmt_date($cl['created_at']) ?></td>
          <td><span class="badge bg-warning">Pending</span></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($pending_claims)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">No pending claims.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
