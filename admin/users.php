<?php
// ============================================================
// admin/users.php — Manage users
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $target = (int)($_POST['user_id'] ?? 0);
    if ($target === $admin_id) { set_flash('error','Cannot modify your own account.'); }
    else {
        $action = $_POST['action'] ?? '';
        if ($action === 'toggle_active') {
            $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id=?")->execute([$target]);
            set_flash('success','User status updated.');
        } elseif ($action === 'change_role') {
            $new_role = $_POST['new_role'] ?? '';
            if (in_array($new_role, ['student','staff','security','admin'])) {
                $pdo->prepare("UPDATE users SET role=? WHERE id=?")->execute([$new_role, $target]);
                set_flash('success','User role updated.');
            }
        }
    }
    header("Location: " . APP_URL . "/admin/users.php"); exit;
}

$q    = sanitize($_GET['q'] ?? '');
$where = $q ? "WHERE full_name LIKE ? OR email LIKE ?" : "";
$params = $q ? ["%$q%", "%$q%"] : [];

// Paginated fetch — bounded queries so the page survives thousands of users.
$page_num = max(1, (int)($_GET['page'] ?? 1));
$per_page = 25;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM users $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

$pg = paginate($total, $page_num, $per_page);

$stmt = $pdo->prepare("SELECT * FROM users $where ORDER BY created_at DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$users = $stmt->fetchAll();

$page_title    = 'Users';
$page_subtitle = $total . ' registered users — manage roles and account status.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-ops"><i class="ti ti-arrow-left me-1"></i>Dashboard</a>
</div>

<form method="GET" class="d-flex gap-2 mb-3" novalidate>
  <input type="text" name="q" class="form-control form-control-sm admin-form-control admin-search-input" placeholder="Search name or email…" value="<?= e($q) ?>">
  <button class="btn btn-ops btn-ops-sm"><i class="ti ti-search"></i></button>
  <?php if ($q): ?><a href="?" class="btn btn-ops btn-ops-sm"><i class="ti ti-x"></i></a><?php endif; ?>
</form>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>Name</th><th>Email</th><th>Reg No.</th><th>Role</th><th>Status</th><th>Joined</th><th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
        <tr style="<?= !$u['is_active'] ? 'opacity:0.5' : '' ?>">
          <td><?= e($u['full_name']) ?></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= e($u['email']) ?></span></td>
          <td><span class="text-muted" style="font-size:0.78rem"><?= e($u['student_id'] ?? '—') ?></span></td>
          <td>
            <?php if ($u['id'] !== $admin_id): ?>
            <form method="POST" class="d-flex align-items-center gap-1">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="action" value="change_role">
              <select name="new_role" class="form-select form-select-sm admin-form-control admin-role-select" onchange="this.form.submit()">
                <?php foreach (['student','staff','security','admin'] as $r): ?>
                  <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
            <?php else: ?>
              <span class="badge-ops" style="background:rgba(56,139,253,0.15);color:#388bfd">Admin</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge-ops <?= $u['is_active'] ? 'badge-ops-found' : 'badge-ops-open' ?>">
              <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($u['created_at']) ?></span></td>
          <td>
            <?php if ($u['id'] !== $admin_id): ?>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="action" value="toggle_active">
              <button class="btn btn-ops btn-ops-sm" style="<?= $u['is_active'] ? 'border-color:rgba(248,81,73,0.3);color:#f85149' : 'border-color:rgba(63,185,80,0.3);color:#3fb950' ?>"
                data-confirm="<?= $u['is_active'] ? 'Deactivate?' : 'Activate?' ?>">
                <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
              </button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($pg['total_pages'] > 1): ?>
<?php $qs = http_build_query(array_filter(['q' => $q], static fn($v) => $v !== '' && $v !== null)); ?>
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
