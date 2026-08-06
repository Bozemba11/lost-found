<?php
// ============================================================
// pages/notifications.php — Notification Center
//
// Reworked into a notification hub with:
//   • filters  (All / Unread / Read / Claims / Matches / System)
//   • free-text search across notification messages
//   • priority badges (Critical / High / Medium / Low)
//   • per-notification delete (soft delete) + "Mark all read"
//
// Notifications stay unread until the user acts, so the header badge
// keeps working.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
$pdo = db();
$uid = (int)$_SESSION['user_id'];

// Build the query string suffix (filter + search) so POST actions can
// redirect back to the same view instead of dropping the user's context.
$back_query = '';
{
    $parts = [];
    if (!empty($_GET['filter']) && $_GET['filter'] !== 'all') {
        $parts[] = 'filter=' . urlencode((string)$_GET['filter']);
    }
    if (!empty($_GET['q'])) {
        $parts[] = 'q=' . urlencode((string)$_GET['q']);
    }
    if ($parts) {
        $back_query = '?' . implode('&', $parts);
    }
}

// ── Handle POST actions (CSRF only) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(400);
        die('Invalid request.');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0 AND deleted_at IS NULL")->execute([$uid]);
        clear_unread_cache($uid);
        set_flash('success', 'All notifications marked as read.');
        header('Location: ' . APP_URL . '/pages/notifications.php' . $back_query);
        exit;
    }

    if ($action === 'mark_read' && !empty($_POST['id'])) {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([(int)$_POST['id'], $uid]);
        clear_unread_cache($uid);
        $redirect = trim((string)($_POST['redirect'] ?? ''));
        $ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest';
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'id' => (int)$_POST['id']]);
            exit;
        }
        if ($redirect !== '' && $redirect[0] === '/' && !str_starts_with($redirect, '//')) {
            header('Location: ' . APP_URL . $redirect);
        } else {
            header('Location: ' . APP_URL . '/pages/notifications.php');
        }
        exit;
    }

    if ($action === 'delete' && !empty($_POST['id'])) {
        $pdo->prepare("UPDATE notifications SET deleted_at=NOW() WHERE id=? AND user_id=?")->execute([(int)$_POST['id'], $uid]);
        clear_unread_cache($uid);
        set_flash('info', 'Notification deleted.');
        header('Location: ' . APP_URL . '/pages/notifications.php' . $back_query);
        exit;
    }

    http_response_code(400);
    die('Invalid action.');
}

// ── Parse filters + search ───────────────────────────────────
$page_num = max(1, (int)($_GET['page'] ?? 1));
$filter   = (string)($_GET['filter'] ?? 'all');
$q        = trim((string)($_GET['q'] ?? ''));

