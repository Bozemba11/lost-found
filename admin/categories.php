<?php
// ============================================================
// admin/categories.php — Manage item categories
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim(sanitize($_POST['name'] ?? ''));
        $icon = trim(sanitize($_POST['icon'] ?? 'ti-box')) ?: 'ti-box';
        if ($name === '') {
            set_flash('error', 'Category name is required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (name, icon) VALUES (?,?)')->execute([$name, $icon]);
                log_audit('create', 'category', (int)$pdo->lastInsertId(), 'Created category: ' . $name);
                set_flash('success', 'Category added.');
            } catch (PDOException $e) {
                log_exception($e);
                set_flash('error', 'Category already exists or could not be created.');
            }
        }
    } elseif ($action === 'rename') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim(sanitize($_POST['name'] ?? ''));
        $icon = trim(sanitize($_POST['icon'] ?? '')) ?: 'ti-box';
        if ($id && $name !== '') {
            try {
                $pdo->prepare('UPDATE categories SET name=?, icon=? WHERE id=?')->execute([$name, $icon, $id]);
                log_audit('update', 'category', $id, "Renamed to: {$name}");
                set_flash('success', 'Category updated.');
            } catch (PDOException $e) {
                log_exception($e);
                set_flash('error', 'Could not update category (duplicate name?).');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $used = $pdo->prepare('SELECT COUNT(*) FROM items WHERE category_id=?');
        $used->execute([$id]);
        if ((int)$used->fetchColumn() > 0) {
            set_flash('error', 'Cannot delete: this category is used by one or more items.');
        } else {
            $name = $pdo->prepare('SELECT name FROM categories WHERE id=?');
            $name->execute([$id]);
            if ($n = $name->fetchColumn()) {
                $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$id]);
                log_audit('delete', 'category', $id, 'Deleted category: ' . $n);
                set_flash('success', 'Category deleted.');
            }
        }
    }
    header('Location: ' . APP_URL . '/admin/categories.php'); exit;
}

$categories = $pdo->query(
    "SELECT c.id, c.name, c.icon,
            (SELECT COUNT(*) FROM items i WHERE i.category_id = c.id) AS item_count
     FROM categories c ORDER BY c.name ASC"
)->fetchAll();

$page_title    = 'Categories';
$page_subtitle = count($categories) . ' categories — rename or remove them (only unused ones).';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-ops"><i class="ti ti-arrow-left me-1"></i>Dashboard</a>
</div>

<div class="panel mb-4">
  <div class="panel-header"><i class="ti ti-plus me-1"></i>Add Category</div>
  <div class="panel-body">
    <form method="POST" class="row g-2 align-items-center" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="col-md-5">
        <input type="text" name="name" class="form-control form-control-sm admin-form-control" placeholder="Category name (e.g. Electronics)" required>
      </div>
      <div class="col-md-5">
        <input type="text" name="icon" class="form-control form-control-sm admin-form-control" placeholder="Tabler icon (e.g. ti-device-laptop)" value="ti-box">
      </div>
      <div class="col-md-2 d-grid">
        <button class="btn btn-ops btn-ops-sm"><i class="ti ti-plus me-1"></i>Add</button>
      </div>
    </form>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>Icon</th><th>Name</th><th>Items</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
          <tr>
            <td><i class="ti <?= e($c['icon']) ?>"></i></td>
            <td><?= e($c['name']) ?></td>
            <td><?= (int)$c['item_count'] ?></td>
            <td class="text-end text-nowrap">
              <div class="d-flex justify-content-end gap-1">
                <button class="btn btn-ops btn-ops-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$c['id'] ?>"><i class="ti ti-pencil"></i></button>
                <form method="POST" class="d-inline" data-confirm="Delete this category?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button class="btn btn-ops btn-ops-sm" style="border-color:rgba(248,81,73,0.3);color:#f85149"><i class="ti ti-trash"></i></button>
                </form>
              </div>

              <div class="modal fade" id="editModal<?= (int)$c['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="rename">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Edit Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body" style="display:grid;gap:.75rem">
                        <input type="text" name="name" class="form-control form-control-sm admin-form-control" value="<?= e($c['name']) ?>" required>
                        <input type="text" name="icon" class="form-control form-control-sm admin-form-control" placeholder="Tabler icon" value="<?= e($c['icon']) ?>">
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-ops btn-ops-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ops btn-ops-sm">Save</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($categories)): ?>
          <tr><td colspan="4" class="text-center text-muted py-4">No categories yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>