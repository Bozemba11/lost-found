<?php
// ============================================================
// pages/notifications.php
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
$pdo = db();
$uid = (int)$_SESSION['user_id'];

// Mark all as read on page load
$pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$uid]);

$page_num = max(1,(int)($_GET['page'] ?? 1));
$cnt = (int)$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=?")->execute([$uid]) ? $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$uid")->fetchColumn() : 0;

$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=?");
$cnt_stmt->execute([$uid]);
$cnt = (int)$cnt_stmt->fetchColumn();

$pg = paginate($cnt, $page_num, 20);

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$stmt->execute([$uid]);
$notifs = $stmt->fetchAll();

$page_title = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5><i class="ti ti-bell me-1"></i>Notifications</h5>
  <div class="d-flex align-items-center gap-3">
    <span class="text-muted small"><?= $cnt ?> total</span>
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
    <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-start gap-3">
      <div class="d-flex align-items-start gap-2">
        <i class="ti ti-bell-ringing text-primary mt-1 flex-shrink-0"></i>
        <div>
          <p class="mb-1" style="white-space:pre-line"><?= e($n['message']) ?></p>
          <small class="text-muted"><i class="ti ti-clock me-1"></i><?= fmt_date($n['created_at']) ?></small>
        </div>
      </div>
      <?php if ($n['link']): ?>
        <a href="<?= APP_URL . e($n['link']) ?>" class="btn btn-sm btn-outline-primary text-nowrap flex-shrink-0"><i class="ti ti-arrow-right me-1"></i>View</a>
      <?php endif; ?>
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