$allowedFilters = ['all', 'unread', 'read', 'claims', 'matches', 'system'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

// Category → notification type values (must mirror notification_category()).
$typeGroups = [
    'claims'  => ['claims_updates'],
    'matches' => ['potential_matches', 'saved_search'],
    'system'  => ['general', 'system', 'announcement', 'admin'],
];

$where  = "user_id=? AND deleted_at IS NULL";
$params = [$uid];
if ($filter === 'unread') {
    $where .= " AND is_read=0";
} elseif ($filter === 'read') {
    $where .= " AND is_read=1";
} elseif (isset($typeGroups[$filter])) {
    $holders = implode(',', array_fill(0, count($typeGroups[$filter]), '?'));
    $where  .= " AND type IN ($holders)";
    foreach ($typeGroups[$filter] as $t) {
        $params[] = $t;
    }
}
if ($q !== '') {
    $where  .= " AND message LIKE ?";
    $params[] = '%' . $q . '%';
}

// ── Counts (filtered total + global unread for the badge) ────
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
$cnt_stmt->execute($params);
$cnt = (int)$cnt_stmt->fetchColumn();

$unread_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0 AND deleted_at IS NULL");
$unread_stmt->execute([$uid]);
$unread_cnt = (int)$unread_stmt->fetchColumn();

$pg = paginate($cnt, $page_num, 20);

$stmt = $pdo->prepare(
    "SELECT * FROM notifications WHERE $where
     ORDER BY is_read ASC, created_at DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$notifs = $stmt->fetchAll();

// Reusable query-string helper for filter/search links.
function notif_qs(string $extraFilter): string
{
    $parts = [];
    if ($extraFilter !== 'all') {
        $parts[] = 'filter=' . urlencode($extraFilter);
    }
    if (!empty($_GET['q'])) {
        $parts[] = 'q=' . urlencode((string)$_GET['q']);
    }
    return $parts ? ('?' . implode('&', $parts)) : '';
}

$page_title = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h5 class="mb-0"><i class="ti ti-bell me-1"></i>Notifications
    <?php if ($unread_cnt > 0): ?>
      <span class="badge bg-danger ms-1"><?= $unread_cnt ?> unread</span>
    <?php endif; ?>
  </h5>
  <div class="d-flex align-items-center gap-3">
    <span class="text-muted small"><?= $cnt ?> total</span>
    <?php if ($unread_cnt > 0): ?>
      <form method="POST" class="d-inline">
        <?= csrf_field() ?>
        <button type="submit" name="action" value="mark_all_read" class="btn btn-sm btn-outline-secondary">
          <i class="ti ti-check-all me-1"></i>Mark all read
        </button>
      </form>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/pages/notification_settings.php" class="text-decoration-none small text-primary">
      <i class="ti ti-settings me-1"></i>Settings
    </a>
  </div>
</div>

<!-- Filter pills -->
<?php
$filters = [
    'all'     => 'All',
    'unread'  => 'Unread',
    'read'    => 'Read',
    'claims'  => 'Claims',
    'matches' => 'Matches',
    'system'  => 'System',
];
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach ($filters as $key => $label): ?>
    <a href="<?= e(notif_qs($key)) ?>"
       class="btn btn-sm <?= $filter === $key ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<!-- Search -->
<form method="GET" class="input-group mb-3" style="max-width:420px">
  <?php if ($filter !== 'all'): ?>
    <input type="hidden" name="filter" value="<?= e($filter) ?>">
  <?php endif; ?>
  <input type="text" name="q" class="form-control" placeholder="Search notifications…"
         value="<?= e($q) ?>" aria-label="Search notifications">
  <button class="btn btn-outline-primary" type="submit"><i class="ti ti-search"></i></button>
  <?php if ($q !== ''): ?>
    <a class="btn btn-outline-secondary" href="<?= e($filter !== 'all' ? '?filter=' . urlencode($filter) : '') ?>" aria-label="Clear search"><i class="ti ti-x"></i></a>
  <?php endif; ?>
</form>

<?php if (empty($notifs)): ?>
  <div class="text-center py-5 text-muted">
    <i class="ti ti-bell-off" style="font-size:48px"></i>
    <p class="mt-2">
      <?php if ($q !== '' || $filter !== 'all'): ?>
        No notifications match your search.
      <?php else: ?>
        You have no notifications yet.
      <?php endif; ?>
    </p>
  </div>
<?php else: ?>
  <div class="list-group shadow-sm">
    <?php foreach ($notifs as $n):
        $prio = notification_priority_badge((string)($n['priority'] ?? 'medium'));
        $cat  = notification_category((string)$n['type']);
    ?>
    <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-start gap-3 <?= empty($n['is_read']) ? 'bg-white' : 'opacity-75' ?>" data-notif-id="<?= (int)$n['id'] ?>" data-read="<?= empty($n['is_read'])?'0':'1' ?>">
      <div class="d-flex align-items-start gap-2 min-w-0">
        <i class="ti <?= empty($n['is_read']) ? 'ti-bell-ringing' : 'ti-bell-off' ?> text-primary mt-1 flex-shrink-0"></i>
        <div class="min-w-0">
          <div class="d-flex flex-wrap gap-1 mb-1">
            <span class="badge <?= $prio['class'] ?>"><?= $prio['label'] ?></span>
            <span class="badge bg-light text-dark border"><?= e(ucfirst($cat)) ?></span>
          </div>
          <p class="mb-1" style="white-space:pre-line"><?= e($n['message']) ?></p>
          <small class="text-muted"><i class="ti ti-clock me-1"></i><?= fmt_date($n['created_at']) ?>
            <?= empty($n['is_read']) ? '<span class="badge bg-danger ms-1">New</span>' : '' ?>
          </small>
        </div>
      </div>
      <div class="d-flex flex-column gap-2 align-items-end flex-shrink-0">
        <div class="d-flex gap-2 align-items-center">
          <?php if (empty($n['is_read'])): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary mark-read" data-id="<?= (int)$n['id'] ?>" data-nocontinue="1" aria-label="Mark as read"><i class="ti ti-check"></i></button>
          <?php endif; ?>
          <?php if ($n['link']): ?>
            <?php if (empty($n['is_read'])): ?>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <input type="hidden" name="redirect" value="<?= e($n['link']) ?>">
                <button type="submit" name="action" value="mark_read" class="btn btn-sm btn-outline-primary text-nowrap"><i class="ti ti-arrow-right me-1"></i>View</button>
              </form>
            <?php else: ?>
              <a href="<?= APP_URL . e($n['link']) ?>" class="btn btn-sm btn-outline-primary text-nowrap"><i class="ti ti-arrow-right me-1"></i>View</a>
            <?php endif; ?>
          <?php endif; ?>
        </div>
        <form method="POST" class="d-inline notif-delete-form">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
          <button type="submit" name="action" value="delete" class="btn btn-sm btn-link text-danger p-0 text-decoration-none notif-delete" title="Delete notification"><i class="ti ti-trash"></i></button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php if ($pg['total_pages'] > 1): ?>
  <nav class="mt-3">
    <ul class="pagination justify-content-center">
      <?php for ($p=1; $p<=$pg['total_pages']; $p++): ?>
        <li class="page-item <?= $p===$pg['page']?'active':'' ?>">
          <a class="page-link" href="?page=<?= $p ?><?= $filter !== 'all' ? '&filter=' . urlencode($filter) : '' ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= $p ?></a>
        </li>
      <?php endfor; ?>
    </ul>
  </nav>
  <?php endif; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
  function isNoContinue(e) {
    var t = e.target;
    while (t && t !== e.currentTarget) {
      if (t.hasAttribute('data-nocontinue')) return true;
      t = t.parentNode;
    }
    return false;
  }

  function updateUnreadBadge(delta) {
    var heading = document.querySelector('h5 .badge');
    if (heading) {
      var n = parseInt(heading.textContent, 10) - delta;
      if (n <= 0) {
        heading.remove();
        var markAll = document.querySelector('form button[name="action"][value="mark_all_read"]');
        if (markAll) markAll.closest('form').remove();
      } else {
        heading.textContent = n + ' unread';
      }
    }
    var navBadge = document.querySelector('.navbar-aru .badge-count');
    if (navBadge) {
      var n = parseInt(navBadge.textContent, 10) - delta;
      if (n <= 0) navBadge.remove();
      else if (n > 9) navBadge.textContent = '9+';
      else navBadge.textContent = n;
    }
    var countLabel = document.querySelector('.text-muted.small');
    if (countLabel && /total/.test(countLabel.textContent)) {
      var parts = countLabel.textContent.trim().split(' ');
      var total = parseInt(parts[0], 10);
      if (!isNaN(total)) countLabel.textContent = (total - 1) + ' total';
    }
  }

  document.querySelectorAll('.mark-read').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
      if (isNoContinue(e)) return;
      var id = btn.getAttribute('data-id');
      var form = new FormData();
      form.append('csrf_token', '<?= e(csrf_token()) ?>');
      form.append('action', 'mark_read');
      form.append('id', id);
      fetch(window.location.href, { method: 'POST', body: form, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function(r) { return r.json(); })
        .then(function(d) {
          if (!d.ok) return;
          var row = document.querySelector('[data-notif-id="' + id + '"]');
          if (row) {
            row.setAttribute('data-read', '1');
            row.classList.remove('bg-white');
            row.classList.add('opacity-75');
            var badge = row.querySelector('.badge.bg-danger');
            if (badge) badge.remove();
            var check = row.querySelector('.mark-read');
            if (check) check.remove();
          }
          updateUnreadBadge(1);
        })
        .catch(function() {});
    });
  });

  // Soft confirm before deleting a notification.
  document.querySelectorAll('.notif-delete-form').forEach(function(form) {
    form.addEventListener('submit', function(e) {
      if (!window.confirm('Delete this notification?')) {
        e.preventDefault();
      }
    });
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>