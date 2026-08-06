<?php
// ============================================================
// security/dashboard.php — Security staff dashboard
//
// The security office is the intake authority: it takes found
// items into custody, reviews + approves/rejects claims (via the
// shared review_claim() helper so decisions match the admin
// panel exactly), and records the handover when items leave.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

require_role('security');
$pdo    = db();
$sec_id = (int)$_SESSION['user_id'];

// Handle custody intake, resolution and claim reviews
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_custody') {
        try {
            $item_id = (int)($_POST['item_id'] ?? 0);
            $pdo->prepare("UPDATE items SET status='in_custody' WHERE id=? AND status='open'")->execute([$item_id]);
            invalidate_stats_cache();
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
            log_audit('custody', 'item', $item_id, 'Moved to security custody', $sec_id);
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
            $note    = trim(sanitize($_POST['returned_note'] ?? ''));

            // Who collected the item? An approved claimant is the natural
            // recipient; an unclaimed custody item MUST record one.
            $claimant_row = $pdo->prepare(
                "SELECT cl.claimant_id, u.email, u.full_name
                 FROM claims cl
                 JOIN users u ON u.id = cl.claimant_id
                 WHERE cl.item_id=? AND cl.status='approved'
                 LIMIT 1"
            );
            $claimant_row->execute([$item_id]);
            $claimant = $claimant_row->fetch();

            $returnedTo = $claimant ? $claimant['full_name'] : trim(sanitize($_POST['returned_to'] ?? ''));
            if ($returnedTo === '') {
                set_flash('error', 'This item has no approved claimant — enter who collected it before resolving it.');
                header("Location: " . APP_URL . "/security/dashboard.php"); exit;
            }

            $pdo->prepare("UPDATE items SET status='resolved', returned_at=NOW(), returned_to=?, returned_note=? WHERE id=? AND status IN ('claimed','in_custody')")
                ->execute([$returnedTo, $note ?: null, $item_id]);
            invalidate_stats_cache();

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
            if ($claimant) {
                add_notification($claimant['claimant_id'],
                    "Your claim for this item has been finalized. Item marked as resolved.",
                    "/pages/item_detail.php?id=$item_id",
                    'claims_updates'
                );
            }
            log_audit('return', 'item', $item_id, "Returned to: {$returnedTo}" . ($note ? " — {$note}" : ''), $sec_id);
            set_flash('success', "Item marked as resolved (returned to {$returnedTo}).");
        } catch (\PDOException $e) {
            log_exception($e);
            set_flash('error', 'Something went wrong. Please try again.');
        }
        header("Location: " . APP_URL . "/security/dashboard.php"); exit;
    }

    // Claim reviews — same atomic path as the admin panel.
    if (in_array($action, ['approve', 'reject'], true)) {
        $claimId = (int)($_POST['claim_id'] ?? 0);
        if ($claimId) {
            $reason = trim(sanitize($_POST['reject_reason'] ?? ''));
            $result = review_claim($claimId, $action, $sec_id, $reason);
            set_flash($result['ok'] ? 'success' : 'error', $result['message']);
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

$custody_items = $pdo->query(
    "SELECT i.id, i.title, i.date_occurred, c.name AS cat_name, l.name AS loc_name,
            u.full_name AS reporter,
            clu.full_name AS claimant_name, cl.reference_code, cl.id AS claim_id
     FROM items i
     JOIN categories c ON c.id=i.category_id
     JOIN locations  l ON l.id=i.location_id
     JOIN users      u ON u.id=i.user_id
     LEFT JOIN claims cl ON cl.item_id = i.id AND cl.status='approved'
     LEFT JOIN users clu ON clu.id = cl.claimant_id
     WHERE i.type='found' AND i.status='in_custody'
     ORDER BY i.updated_at DESC"
)->fetchAll();

$pending_claims = $pdo->query(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type, i.is_high_value,
            i.user_id AS finder_id,
            i.ownership_verification AS finder_verification,
            i.verification_questions AS finder_questions,
            u.full_name AS claimant_name, u.email AS claimant_email, u.student_id
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     WHERE cl.status IN ('pending','appealed')
     ORDER BY FIELD(cl.status,'appealed','pending'), cl.created_at ASC"
)->fetchAll();
$pending_claims = array_map(static function (array $row) use ($sec_id): array {
    $row['is_conflict'] = ((int)$row['claimant_id'] === (int)$sec_id || (int)$row['finder_id'] === (int)$sec_id);
    $row['q'] = is_array($q = json_decode((string)$row['finder_questions'], true)) ? array_values($q) : [];
    $row['a'] = is_array($a = json_decode((string)$row['verification_answers'], true)) ? array_values($a) : [];
    return $row;
}, $pending_claims);

$page_title = 'Security Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <div class="d-flex align-items-center gap-3">
    <img src="<?= APP_URL ?>/assets/images/aru-logo.jpg" alt="Ardhi University Logo" class="aru-logo-nav" style="height:40px;width:auto;">
    <div>
      <h4><i class="ti ti-shield me-1"></i>Security Dashboard</h4>
      <p class="text-muted small mb-0">Process incoming found items, review claims and track the custody workflow.</p>
    </div>
  </div>
  <a href="<?= APP_URL ?>/auth/logout.php" class="btn btn-sm btn-outline-secondary"><i class="ti ti-logout me-1"></i>Sign Out</a>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Open Found', count($found_items), 'success', 'ti-search'],
    ['In Custody', count($custody_items), 'warning', 'ti-shield'],
    ['Pending Claims', count($pending_claims), 'danger', 'ti-file-check'],
    ['Resolved', $stats['resolved'], 'primary', 'ti-rosette'],
  ] as [$label, $val, $color, $icon]): ?>
  <div class="col-md-3">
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
        <tr><th>Item</th><th class="d-none d-md-table-cell">Category</th><th class="d-none d-md-table-cell">Location</th><th class="d-none d-lg-table-cell">Reporter</th><th class="d-none d-lg-table-cell">Date</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($found_items as $item): ?>
      <tr>
        <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
        <td class="d-none d-md-table-cell"><?= e($item['cat_name']) ?></td>
        <td class="d-none d-md-table-cell"><?= e($item['loc_name']) ?></td>
        <td class="d-none d-lg-table-cell"><?= e($item['reporter']) ?></td>
        <td class="d-none d-lg-table-cell"><?= fmt_date($item['date_occurred']) ?></td>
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
    <i class="ti ti-shield-lock me-1"></i>In Custody — Hand Over & Resolve
    <span class="badge bg-warning ms-1"><?= count($custody_items) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr><th>Item</th><th class="d-none d-md-table-cell">Category</th><th class="d-none d-md-table-cell">Location</th><th class="d-none d-lg-table-cell">Claimant</th><th class="d-none d-md-table-cell">Received</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($custody_items as $item): ?>
      <tr>
        <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
        <td class="d-none d-md-table-cell"><?= e($item['cat_name']) ?></td>
        <td class="d-none d-md-table-cell"><?= e($item['loc_name']) ?></td>
        <td class="d-none d-lg-table-cell">
          <?php if ($item['claimant_name']): ?>
            <?= e($item['claimant_name']) ?>
            <?php if ($item['reference_code']): ?><br><small class="text-muted">Ref: <?= e($item['reference_code']) ?></small><?php endif; ?>
          <?php else: ?>
            <span class="text-muted">— no approved claimant —</span>
          <?php endif; ?>
        </td>
        <td class="d-none d-md-table-cell"><?= fmt_date($item['date_occurred']) ?></td>
        <td>
          <?php if (!empty($item['claim_id']) && !empty($item['reference_code'])): ?>
            <a href="<?= APP_URL ?>/pages/claim_receipt.php?id=<?= (int)$item['claim_id'] ?>" class="btn btn-sm btn-outline-primary" title="View receipt (PDF)">
              <i class="ti ti-file-download me-1"></i>Receipt
            </a>
          <?php endif; ?>
          <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#resolveModal<?= (int)$item['id'] ?>">
            <i class="ti ti-circle-check me-1"></i>Mark Returned
          </button>

          <div class="modal fade" id="resolveModal<?= (int)$item['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST" novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="resolve">
                  <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Mark Returned — <?= e($item['title']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <?php if ($item['claimant_name']): ?>
                      <input type="hidden" name="returned_to" value="<?= e($item['claimant_name']) ?>">
                      <p class="small text-muted">Returning to <strong><?= e($item['claimant_name']) ?></strong><?php if ($item['reference_code']): ?> <span class="text-muted">(Ref: <?= e($item['reference_code']) ?>)</span><?php endif; ?></p>
                    <?php else: ?>
                      <div class="mb-3">
                        <label class="form-label small">Collected by (name) <span class="text-danger">*</span></label>
                        <input type="text" name="returned_to" class="form-control" required placeholder="e.g. John Doe — Student ID 12345">
                        <div class="form-text small text-warning">This item has no approved claimant — record who physically collected it.</div>
                      </div>
                    <?php endif; ?>
                    <div class="mb-2">
                      <label class="form-label small">Note <span class="text-muted">(optional)</span></label>
                      <textarea name="returned_note" rows="2" class="form-control" placeholder="Handover notes…"></textarea>
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Confirm Return</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (empty($custody_items)): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">No items in custody.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">
    <i class="ti ti-file-check me-1"></i>Pending Claims — Review
    <span class="badge bg-danger ms-1"><?= count($pending_claims) ?></span>
  </div>
  <div class="card-body p-3">
    <p class="small text-muted mb-3">Compare each claimant's proof and structured answers against the finder's ownership clue, then approve or reject. High-value items require the finder to have weighed in first. Approving marks the item as claimed and notifies both parties.</p>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light"><tr>
          <th>Item</th><th class="d-none d-md-table-cell">Claimant</th><th class="d-none d-lg-table-cell">Reg No.</th><th class="d-none d-xl-table-cell">Proof / Answers</th><th class="d-none d-xl-table-cell">Finder</th><th>Score</th><th class="d-none d-md-table-cell">Submitted</th><th class="text-end">Action</th>
        </tr></thead>
        <tbody>
        <?php foreach ($pending_claims as $cl): ?>
        <tr class="<?= $cl['status'] === 'appealed' ? 'table-info' : '' ?>">
          <td>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $cl['item_id'] ?>"><?= e($cl['item_title']) ?></a>
            <?php if ((int)$cl['is_high_value'] === 1): ?><span class="badge bg-danger ms-1" title="High-value item">high-value</span><?php endif; ?>
            <?php if ($cl['status'] === 'appealed'): ?><span class="badge bg-info ms-1">appeal</span><?php endif; ?>
          </td>
          <td class="d-none d-md-table-cell"><?= e($cl['claimant_name']) ?><br><small class="text-muted"><?= e($cl['claimant_email']) ?></small></td>
          <td class="d-none d-lg-table-cell"><?= e($cl['student_id'] ?? '—') ?></td>
          <td style="max-width:260px" class="d-none d-xl-table-cell">
            <span class="d-inline-block text-truncate" style="max-width:200px" title="<?= e($cl['proof_description']) ?>"><?= e($cl['proof_description']) ?></span>
            <?php if ($cl['proof_image']): ?>
              <a href="<?= image_src('claims', $cl['proof_image']) ?>" target="_blank" class="small ms-1"><i class="ti ti-photo me-1"></i></a>
            <?php endif; ?>
            <?php if (!empty($cl['q'])): foreach ($cl['q'] as $i => $qa): $aq = trim((string)($qa['q'] ?? '')); if ($aq === '') continue; ?>
              <div class="small mt-1">
                <span class="text-muted">Q: <?= e($aq) ?></span><br>
                <span class="fw-semibold">A: <?= e($cl['a'][$i] ?? '—') ?></span>
                <span class="text-muted" title="Finder's expected answer"><i class="ti ti-eye-off"></i><?= e($qa['a'] ?? '') ?></span>
              </div>
            <?php endforeach; endif; ?>
          </td>
          <td style="max-width:200px" class="d-none d-xl-table-cell">
            <?php
              $op = $cl['finder_opinion'] ?? 'pending';
              $opBadge = match ($op) { 'confirm' => 'success', 'object' => 'danger', default => 'secondary' };
              $opLabel = match ($op) { 'confirm' => 'Confirmed', 'object' => 'Objected', 'no_opinion' => 'No opinion', default => 'No response' };
            ?>
            <span class="badge bg-<?= $opBadge ?>"><?= $opLabel ?></span>
            <?php if (!empty($cl['finder_opinion_note'])): ?>
              <small class="d-block text-muted" title="<?= e($cl['finder_opinion_note']) ?>"><?= e(mb_strimwidth($cl['finder_opinion_note'], 0, 40, '…')) ?></small>
            <?php endif; ?>
            <?php if (!empty($cl['finder_verification'])): ?>
              <div class="small text-muted mt-1" title="<?= e($cl['finder_verification']) ?>"><i class="ti ti-key me-1"></i><?= e(mb_strimwidth($cl['finder_verification'], 0, 40, '…')) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php $conf = (int)$cl['confidence_score']; ?>
            <span class="badge bg-<?= $conf >= 70 ? 'success' : ($conf >= 40 ? 'warning' : 'danger') ?>"><?= $conf ?>%</span>
          </td>
          <td class="d-none d-md-table-cell"><?= fmt_date($cl['created_at']) ?></td>
          <td class="text-end text-nowrap">
            <div class="d-inline-flex gap-1">
              <form method="POST" class="d-inline" data-confirm="Approve this claim and mark the item as claimed?">
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                <button type="submit" name="action" value="approve" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> class="btn btn-sm btn-success"><i class="ti ti-circle-check me-1"></i>Approve</button>
              </form>
              <button class="btn btn-sm btn-outline-danger" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim — another reviewer must decide."' : '' ?> data-bs-toggle="modal" data-bs-target="#secRejectModal<?= (int)$cl['id'] ?>"><i class="ti ti-circle-x me-1"></i>Reject</button>
            </div>

            <div class="modal fade" id="secRejectModal<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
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
                      <textarea name="reject_reason" rows="3" class="form-control" placeholder="e.g. Proof did not match the item details"></textarea>
                    </div>
                    <div class="modal-footer">
                      <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                      <button type="submit" class="btn btn-danger btn-sm">Reject Claim</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($pending_claims)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No pending claims.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
