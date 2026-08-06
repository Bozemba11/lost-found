<?php
// ============================================================
// admin/return.php — Finalize item returns (resolution)
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

require_role('admin');
$pdo      = db();
$admin    = current_user();
$admin_id = (int)$admin['id'];

// ── Mark an item as returned / resolved ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $itemId = (int)($_POST['item_id'] ?? 0);

    if ($itemId) {
        try {
            $item = $pdo->prepare(
                "SELECT i.*, u.email AS finder_email, u.full_name AS finder_name
                 FROM items i JOIN users u ON u.id = i.user_id
                 WHERE i.id=? AND i.status IN ('claimed','in_custody')"
            );
            $item->execute([$itemId]);
            $i = $item->fetch();

            if ($i) {
                $note = trim(sanitize($_POST['returned_note'] ?? ''));

                // Who physically collected the item? An approved claimant is
                // the natural recipient; an unclaimed custody item MUST have
                // a recipient recorded, otherwise we resolve an item with no
                // record of who took it.
                $claimant = $pdo->prepare(
                    "SELECT cl.claimant_id, u.email, u.full_name
                     FROM claims cl JOIN users u ON u.id = cl.claimant_id
                     WHERE cl.item_id=? AND cl.status='approved' LIMIT 1"
                );
                $claimant->execute([$itemId]);
                $ca = $claimant->fetch();

                $returnedTo = $ca ? $ca['full_name'] : trim(sanitize($_POST['returned_to'] ?? ''));
                if ($returnedTo === '') {
                    set_flash('error', "Item #{$itemId} has no approved claimant — enter who collected the item before resolving it.");
                    header('Location: ' . APP_URL . '/admin/return.php');
                    exit;
                }

                $img = null;
                if (!empty($_FILES['returned_image']['name'])) {
                    $img = upload_image($_FILES['returned_image'], UPLOAD_ITEMS);
                }

                $pdo->prepare(
                    "UPDATE items SET status='resolved', returned_at=NOW(), returned_to=?, returned_note=?, returned_image_path=? WHERE id=?"
                )->execute([$returnedTo, $note ?: null, $img, $itemId]);
                invalidate_stats_cache();

                // Notify the finder (owner) — resolved
                add_notification($i['user_id'],
                    "Your found item '{$i['title']}' has been returned and marked as resolved. Thank you!",
                    '/pages/item_detail.php?id=' . $itemId, 'claims_updates');
                if (check_email_pref($i['user_id'], 'claims_updates')) {
                    notify_resolved($i['finder_email'], $i['finder_name'], $i['title'], $itemId);
                }

                // Notify the approved claimant — collected
                if ($ca) {
                    add_notification($ca['claimant_id'],
                        "Your claim for '{$i['title']}' has been finalized — the item has been returned.",
                        '/pages/item_detail.php?id=' . $itemId, 'claims_updates');
                    if (check_email_pref($ca['claimant_id'], 'claims_updates')) {
                        notify_resolved($ca['email'], $ca['full_name'], $i['title'], $itemId);
                    }
                }

                log_audit('return', 'item', $itemId, "Returned to: {$returnedTo}" . ($note ? " — {$note}" : ''), $admin_id);
                set_flash('success', "Item #{$itemId} marked as returned (resolved) to {$returnedTo}.");
            } else {
                set_flash('error', 'Item not found or not awaiting return.');
            }
        } catch (PDOException $e) {
            log_exception($e);
            set_flash('error', 'Something went wrong while processing the return.');
        }
        header('Location: ' . APP_URL . '/admin/return.php');
        exit;
    }
}

// Items awaiting return (claimed) + recently resolved
$awaiting = $pdo->query(
    "     SELECT i.id, i.title, i.type, i.status,
            u.full_name AS finder_name, u.email AS finder_email,
            cl.claimant_id, clu.full_name AS claimant_name, cl.reference_code, cl.id AS claim_id
     FROM items i
     JOIN users u ON u.id = i.user_id
     LEFT JOIN claims cl ON cl.item_id = i.id AND cl.status='approved'
     LEFT JOIN users clu ON clu.id = cl.claimant_id
     WHERE i.status IN ('claimed','in_custody')
     ORDER BY i.updated_at DESC"
)->fetchAll();

$recent_resolved = $pdo->query(
    "SELECT i.id, i.title, i.type, i.status, i.returned_at, i.returned_to, i.returned_note, i.returned_image_path
     FROM items i
     WHERE i.status='resolved' AND i.returned_at IS NOT NULL
     ORDER BY i.returned_at DESC LIMIT 10"
)->fetchAll();

