<?php
// ============================================================
// admin/claims.php — Browse claim history, record admin notes
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin_id = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    $claimId = (int)($_POST['claim_id'] ?? 0);

    if ($action === 'note' && $claimId) {
        $note = trim(sanitize($_POST['admin_note'] ?? ''));
        $pdo->prepare('UPDATE claims SET admin_note=? WHERE id=?')->execute([$note ?: null, $claimId]);
        log_audit('note', 'claim', $claimId, $note ?: 'Cleared admin note');
        set_flash('success', 'Admin note saved.');
        header('Location: ' . APP_URL . '/admin/claims.php?status=' . urlencode($_POST['status'] ?? '') . '&page=' . max(1, (int)($_POST['page'] ?? 1))); exit;
    }

    // Weakness 4 — appeal decisions.
    if ($claimId && in_array($action, ['uphold_appeal', 'dismiss_appeal'], true)) {
        $note = trim(sanitize($_POST['appeal_note'] ?? ''));
        $result = review_appeal($claimId, $action === 'uphold_appeal' ? 'uphold' : 'dismiss', $admin_id, $note);
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        header('Location: ' . APP_URL . '/admin/claims.php?status=appealed'); exit;
    }
}

$status = sanitize($_GET['status'] ?? '');
$allowed = ['pending', 'approved', 'rejected', 'appealed'];
$where  = in_array($status, $allowed, true) ? 'WHERE cl.status=?' : 'WHERE 1=1';
$params = in_array($status, $allowed, true) ? [$status] : [];

// Paginated fetch — bounded queries so the page survives thousands of claims.
$page_num = max(1, (int)($_GET['page'] ?? 1));
$per_page = 25;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM claims cl $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

$pg = paginate($total, $page_num, $per_page);

