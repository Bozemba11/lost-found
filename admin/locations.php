<?php
// ============================================================
// admin/locations.php — Manage locations
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim(sanitize($_POST['name'] ?? ''));
        if ($name === '') {
            set_flash('error', 'Location name is required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO locations (name) VALUES (?)')->execute([$name]);
                log_audit('create', 'location', (int)$pdo->lastInsertId(), 'Created location: ' . $name);
                set_flash('success', 'Location added.');
            } catch (PDOException $e) {
                log_exception($e);
                set_flash('error', 'Location already exists or could not be created.');
            }
        }
    } elseif ($action === 'rename') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim(sanitize($_POST['name'] ?? ''));
        if ($id && $name !== '') {
            try {
                $pdo->prepare('UPDATE locations SET name=? WHERE id=?')->execute([$name, $id]);
                log_audit('update', 'location', $id, "Renamed to: {$name}");
                set_flash('success', 'Location updated.');
            } catch (PDOException $e) {
                log_exception($e);
                set_flash('error', 'Could not update location (duplicate name?).');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $used = $pdo->prepare('SELECT COUNT(*) FROM items WHERE location_id=?');
        $used->execute([$id]);
        if ((int)$used->fetchColumn() > 0) {
            set_flash('error', 'Cannot delete: this location is used by one or more items.');
        } else {
            $name = $pdo->prepare('SELECT name FROM locations WHERE id=?');
            $name->execute([$id]);
            if ($n = $name->fetchColumn()) {
                $pdo->prepare('DELETE FROM locations WHERE id=?')->execute([$id]);
                log_audit('delete', 'location', $id, 'Deleted location: ' . $n);
                set_flash('success', 'Location deleted.');
            }
        }
    }
    header('Location: ' . APP_URL . '/admin/locations.php'); exit;
}

$locations = $pdo->query(
    "SELECT l.id, l.name,
            (SELECT COUNT(*) FROM items i WHERE i.location_id = l.id) AS item_count
     FROM locations l ORDER BY l.name ASC"
)->fetchAll();

$page_title    = 'Locations';
$page_subtitle = count($locations) . ' locations — rename or remove them (only unused ones).';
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
  <div class="panel-header"><i class="ti ti-plus me-1"></i>Add Location</div>
  <div class="panel-body">
    <form method="POST" class="row g-2 align-items-center" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="col-md-8">
        <input type="text" name="name" class="form-control form-control-sm admin-form-control" placeholder="Location (e.g. Library, Cafeteria pool, Block A…)" required>
      </div>
      <div class="col-md-4 d-grid">
        <button class="btn btn-ops btn-ops-sm"><i class="ti ti-plus me-1"></i>Add</button>
      </div>
    </form>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr><th>Name</th><th>Items</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php foreach ($locations as $l): ?>
          <tr>
            <td><i class="ti ti-map-pin me-1"></i><?= e($l['name']) ?></td>
            <td><?= (int)$l['item_count'] ?></td>
            <td class="text-end text-nowrap">
              <div class="d-flex justify-content-end gap-1">
                <button class="btn btn-ops btn-ops-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$l['id'] ?>"><i class="ti ti-pencil"></i></button>
                <form method="POST" class="d-inline" data-confirm="Delete this location?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                  <button class="btn btn-ops btn-ops-sm" style="border-color:rgba(248,81,73,0.3);color:#f85149"><i class="ti ti-trash"></i></button>
                </form>
              </div>

              <div class="modal fade" id="editModal<?= (int)$l['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST" novalidate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="rename">
                      <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Edit Location</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <input type="text" name="name" class="form-control form-control-sm admin-form-control" value="<?= e($l['name']) ?>" required>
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
        <?php if (empty($locations)): ?>
          <tr><td colspan="3" class="text-center text-muted py-4">No locations yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>