$page_title    = 'Returns';
$page_subtitle = count($awaiting) . ' item(s) awaiting return — record the handover to mark them resolved.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-ops"><i class="ti ti-arrow-left me-1"></i>Dashboard</a>
</div>

<div class="panel">
  <div class="panel-header"><span><i class="ti ti-circle-check me-1"></i>Awaiting Return</span></div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>Item</th><th>Finder</th><th>Claimant</th><th>Ref Code</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php foreach ($awaiting as $it): ?>
        <tr>
          <td>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$it['id'] ?>"><?= e($it['title']) ?></a>
            <span class="badge-ops <?= $it['status'] === 'in_custody' ? 'badge-ops-open' : 'badge-ops-claimed' ?> ms-1"><?= e(item_status_label($it['status'])) ?></span>
          </td>
          <td><?= e($it['finder_name']) ?></td>
          <td><?= $it['claimant_name'] ? e($it['claimant_name']) : '<span class="text-muted">—</span>' ?></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= e($it['reference_code'] ?? '—') ?></span></td>
          <td class="text-end">
            <?php if (!empty($it['claim_id']) && !empty($it['reference_code'])): ?>
              <a href="<?= APP_URL ?>/pages/claim_receipt.php?id=<?= (int)$it['claim_id'] ?>" class="btn btn-ops btn-ops-sm" title="View receipt (PDF)">
                <i class="ti ti-file-download me-1"></i>Receipt
              </a>
            <?php endif; ?>
            <button class="btn btn-ops btn-ops-sm btn-ops-resolve" data-bs-toggle="modal" data-bs-target="#returnModal<?= (int)$it['id'] ?>">
              <i class="ti ti-check me-1"></i>Mark Returned
            </button>

            <div class="modal fade" id="returnModal<?= (int)$it['id'] ?>" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog">
                <div class="modal-content">
                  <form method="POST" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                    <div class="modal-header">
                      <h5 class="modal-title">Mark Item Returned</h5>
                      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                      <p class="small text-muted">Confirm that <strong><?= e($it['title']) ?></strong> was handed back.</p>
                      <?php if ($it['claimant_name']): ?>
                        <input type="hidden" name="returned_to" value="<?= e($it['claimant_name']) ?>">
                        <p class="small mb-3">Returning to <strong><?= e($it['claimant_name']) ?></strong><?php if ($it['reference_code']): ?> <span class="text-muted">(Ref: <?= e($it['reference_code']) ?>)</span><?php endif; ?></p>
                      <?php else: ?>
                        <div class="mb-3">
                          <label class="form-label small">Collected by (name) <span class="text-danger">*</span></label>
                          <input type="text" name="returned_to" class="form-control form-control-sm admin-form-control" required
                            placeholder="e.g. John Doe — Student ID 12345" value="<?= e($_POST['returned_to'] ?? '') ?>">
                          <div class="form-text small text-warning">This item has no approved claimant — record who physically collected it.</div>
                        </div>
                      <?php endif; ?>
                      <div class="mb-3">
                        <label class="form-label small">Return Photo <span class="text-muted">(optional)</span></label>
                        <input type="file" name="returned_image" class="form-control form-control-sm admin-form-control" accept="image/jpeg,image/png,image/webp">
                      </div>
                      <div class="mb-2">
                        <label class="form-label small">Return Note <span class="text-muted">(optional)</span></label>
                        <textarea name="returned_note" rows="3" class="form-control form-control-sm admin-form-control" placeholder="e.g. Collected by owner at Security Post, verified with ID"></textarea>
                      </div>
                    </div>
                    <div class="modal-footer">
                      <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                      <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-resolve">Confirm Return</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($awaiting)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4 ops-empty"><i class="ti ti-circle-check"></i><p>No items awaiting return.</p></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (!empty($recent_resolved)): ?>
<div class="panel">
  <div class="panel-header"><span><i class="ti ti-rosette me-1"></i>Recently Returned</span></div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>Item</th><th>Returned To</th><th>Returned At</th><th>Note</th><th>Photo</th></tr></thead>
        <tbody>
        <?php foreach ($recent_resolved as $rr): ?>
        <tr>
          <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$rr['id'] ?>"><?= e($rr['title']) ?></a></td>
          <td><?= e($rr['returned_to'] ?? '—') ?></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= fmt_date($rr['returned_at']) ?></span></td>
          <td><?= e($rr['returned_note'] ?? '—') ?></td>
          <td>
            <?php if ($rr['returned_image_path']): ?>
              <a href="<?= image_src('items', $rr['returned_image_path']) ?>" target="_blank" class="small"><i class="ti ti-photo me-1"></i>view</a>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
