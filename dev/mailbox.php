<?php
// ============================================================
// dev/mailbox.php — Local dev mailbox (MailHog-style)
//
// Lists/proviews the outgoing transactional emails that were
// captured by send_mail() while the app runs in a dev environment
// with no SMTP configured. Mails are stored as JSON in
// storage/dev-mailbox/ (web-denied by storage/.htaccess).
//
// Security: only reachable when APP_ENV is a dev mode AND the
// viewer is a logged-in admin. In non-dev environments it refuses
// to render.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_dev_env()) {
    http_response_code(403);
    exit('Dev mailbox is only available in a dev environment (APP_ENV=local).');
}

require_role('admin');

$dir     = __DIR__ . '/../storage/dev-mailbox';
$mailbox = is_dir($dir) ? glob($dir . '/*.json') : [];

// ── Actions ──────────────────────────────────────────────────
$action = $_GET['action'] ?? '';
$view   = preg_match('/^[\w-]+$/', (string)($_GET['view'] ?? '')) ? $_GET['view'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors = 'Invalid request.';
    } elseif (($action = $_POST['action'] ?? '') === 'clear_all') {
        foreach (glob($dir . '/*.json') ?: [] as $f) { @unlink($f); }
        $mailbox = [];
        set_flash('mailbox', 'Mailbox cleared.');
    } elseif ($action === 'delete' && preg_match('/^[\w-]+$/', (string)($_POST['id'] ?? ''))) {
        @unlink($dir . '/' . $_POST['id'] . '.json');
        header('Location: ' . APP_URL . '/dev/mailbox.php');
        exit;
    }
}

// Reload after POST
$mailbox = is_dir($dir) ? glob($dir . '/*.json') : [];

$mails = [];
foreach ($mailbox as $f) {
    $m = json_decode((string)file_get_contents($f), true);
    if (is_array($m)) { $mails[] = $m; }
}
// Newest first
usort($mails, static fn($a, $b) => strcmp($b['created_at'], $a['created_at']));

// Single view
$single = null;
if ($view) {
    foreach ($mails as $m) {
        if ($m['id'] === $view) { $single = $m; break; }
    }
}

$page_title = 'Dev Mailbox';
require_once __DIR__ . '/../includes/header.php';

$flash = get_flash('mailbox');
if ($flash): ?>
  <div class="alert alert-success alert-dismissible fade show"><?= e($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="h4 mb-0"><i class="ti ti-mailbox me-1"></i>Dev Mailbox</h1>
    <p class="text-muted small mb-0">Locally captured emails (<?= count($mails) ?>). Emails aren't sent anywhere — view them here.</p>
  </div>
  <?php if (!empty($mails)): ?>
  <form method="POST" data-confirm="Delete ALL captured emails?">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clear_all">
    <button class="btn btn-outline-danger btn-sm" type="submit"><i class="ti ti-trash me-1"></i>Clear all</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($single): ?>
  <div class="card mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <div>
          <strong><?= e($single['subject']) ?></strong>
          <div class="text-muted small">To: <?= e($single['to']) ?> &middot; <?= e(date('Y-m-d H:i:s', strtotime($single['created_at']))) ?></div>
        </div>
        <div class="d-flex gap-2">
          <a href="<?= APP_URL ?>/dev/mailbox.php" class="btn btn-sm btn-outline-secondary"><i class="ti ti-arrow-left me-1"></i>Back</a>
          <form method="POST" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= e($single['id']) ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit"><i class="ti ti-trash me-1"></i>Delete</button>
          </form>
        </div>
      </div>
    </div>
  </div>
  <div class="card">
    <iframe class="w-100" style="min-height:70vh;border:0" sandbox="allow-same-origin" title="Email preview" src="about:blank" srcdoc="<?= e($single['html']) ?>"></iframe>
  </div>
<?php elseif (empty($mails)): ?>
  <div class="card"><div class="card-body text-center text-muted py-5">
    <i class="ti ti-mailbox display-5 d-block mb-2"></i>
    <p class="mb-0">No emails captured yet. Trigger a claim, match or password reset to see it land here.</p>
  </div></div>
<?php else: ?>
  <div class="card">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead><tr><th>Subject</th><th>To</th><th>Sent</th><th class="text-end">Action</th></tr></thead>
      <tbody>
        <?php foreach ($mails as $m): ?>
        <tr>
          <td><a href="<?= APP_URL ?>/dev/mailbox.php?view=<?= e($m['id']) ?>"><?= e($m['subject']) ?></a></td>
          <td class="text-muted"><?= e($m['to']) ?></td>
          <td class="text-muted small"><?= e(date('Y-m-d H:i:s', strtotime($m['created_at']))) ?></td>
          <td class="text-end">
            <a href="<?= APP_URL ?>/dev/mailbox.php?view=<?= e($m['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="ti ti-eye me-1"></i>View</a>
            <form method="POST" class="d-inline" data-confirm="Delete this email?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= e($m['id']) ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit"><i class="ti ti-trash me-1"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>