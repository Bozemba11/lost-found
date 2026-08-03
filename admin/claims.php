<?php
// ============================================================
// admin/claims.php — Browse claim history, record admin notes
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    $claimId = (int)($_POST['claim_id'] ?? 0);

    if ($action === 'note' && $claimId) {
        $note = trim(sanitize($_POST['admin_note'] ?? ''));
        $pdo->prepare('UPDATE claims SET admin_note=? WHERE id=?')->execute([$note ?: null, $claimId]);
        log_audit('note', 'claim', $claimId, $note ?: 'Cleared admin note');
        set_flash('success', 'Admin note saved.');
        header('Location: ' . APP_URL . '/admin/claims.php?status=' . urlencode($_POST['status'] ?? '')); exit;
    }
}

$status = sanitize($_GET['status'] ?? '');
$where  = in_array($status, ['pending', 'approved', 'rejected'], true) ? 'WHERE cl.status=?' : 'WHERE 1=1';
$params = in_array($status, ['pending', 'approved', 'rejected'], true) ? [$status] : [];

$stmt = $pdo->prepare(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type,
            i.ownership_verification AS finder_verification,
            u.full_name AS claimant_name, u.email AS claimant_email, u.student_id,
            rv.full_name AS reviewed_by_name
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     LEFT JOIN users rv ON rv.id = cl.reviewed_by
     $where
     ORDER BY cl.created_at DESC"
);
$stmt->execute($params);
$claims = $stmt->fetchAll();

$page_title    = 'Claim History';
$page_subtitle = count($claims) . ' claims — review decisions, proof and admin notes.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $val => $label): ?>
      <a href="?status=<?= $val ?>" class="btn btn-ops btn-ops-sm <?= ($status === $val) ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>ID</th><th>Item</th><th>Claimant</th><th>Status</th><th>Proof</th><th>Finder's Clue</th><th>Ref</th><th>Admin Note</th><th>Submitted</th><th class="text-end"></th>
        </tr></thead>
        <tbody>
        <?php foreach ($claims as $cl): ?>
          <?php
            $badge = match ($cl['status']) {
                'approved' => 'badge-ops-found',
                'rejected' => 'badge-ops-lost',
                default   => 'badge-ops-pending',
            };
          ?>
          <tr>
            <td><?= (int)$cl['id'] ?></td>
            <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$cl['item_id'] ?>"><?= e($cl['item_title']) ?></a></td>
            <td><?= e($cl['claimant_name']) ?><br><small class="text-muted"><?= e($cl['claimant_email']) ?></small></td>
            <td><span class="badge-ops <?= $badge ?>"><?= ucfirst($cl['status']) ?></span></td>
            <td style="max-width:240px">
              <span class="d-inline-block text-truncate" style="max-width:210px" title="<?= e($cl['proof_description']) ?>"><?= e($cl['proof_description']) ?></span>
              <?php if ($cl['proof_image']): ?>
                <a href="<?= APP_URL ?>/uploads/claims/<?= e($cl['proof_image']) ?>" target="_blank" class="small ms-1"><i class="ti ti-photo me-1"></i></a>
              <?php endif; ?>
            </td>
            <td style="max-width:240px">
              <?php if (!empty($cl['finder_verification'])): ?>
                <span class="d-inline-block text-truncate" style="max-width:200px" title="<?= e($cl['finder_verification']) ?>"><i class="ti ti-key me-1"></i><?= e($cl['finder_verification']) ?></span>
              <?php else: ?>
                <span class="text-muted" style="font-size:0.78rem">—</span>
              <?php endif; ?>
            </td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= e($cl['reference_code'] ?? '—') ?></span></td>
            <td><span class="text-muted" style="font-size:0.78rem" title="<?= e($cl['admin_note'] ?? '') ?>"><?= e($cl['admin_note'] ? mb_strimwidth($cl['admin_note'], 0, 40, '…') : '—') ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($cl['created_at']) ?></span></td>
            <td class="text-end">
              <button class="btn btn-ops btn-ops-sm" data-bs-toggle="modal" data-bs-target="#noteModal<?= (int)$cl['id'] ?>" title="Edit admin note"><i class="ti ti-note"></i></button>

              <div class="modal fade" id="noteModal<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="note">
                      <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                      <input type="hidden" name="status" value="<?= e($status) ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Admin Note — Claim #<?= (int)$cl['id'] ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <textarea name="admin_note" rows="4" class="form-control form-control-sm admin-form-control" placeholder="Internal note about this claim…"><?= e($cl['admin_note'] ?? '') ?></textarea>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ops btn-ops-sm">Save Note</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($claims)): ?>
          <tr><td colspan="10" class="text-center text-muted py-4">No claims<?= $status ? ' with this status' : '' ?>.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>