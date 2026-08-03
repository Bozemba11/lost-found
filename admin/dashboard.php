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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action  = $_POST['action'] ?? '';
    $claimId = (int)($_POST['claim_id'] ?? 0);

    if ($claimId) {
        $claim = $pdo->prepare(
            "SELECT cl.*, i.title AS item_title, i.user_id AS finder_id,
                    u.email AS claimant_email, u.full_name AS claimant_name
             FROM claims cl
             JOIN items i ON i.id = cl.item_id
             JOIN users u ON u.id = cl.claimant_id
             WHERE cl.id=? AND cl.status='pending'"
        );
        $claim->execute([$claimId]);
        $c = $claim->fetch();

        if ($c) {
            try {
                if ($action === 'approve') {
                    $ref = generate_ref();
                    $pdo->prepare("UPDATE claims SET status='approved', reference_code=?, reviewed_by=?, reviewed_at=NOW() WHERE id=?")
                        ->execute([$ref, $admin_id, $claimId]);
                    $pdo->prepare("UPDATE items SET status='claimed' WHERE id=? AND status IN ('open','in_custody')")
                        ->execute([$c['item_id']]);

                    // In-app notifications
                    add_notification($c['claimant_id'],
                        "Your claim for '{$c['item_title']}' has been approved. Reference code: {$ref}",
                        '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');
                    add_notification($c['finder_id'],
                        "A claim for your found item '{$c['item_title']}' was approved and the item is now claimed.",
                        '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');

                    // Email + WhatsApp (channels skip gracefully when not configured)
                    require_once __DIR__ . '/../includes/notifier.php';
                    notify_all_claim_approved($c['claimant_id'], $c['claimant_email'], $c['claimant_name'], $c['item_title'], $ref);

                    log_audit('approve', 'claim', $claimId, 'Approved. Reference: ' . $ref, $admin_id);
                    set_flash('success', "Claim #{$claimId} approved. Reference: {$ref}");
                } elseif ($action === 'reject') {
                    $reason = trim(sanitize($_POST['reject_reason'] ?? ''));
                    $pdo->prepare("UPDATE claims SET status='rejected', reject_reason=?, reviewed_by=?, reviewed_at=NOW() WHERE id=?")
                        ->execute([$reason ?: null, $admin_id, $claimId]);

                    add_notification($c['claimant_id'],
                        "Your claim for '{$c['item_title']}' was not approved." . ($reason ? " Reason: {$reason}" : ''),
                        '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');

                    require_once __DIR__ . '/../includes/notifier.php';
                    notify_all_claim_rejected($c['claimant_id'], $c['claimant_email'], $c['claimant_name'], $c['item_title'], $reason ?: 'No reason given');

                    log_audit('reject', 'claim', $claimId, $reason ?: 'Rejected without reason', $admin_id);
                    set_flash('success', "Claim #{$claimId} rejected.");
                }
            } catch (PDOException $e) {
                log_exception($e);
                set_flash('error', 'Something went wrong while processing the claim.');
            }
        } else {
            set_flash('error', 'Claim not found or already processed.');
        }
        header('Location: ' . APP_URL . '/admin/dashboard.php');
        exit;
    }
}

$stats = get_item_stats();

$pending_claims = $pdo->query(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type,
            i.ownership_verification AS finder_verification,
            u.full_name AS claimant_name, u.email AS claimant_email, u.student_id
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     WHERE cl.status='pending'
     ORDER BY cl.created_at ASC"
)->fetchAll();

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
  <span class="status-bar-text">Operations live — <strong><?= (int)$stats['pending_claims'] ?> claim<?= $stats['pending_claims'] == 1 ? '' : 's' ?></strong> awaiting review</span>
</div>

<?php if (!(SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '')): ?>
<div class="alert alert-warning py-2 mb-3">
  <i class="ti ti-alert-triangle me-1"></i><strong>Email notifications are disabled.</strong>
  SMTP is not configured (SMTP_HOST / SMTP_USER / SMTP_PASS in your .env), so the claim, match
  and password-reset emails are written to <code>storage/logs/mail.log</code> instead of being
  delivered. In-app notifications are unaffected.
</div>
<?php endif; ?>

