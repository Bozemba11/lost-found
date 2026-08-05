<?php
// ============================================================
// pages/notifications.php
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
$pdo = db();
$uid = (int)$_SESSION['user_id'];

// ── Handle mark-read actions (POST + CSRF only) ────────────
// Notifications are NO LONGER auto-marked-read on page load,
// so the unread badge keeps working until the user acts.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(400);
        die('Invalid request.');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0")->execute([$uid]);
        clear_unread_cache($uid);
        set_flash('success', 'All notifications marked as read.');
        header('Location: ' . APP_URL . '/pages/notifications.php');
        exit;
    }

    if ($action === 'mark_read' && !empty($_POST['id'])) {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([(int)$_POST['id'], $uid]);
        clear_unread_cache($uid);
        // A single click on an unread notification marks it read AND carries the
        // user to the target — no more dead clicks that leave the item unread.
        $redirect = trim((string)($_POST['redirect'] ?? ''));
        // Guard against open redirects: only internal absolute paths are allowed
        // (must start with '/' but NOT '//', which would be protocol-relative).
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

    http_response_code(400);
    die('Invalid action.');
}

$page_num = max(1,(int)($_GET['page'] ?? 1));

$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=?");
$cnt_stmt->execute([$uid]);
$cnt = (int)$cnt_stmt->fetchColumn();

$unread_cnt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$unread_cnt->execute([$uid]);
$unread_cnt = (int)$unread_cnt->fetchColumn();

$pg = paginate($cnt, $page_num, 20);

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$stmt->execute([$uid]);
$notifs = $stmt->fetchAll();

$page_title = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5><i class="ti ti-bell me-1"></i>Notifications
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

<?php if (empty($notifs)): ?>
  <div class="text-center py-5 text-muted">
    <i class="ti ti-bell-off" style="font-size:48px"></i>
    <p class="mt-2">You have no notifications yet.</p>
  </div>
<?php else: ?>
  <div class="list-group shadow-sm">
    <?php foreach ($notifs as $n): ?>
    <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-start gap-3 <?= empty($n['is_read']) ? 'bg-white' : 'opacity-75' ?>" data-notif-id="<?= (int)$n['id'] ?>" data-read="<?= empty($n['is_read'])?'0':'1' ?>">
      <div class="d-flex align-items-start gap-2">
        <i class="ti <?= empty($n['is_read']) ? 'ti-bell-ringing' : 'ti-bell-off' ?> text-primary mt-1 flex-shrink-0"></i>
        <div>
          <p class="mb-1" style="white-space:pre-line"><?= e($n['message']) ?></p>
          <small class="text-muted"><i class="ti ti-clock me-1"></i><?= fmt_date($n['created_at']) ?>
            <?= empty($n['is_read']) ? '<span class="badge bg-danger ms-1">New</span>' : '' ?>
          </small>
        </div>
      </div>
      <div class="d-flex gap-2 align-items-center flex-shrink-0">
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
    </div>
    <?php endforeach; ?>
  </div>

  <?php if ($pg['total_pages'] > 1): ?>
  <nav class="mt-3">
    <ul class="pagination justify-content-center">
      <?php for ($p=1; $p<=$pg['total_pages']; $p++): ?>
        <li class="page-item <?= $p===$pg['page']?'active':'' ?>">
          <a class="page-link" href="?page=<?= $p ?>"><?= $p ?></a>
        </li>
      <?php endfor; ?>
    </ul>
  </nav>
  <?php endif; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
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
      if (!isNaN(total)) countLabel.textContent = (total) + ' total';
    }
  }

  document.querySelectorAll('.mark-read').forEach(function(btn) {
    btn.addEventListener('click', function() {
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
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
