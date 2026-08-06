<?php
// ============================================================
// admin/audit_log.php — Immutable trail of admin actions
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo = db();

$action = sanitize($_GET['action'] ?? '');
$actions = ['create', 'update', 'delete', 'approve', 'reject', 'note', 'return', 'login',
            'appeal', 'appeal_dismiss', 'finder_opinion', 'blocked_conflict', 'blocked_objection', 'custody'];

$where  = '';
$params = [];
if ($action !== '' && in_array($action, $actions, true)) {
    $where  = 'WHERE a.action=?';
    $params = [$action];
} elseif ($action !== '') {
    $action = '';
}

$page_num = max(1, (int)($_GET['page'] ?? 1));
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_log a $where");
$cnt_stmt->execute($params);
$total = (int)$cnt_stmt->fetchColumn();
$pg    = paginate($total, $page_num, 50);

$stmt = $pdo->prepare(
    "SELECT a.*, u.full_name AS actor_name
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.user_id
     $where
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$entries = $stmt->fetchAll();

$page_title    = 'Audit Log';
$page_subtitle = $total . ' recorded actions — an immutable trail of admin activity.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="?" class="btn btn-ops btn-ops-sm <?= $action === '' ? 'active' : '' ?>">All</a>
    <?php foreach ($actions as $a): ?>
      <a href="?action=<?= e($a) ?>" class="btn btn-ops btn-ops-sm <?= $action === $a ? 'active' : '' ?>"><?= ucfirst($a) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>ID</th><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($entries as $en): ?>
        <tr>
          <td><?= (int)$en['id'] ?></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= fmt_date($en['created_at']) ?></span></td>
          <td><?= $en['actor_name'] ? e($en['actor_name']) : '<span class="text-muted">system</span>' ?></td>
          <td>
            <span class="badge-ops <?= in_array($en['action'], ['delete', 'reject', 'dismiss_appeal', 'blocked_conflict', 'blocked_objection'], true) ? 'badge-ops-lost' : (in_array($en['action'], ['create', 'approve', 'finder_opinion'], true) ? 'badge-ops-found' : 'badge-ops-open') ?>">
              <?= e($en['action']) ?>
            </span>
          </td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= e($en['entity_type']) ?> #<?= (int)$en['entity_id'] ?></span></td>
          <td style="max-width:320px"><span class="d-inline-block text-truncate" style="max-width:300px" title="<?= e($en['details'] ?? '') ?>"><?= e($en['details'] ?? '—') ?></span></td>
          <td><span class="text-muted" style="font-size:0.75rem"><?= e($en['ip_address'] ?? '—') ?></span></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($entries)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4 ops-empty"><i class="ti ti-history"></i><p>No audit entries<?= $action ? ' for this action' : '' ?> yet.</p></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pg['total_pages'] > 1): ?>
    <div class="p-3 d-flex justify-content-center gap-1">
      <?php for ($p = 1; $p <= $pg['total_pages']; $p++): ?>
        <a href="?action=<?= e($action) ?>&page=<?= $p ?>" class="btn btn-ops btn-ops-sm <?= $p === $pg['page'] ? 'active' : '' ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