<div class="metric-row">
  <?php
    $metrics = [
        ['Open Lost',   (int)$stats['lost_open'],  'ti-alert-circle', 'tone-lost'],
        ['Open Found',  (int)$stats['found_open'], 'ti-box',          'tone-found'],
        ['Pending',     (int)$stats['pending_claims'], 'ti-file-check', 'tone-custody'],
        ['Resolved',    (int)$stats['resolved'],   'ti-rosette',      'tone-resolve'],
    ];
    foreach ($metrics as [$label, $value, $icon, $tone]):
  ?>
  <div class="metric-card metric-card--<?= $tone ?>">
    <div class="metric-header">
      <span class="metric-label"><?= $label ?></span>
      <span class="metric-icon"><i class="ti <?= $icon ?>"></i></span>
    </div>
    <div class="metric-value"><?= number_format($value) ?></div>
    <div class="metric-desc"><?= $label === 'Pending' ? 'claims to review' : 'items' ?></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="quick-actions">
  <a href="<?= APP_URL ?>/admin/claims.php?status=pending" class="btn btn-ops btn-ops-sm"><i class="ti ti-file-text me-1"></i>All Claims</a>
  <a href="<?= APP_URL ?>/admin/return.php" class="btn btn-ops btn-ops-sm"><i class="ti ti-circle-check me-1"></i>Returns</a>
  <a href="<?= APP_URL ?>/admin/audit_log.php" class="btn btn-ops btn-ops-sm"><i class="ti ti-history me-1"></i>Audit Log</a>
  <a href="<?= APP_URL ?>/admin/export.php?type=open" class="btn btn-ops btn-ops-sm"><i class="ti ti-table-export me-1"></i>Export Items</a>
</div>

<div class="panel">
  <div class="panel-header">
    <span><i class="ti ti-file-check me-1"></i>Pending Claims</span>
    <span class="badge-ops badge-ops-pending"><?= count($pending_claims) ?></span>
  </div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>#</th><th>Item</th><th>Claimant</th><th>Reg No.</th><th>Proof</th><th>Finder's Clue</th><th>Submitted</th><th class="text-end">Action</th>
        </tr></thead>
        <tbody>
        <?php foreach ($pending_claims as $cl): ?>
        <tr>
          <td><?= (int)$cl['id'] ?></td>
          <td>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$cl['item_id'] ?>"><?= e($cl['item_title']) ?></a>
            <span class="badge-ops <?= $cl['item_type'] === 'lost' ? 'badge-ops-lost' : 'badge-ops-found' ?> ms-1"><?= e($cl['item_type']) ?></span>
          </td>
          <td><?= e($cl['claimant_name']) ?><br><small class="text-muted"><?= e($cl['claimant_email']) ?></small></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= e($cl['student_id'] ?? '—') ?></span></td>
          <td style="max-width:240px">
            <span class="d-inline-block text-truncate" style="max-width:200px" title="<?= e($cl['proof_description']) ?>"><?= e($cl['proof_description']) ?></span>
            <?php if ($cl['proof_image']): ?>
              <a href="<?= APP_URL ?>/uploads/claims/<?= e($cl['proof_image']) ?>" target="_blank" class="small ms-1"><i class="ti ti-photo me-1"></i></a>
            <?php endif; ?>
          </td>
          <td style="max-width:240px">
            <?php if (!empty($cl['finder_verification'])): ?>
              <span class="d-inline-block text-truncate" style="max-width:200px" title="<?= e($cl['finder_verification']) ?>"><i class="ti ti-key me-1"></i><?= e($cl['finder_verification']) ?></span>
              <small class="d-block text-muted" style="font-size:0.72rem">Compare against the claimant's proof above.</small>
            <?php else: ?>
              <span class="text-muted" style="font-size:0.78rem">—</span>
            <?php endif; ?>
          </td>
          <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($cl['created_at']) ?></span></td>
          <td class="text-end text-nowrap">
            <div class="d-inline-flex gap-1">
              <form method="POST" class="d-inline" data-confirm="Approve this claim and mark the item as claimed?">
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                <button type="submit" name="action" value="approve" class="btn btn-ops btn-ops-sm btn-ops-review"><i class="ti ti-circle-check me-1"></i>Approve</button>
              </form>
              <button class="btn btn-ops btn-ops-sm btn-ops-reject" data-bs-toggle="modal" data-bs-target="#rejectModal<?= (int)$cl['id'] ?>"><i class="ti ti-circle-x me-1"></i>Reject</button>
            </div>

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
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($pending_claims)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4 ops-empty"><i class="ti ti-circle-check"></i><p>No pending claims. 🎉</p></td></tr>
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

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
