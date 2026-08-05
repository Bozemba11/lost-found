<?php
// ============================================================
// admin/moderation.php — Item moderation queue
//
// Admins can hide spammy / duplicate / inappropriate reports from
// every public surface (browse, home, detail, stats, matching).
// Hidden items stay visible to the reporter (my_reports) and to
// admins, and can be unhidden at any time. Every toggle is
// written to the audit log.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin    = current_user();
$admin_id = (int)$admin['id'];

// ── Hide / unhide ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $itemId  = (int)($_POST['item_id'] ?? 0);
    $action  = $_POST['action'] ?? ''; // 'hide' | 'unhide'
    $visible = in_array($action, ['hide', 'unhide'], true) ? ($action === 'hide') : null;

    if ($itemId && $visible !== null) {
        $pdo->prepare('UPDATE items SET is_hidden=? WHERE id=?')->execute([$visible ? 1 : 0, $itemId]);
        invalidate_stats_cache();
        log_audit(
            $visible ? 'hide' : 'unhide',
            'item',
            $itemId,
            $visible ? 'Hidden from public listings (moderation)' : 'Made visible again (moderation)',
            $admin_id
        );
        set_flash('success', $visible ? "Item #{$itemId} hidden from public listings." : "Item #{$itemId} is visible again.");
    }
    header('Location: ' . APP_URL . '/admin/moderation.php?v=' . urlencode($_GET['v'] ?? 'all') . ($_GET['q'] ?? '' ? '&q=' . urlencode($_GET['q']) : ''));
    exit;
}

// ── Filters ─────────────────────────────────────────────────
$filter = in_array($_GET['v'] ?? '', ['hidden', 'visible'], true) ? $_GET['v'] : 'all';
$q      = sanitize($_GET['q'] ?? '');

$where  = [];
$params = [];
if ($filter === 'hidden') {
    $where[] = 'i.is_hidden = 1';
} elseif ($filter === 'visible') {
    $where[] = 'i.is_hidden = 0';
}
if ($q) {
    $where[] = '(i.title LIKE ? OR i.description LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    $params  = array_merge($params, ["%$q%", "%$q%", "%$q%", "%$q%"]);
}
$where_sql = $where ? implode(' AND ', $where) : '1';

$items = $pdo->prepare(
    "SELECT i.id, i.title, i.type, i.status, i.is_hidden, i.created_at,
            c.name AS cat_name, l.name AS loc_name,
            u.full_name AS reporter, u.email AS reporter_email
     FROM items i
     JOIN categories c ON c.id = i.category_id
     JOIN locations  l ON l.id = i.location_id
     JOIN users      u ON u.id = i.user_id
     WHERE $where_sql
     ORDER BY i.created_at DESC
     LIMIT 200"
);
$items->execute($params);
$items = $items->fetchAll();

$hidden_count = (int)$pdo->query('SELECT COUNT(*) FROM items WHERE is_hidden=1')->fetchColumn();
$total_count  = (int)$pdo->query('SELECT COUNT(*) FROM items')->fetchColumn();

$page_title    = 'Moderation Queue';
$page_subtitle = "$hidden_count hidden / $total_count total — hide spammy or duplicate reports from public listings.";
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <?php foreach (['all' => 'All', 'visible' => 'Visible', 'hidden' => 'Hidden'] as $val => $label): ?>
      <a href="?v=<?= $val ?><?= $q ? '&q=' . urlencode($q) : '' ?>" class="btn btn-ops btn-ops-sm <?= ($filter === $val) ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</div>

<form method="GET" class="d-flex gap-2 mb-3" novalidate>
  <input type="hidden" name="v" value="<?= e($filter) ?>">
  <input type="text" name="q" class="form-control form-control-sm admin-form-control admin-search-input" placeholder="Search title, description, reporter…" value="<?= e($q) ?>">
  <button class="btn btn-ops btn-ops-sm"><i class="ti ti-search"></i></button>
  <?php if ($q): ?><a href="?v=<?= e($filter) ?>" class="btn btn-ops btn-ops-sm"><i class="ti ti-x"></i></a><?php endif; ?>
</form>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>#</th><th>Item</th><th>Reporter</th><th>Type</th><th>Status</th><th>Category</th><th>Visibility</th><th>Reported</th><th class="text-end">Actions</th>
        </tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
        <tr style="<?= $it['is_hidden'] ? 'opacity:0.55' : '' ?>">
          <td><?= (int)$it['id'] ?></td>
          <td>
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$it['id'] ?>"><?= e($it['title']) ?></a>
            <?php if (!empty($it['description'])): ?>
              <br><small class="text-muted ops-cell-sub"><?= e(mb_strimwidth($it['description'], 0, 60, '…')) ?></small>
            <?php endif; ?>
          </td>
          <td><?= e($it['reporter']) ?><br><small class="text-muted" style="font-size:0.72rem"><?= e($it['reporter_email']) ?></small></td>
          <td><span class="badge-ops <?= $it['type'] === 'lost' ? 'badge-ops-lost' : 'badge-ops-found' ?>"><?= e($it['type']) ?></span></td>
          <td><span class="badge-ops badge-ops-<?= match ($it['status']) {
              'open' => 'open', 'in_custody' => 'claimed', 'claimed' => 'claimed',
              'resolved' => 'resolved', 'archived' => 'open',
          } ?>"><?= e(item_status_label($it['status'])) ?></span></td>
          <td><?= e($it['cat_name']) ?></td>
          <td>
            <span class="badge-ops <?= $it['is_hidden'] ? 'badge-ops-lost' : 'badge-ops-found' ?>">
              <?= $it['is_hidden'] ? 'Hidden' : 'Visible' ?>
            </span>
          </td>
          <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($it['created_at']) ?></span></td>
          <td class="text-end text-nowrap">
            <div class="d-inline-flex gap-1">
              <form method="POST" class="d-inline" data-confirm="<?= $it['is_hidden'] ? 'Make this item visible again?' : 'Hide this item from public listings?' ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                <button type="submit" name="action" value="<?= $it['is_hidden'] ? 'unhide' : 'hide' ?>"
                  class="btn btn-ops btn-ops-sm <?= $it['is_hidden'] ? 'btn-ops-review' : 'btn-ops-reject' ?>">
                  <i class="ti <?= $it['is_hidden'] ? 'ti-eye' : 'ti-eye-off' ?> me-1"></i><?= $it['is_hidden'] ? 'Unhide' : 'Hide' ?>
                </button>
              </form>
              <a href="<?= APP_URL ?>/pages/edit_report.php?id=<?= (int)$it['id'] ?>" class="btn btn-ops btn-ops-sm" title="Edit this report"><i class="ti ti-edit"></i></a>
              <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$it['id'] ?>" class="btn btn-ops btn-ops-sm" title="View"><i class="ti ti-eye"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($items)): ?>
          <tr><td colspan="9" class="text-center text-muted py-4 ops-empty"><i class="ti ti-shield-check"></i><p>No items<?= $filter === 'hidden' ? ' are currently hidden' : ' match your filters' ?>.</p></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