$stmt = $pdo->prepare(
    "SELECT cl.*, i.title AS item_title, i.type AS item_type, i.is_high_value,
            i.user_id,
            i.ownership_verification AS finder_verification,
            i.verification_questions AS finder_questions,
            u.full_name AS claimant_name, u.email AS claimant_email, u.student_id,
            rv.full_name AS reviewed_by_name
     FROM claims cl
     JOIN items i ON i.id = cl.item_id
     JOIN users u ON u.id = cl.claimant_id
     LEFT JOIN users rv ON rv.id = cl.reviewed_by
     $where
     ORDER BY cl.created_at DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$claims = $stmt->fetchAll();
$claims = array_map(static function (array $row) use ($admin_id): array {
    $row['is_conflict'] = ((int)$row['claimant_id'] === (int)$admin_id || (int)$row['user_id'] === (int)$admin_id);
    $row['q'] = is_array($q = json_decode((string)$row['finder_questions'], true)) ? array_values($q) : [];
    $row['a'] = is_array($a = json_decode((string)$row['verification_answers'], true)) ? array_values($a) : [];
    return $row;
}, $claims);

$page_title    = 'Claim History';
$page_subtitle = $total . ' claims — review decisions, proof and admin notes.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'appealed' => 'Appealed', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $val => $label): ?>
      <a href="?status=<?= $val ?>" class="btn btn-ops btn-ops-sm <?= ($status === $val) ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>ID</th><th>Item</th><th>Claimant</th><th>Status</th><th>Proof</th><th>Verification</th><th>Score</th><th>Finder</th><th>Admin Note</th><th>Submitted</th><th class="text-end"></th>
        </tr></thead>
        <tbody>
        <?php foreach ($claims as $cl): ?>
          <?php
            $badge = match ($cl['status']) {
                'approved' => 'badge-ops-found',
                'rejected' => 'badge-ops-lost',
                'appealed' => 'badge-ops-pending',
                default   => 'badge-ops-pending',
            };
          ?>
          <tr class="<?= $cl['status'] === 'appealed' ? 'table-info' : '' ?>">
            <td>
              <?= (int)$cl['id'] ?>
              <?php if ((int)$cl['is_high_value'] === 1): ?><div><span class="badge-ops badge-ops-lost">high-value</span></div><?php endif; ?>
            </td>
            <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$cl['item_id'] ?>"><?= e($cl['item_title']) ?></a></td>
            <td><?= e($cl['claimant_name']) ?><br><small class="text-muted"><?= e($cl['claimant_email']) ?></small></td>
            <td><span class="badge-ops <?= $badge ?>"><?= ucfirst($cl['status']) ?><?= $cl['status'] === 'appealed' ? ' <i class="ti ti-alert-triangle"></i>' : '' ?></span>
              <?php if ($cl['appeal_decision'] !== 'none'): ?>
                <br><small class="text-muted">appeal <?= e($cl['appeal_decision']) ?></small>
              <?php endif; ?>
              <?php if ($cl['status'] === 'rejected' && !empty($cl['appeal_reason'])): ?>
                <br><small class="text-info" title="<?= e($cl['appeal_reason']) ?>">appeal: <?= e(mb_strimwidth($cl['appeal_reason'], 0, 30, '…')) ?></small>
              <?php endif; ?>
            </td>
            <td style="max-width:200px">
              <span class="d-inline-block text-truncate" style="max-width:170px" title="<?= e($cl['proof_description']) ?>"><?= e($cl['proof_description']) ?></span>
              <?php if ($cl['proof_image']): ?>
                <a href="<?= image_src('claims', $cl['proof_image']) ?>" target="_blank" class="small ms-1"><i class="ti ti-photo me-1"></i></a>
              <?php endif; ?>
            </td>
            <td style="max-width:220px">
              <?php if (!empty($cl['q'])): foreach ($cl['q'] as $i => $qa): $aq = trim((string)($qa['q'] ?? '')); if ($aq === '') continue; ?>
                <div class="small">
                  <span class="text-muted">Q: <?= e($aq) ?></span><br>
                  <span class="fw-semibold">A: <?= e($cl['a'][$i] ?? '—') ?></span>
                  <span class="text-muted" title="Expected"><i class="ti ti-eye-off"></i><?= e($qa['a'] ?? '') ?></span>
                </div>
              <?php endforeach; endif; ?>
              <?php if (!empty($cl['finder_verification'])): ?>
                <small class="text-muted" title="<?= e($cl['finder_verification']) ?>">clue: <?= e(mb_strimwidth($cl['finder_verification'], 0, 50, '…')) ?></small>
              <?php endif; ?>
            </td>
            <td>
              <?php $conf = (int)$cl['confidence_score']; ?>
              <span class="badge-ops <?= $conf >= 70 ? 'badge-ops-found' : ($conf >= 40 ? 'badge-ops-pending' : 'badge-ops-lost') ?>"><?= $conf ?>%</span>
            </td>
            <td>
              <?php
                $op = $cl['finder_opinion'] ?? 'pending';
                $opBadge = match ($op) { 'confirm' => 'badge-ops-found', 'object' => 'badge-ops-lost', default => 'badge-ops-pending' };
                $opLabel = match ($op) { 'confirm' => 'Confirmed', 'object' => 'Objected', 'no_opinion' => 'No opinion', default => 'No response' };
              ?>
              <span class="badge-ops <?= $opBadge ?>"><?= $opLabel ?></span>
            </td>
            <td><span class="text-muted" style="font-size:0.78rem" title="<?= e($cl['admin_note'] ?? '') ?>"><?= e($cl['admin_note'] ? mb_strimwidth($cl['admin_note'], 0, 40, '…') : '—') ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($cl['created_at']) ?></span></td>
            <td class="text-end text-nowrap">
              <div class="d-inline-flex gap-1">
                <?php if ($cl['status'] === 'appealed'): ?>
                  <form method="POST" class="d-inline" data-confirm="Uphold this appeal and approve the claim?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="uphold_appeal">
                    <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                    <button type="submit" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim."' : '' ?> class="btn btn-ops btn-ops-sm btn-ops-review"><i class="ti ti-circle-check me-1"></i>Uphold</button>
                  </form>
                  <button class="btn btn-ops btn-ops-sm btn-ops-reject" <?= $cl['is_conflict'] ? 'disabled title="You are a party to this claim."' : '' ?> data-bs-toggle="modal" data-bs-target="#appealDismiss<?= (int)$cl['id'] ?>"><i class="ti ti-circle-x me-1"></i></button>
                <?php endif; ?>
                <button class="btn btn-ops btn-ops-sm" data-bs-toggle="modal" data-bs-target="#noteModal<?= (int)$cl['id'] ?>" title="Edit admin note"><i class="ti ti-note"></i></button>
              </div>

              <?php if ($cl['status'] === 'appealed'): ?>
              <div class="modal fade" id="appealDismiss<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="dismiss_appeal">
                      <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Dismiss Appeal #<?= (int)$cl['id'] ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <p class="small text-muted">Claimant's appeal reason:</p>
                        <p class="small"><?= e($cl['appeal_reason'] ?? '—') ?></p>
                        <label class="form-label small">Note (shown to the claimant)</label>
                        <textarea name="appeal_note" rows="2" class="form-control form-control-sm admin-form-control" placeholder="e.g. Proof still does not match the recorded details"></textarea>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-reject">Dismiss Appeal</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
              <?php endif; ?>

              <div class="modal fade" id="noteModal<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="note">
                      <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                      <input type="hidden" name="status" value="<?= e($status) ?>">
                      <input type="hidden" name="page" value="<?= (int)$pg['page'] ?>">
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
          <tr><td colspan="11" class="text-center text-muted py-4">No claims<?= $status ? ' with this status' : '' ?>.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($pg['total_pages'] > 1): ?>
<?php $qs = http_build_query(array_filter(['status' => $status], static fn($v) => $v !== '' && $v !== null)); ?>
<nav class="d-flex justify-content-between align-items-center mt-2 mb-3">
  <span class="text-muted" style="font-size:0.8rem">Page <?= $pg['page'] ?> of <?= $pg['total_pages'] ?></span>
  <ul class="pagination pagination-sm mb-0">
    <li class="page-item <?= $pg['page'] <= 1 ? 'disabled' : '' ?>">
      <a class="page-link" href="?<?= $qs ?>&page=<?= max(1, $pg['page'] - 1) ?>"><i class="ti ti-chevron-left"></i></a>
    </li>
    <?php for ($p = max(1, $pg['page'] - 2); $p <= min($pg['total_pages'], $pg['page'] + 2); $p++): ?>
      <li class="page-item <?= $p === $pg['page'] ? 'active' : '' ?>">
        <a class="page-link" href="?<?= $qs ?>&page=<?= $p ?>"><?= $p ?></a>
      </li>
    <?php endfor; ?>
    <li class="page-item <?= $pg['page'] >= $pg['total_pages'] ? 'disabled' : '' ?>">
      <a class="page-link" href="?<?= $qs ?>&page=<?= min($pg['total_pages'], $pg['page'] + 1) ?>"><i class="ti ti-chevron-right"></i></a>
    </li>
  </ul>
</nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>