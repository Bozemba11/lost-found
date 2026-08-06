<?php
// ============================================================
// admin/matches.php — Review auto-detected lost/found matches
//
// Lists match_log pairs produced by the background worker
// (api/process_matches.php). Admins can confirm a match
// (bridging a lost+found pair) or dismiss it as a false positive.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin    = current_user();
$admin_id = (int)$admin['id'];

// ── Automated keyword matching (run the engine on demand) ──
// Reuses the worker's drain logic here so an admin can trigger the
// keyword-matching engine without waiting for the cron schedule.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && (($_POST['action'] ?? '') === 'run_matching')) {
    require_once __DIR__ . '/../includes/matching.php';
    // Scan every currently-open report too (not just the leftover queue),
    // so a run actually evaluates the current lost/found items.
    $queued = [];
    foreach ($pdo->query("SELECT id, item_id FROM match_queue WHERE processed_at IS NULL ORDER BY queued_at ASC")->fetchAll() as $q) {
        $queued[] = (int)$q['item_id'];
    }
    foreach ($pdo->query("SELECT id FROM items WHERE status='open' AND is_hidden=0")->fetchAll() as $r) {
        if (!in_array((int)$r['id'], $queued, true)) {
            queue_match((int)$r['id']);
            $queued[] = (int)$r['id'];
        }
    }
    $jobs = [];
    foreach ($queued as $openId) {
        $jobs[] = ['item_id' => $openId];
    }

    $processed = 0;
    $new       = 0;
    foreach ($jobs as $job) {
        try {
            $new += match_item($pdo, (int)$job['item_id']);
            notify_saved_search_matches($pdo, (int)$job['item_id']);
        } catch (\Throwable $e) {
            log_exception($e);
        }
        $processed++;
    }
    $in = [];
    foreach ($pdo->query("SELECT id, item_id FROM match_queue WHERE processed_at IS NULL")->fetchAll() as $job) {
        if (!in_array((int)$job['item_id'], $queued, true)) {
            continue;
        }
        $in[] = (int)$job['id'];
    }
    if ($processed > 0) {
        if (!empty($in)) {
            $pdo->exec("UPDATE match_queue SET processed_at=NOW() WHERE id IN (" . implode(',', $in) . ")");
        }
        log_audit('match_run', 'match_queue', 0, "Keyword matching engine ran: {$processed} item(s), {$new} new match(es)", $admin_id);
    }
    set_flash('success', "Keyword matching ran across current open items: {$processed} item(s) checked, {$new} new match(es).");
    header('Location: ' . APP_URL . '/admin/matches.php?s=pending');
    exit;
}

// ── Manual match (pair a current lost + found item) ─────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && (($_POST['action'] ?? '') === 'manual_match')) {
    $lostId  = (int)($_POST['lost_item_id'] ?? 0);
    $foundId = (int)($_POST['found_item_id'] ?? 0);

    $lostStmt  = $pdo->prepare("SELECT id FROM items WHERE id=? AND type='lost' AND status='open'");
    $foundStmt = $pdo->prepare("SELECT id FROM items WHERE id=? AND type='found' AND status='open'");
    $lostStmt->execute([$lostId]);
    $foundStmt->execute([$foundId]);
    $lost  = $lostStmt->fetch();
    $found = $foundStmt->fetch();

    if ($lost && $found) {
        $lockedStmt = $pdo->prepare("SELECT COUNT(*) AS n FROM match_log WHERE lost_item_id=? AND found_item_id=?");
        $lockedStmt->execute([$lostId, $foundId]);
        if ((int)$lockedStmt->fetchColumn() === 0) {
            $pdo->prepare("INSERT INTO match_log (lost_item_id, found_item_id, score) VALUES (?,?,?)")->execute([$lostId, $foundId, 5]);
            log_audit('match_manual', 'match_log', 0, "Manual pair created (#{$lostId} lost ↔ #{$foundId} found)", $admin_id);
            set_flash('success', 'Manual match created — review it below.');
        } else {
            set_flash('error', 'That pair is already recorded.');
        }
    } else {
        set_flash('error', 'Select one valid open lost item and one valid open found item.');
    }
    header('Location: ' . APP_URL . '/admin/matches.php?s=pending');
    exit;
}

// ── Confirm / ignore a match ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    $mid    = (int)($_POST['match_id'] ?? 0);

    if ($mid && in_array($action, ['confirm', 'ignore'], true)) {
        $status  = $action === 'confirm' ? 'confirmed' : 'ignored';
        $stmt = $pdo->prepare(
            "UPDATE match_log SET status=?, confirmed_at=NOW(), confirmed_by=?
             WHERE id=?"
        );
        $stmt->execute([$status, $admin_id, $mid]);
        log_audit($action === 'confirm' ? 'match_confirm' : 'match_ignore', 'match_log', $mid, 'match status -> ' . $status, $admin_id);
        set_flash('success', $action === 'confirm' ? 'Match confirmed.' : 'Match dismissed.');
        header('Location: ' . APP_URL . '/admin/matches.php?s=' . urlencode($_POST['s'] ?? 'pending'));
        exit;
    }
}

$status = sanitize($_GET['s'] ?? '');
$allowed = ['pending', 'confirmed', 'ignored'];
$where  = in_array($status, $allowed, true) ? 'WHERE ml.status=?' : 'WHERE 1=1';
$params = in_array($status, $allowed, true) ? [$status] : [];

$page_num = max(1, (int)($_GET['page'] ?? 1));
$per_page = 25;

$counts = [];
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM match_log GROUP BY status")->fetchAll() as $c) {
    $counts[$c['status']] = (int)$c['n'];
}

$cnt = $pdo->prepare("SELECT COUNT(*) FROM match_log ml $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

$pg = paginate($total, $page_num, $per_page);

$stmt = $pdo->prepare(
    "SELECT ml.*,
            li.title AS lost_title, li.type AS lost_type,
            fi.title AS found_title, fi.type AS found_type,
            lu.full_name AS lost_reporter, fu.full_name AS found_reporter,
            rv.full_name AS reviewer_name
     FROM match_log ml
     JOIN items li ON li.id = ml.lost_item_id
     JOIN items fi ON fi.id = ml.found_item_id
     JOIN users lu ON lu.id = li.user_id
     JOIN users fu ON fu.id = fi.user_id
     LEFT JOIN users rv ON rv.id = ml.confirmed_by
     $where
     ORDER BY ml.created_at DESC, ml.score DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$matches = $stmt->fetchAll();

// Open items for the manual-match dropdowns.
$open_lost  = $pdo->query("SELECT id, title FROM items WHERE type='lost'  AND status='open' AND is_hidden=0 ORDER BY title")->fetchAll();
$open_found = $pdo->query("SELECT id, title FROM items WHERE type='found' AND status='open' AND is_hidden=0 ORDER BY title")->fetchAll();

$page_title    = 'Matches';
$page_subtitle = $total . ' detected pair(s) — confirm genuine lost/found reunions.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <div class="d-flex gap-2">
    <form method="POST" class="d-inline" data-confirm="Run the automated keyword-matching engine now?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="run_matching">
      <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-review" title="Run keyword matching against queued items now"><i class="ti ti-run me-1"></i>Run Matching</button>
    </form>
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'ignored' => 'Ignored'] as $val => $label): ?>
      <a href="?s=<?= $val ?>" class="btn btn-ops btn-ops-sm <?= ($status === $val) ? 'active' : '' ?>"><?= $label ?> (<?= $val === '' ? array_sum($counts) : (int)($counts[$val] ?? 0) ?>)</a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-header"><span><i class="ti ti-link me-1"></i>Manual Match — Pair a current Lost &amp; Found item</span></div>
  <div class="panel-body">
    <form method="POST" class="row g-2 align-items-end" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="manual_match">
      <div class="col-md-4">
        <label class="form-label small">Lost Item <span class="text-danger">*</span></label>
        <select name="lost_item_id" class="form-select form-select-sm admin-form-control" required>
          <option value="">— select a lost report —</option>
          <?php foreach ($open_lost as $ol): ?><option value="<?= (int)$ol['id'] ?>">#<?= (int)$ol['id'] ?> — <?= e($ol['title']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small">Found Item <span class="text-danger">*</span></label>
        <select name="found_item_id" class="form-select form-select-sm admin-form-control" required>
          <option value="">— select a found report —</option>
          <?php foreach ($open_found as $of): ?><option value="<?= (int)$of['id'] ?>">#<?= (int)$of['id'] ?> — <?= e($of['title']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <button type="submit" class="btn btn-ops btn-ops-sm" title="Record a manual lost/found pair for review"><i class="ti ti-link me-1"></i>Create Pair</button>
      </div>
      <div class="col-12"><small class="text-muted">Opens a pending match between any currently-open lost and found report. You can then review it below.</small></div>
    </form>
  </div>
</div>

<div class="panel">
  <div class="panel-body">
    <div class="table-responsive">
      <table class="table ops-table">
        <thead><tr>
          <th>ID</th><th>Lost</th><th>Found</th><th>Score</th><th>Status</th><th>Detected</th><th>Reviewed By</th><th class="text-end">Action</th>
        </tr></thead>
        <tbody>
        <?php foreach ($matches as $m): ?>
          <?php
            $badge = match ($m['status']) {
                'confirmed' => 'badge-ops-found',
                'ignored'   => 'badge-ops-lost',
                default     => 'badge-ops-pending',
            };
          ?>
          <tr>
            <td><?= (int)$m['id'] ?></td>
            <td>
              <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$m['lost_item_id'] ?>"><?= e($m['lost_title']) ?></a>
              <br><small class="text-muted">by <?= e($m['lost_reporter']) ?></small>
            </td>
            <td>
              <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$m['found_item_id'] ?>"><?= e($m['found_title']) ?></a>
              <br><small class="text-muted">by <?= e($m['found_reporter']) ?></small>
            </td>
            <td><span class="badge-ops <?= (int)$m['score'] >= 6 ? 'badge-ops-found' : 'badge-ops-pending' ?>"><?= (int)$m['score'] ?></span></td>
            <td><span class="badge-ops <?= $badge ?>"><?= ucfirst($m['status']) ?></span></td>
            <td><span class="text-muted" style="font-size:0.75rem"><?= fmt_date($m['created_at']) ?></span></td>
            <td><span class="text-muted" style="font-size:0.78rem"><?= e($m['reviewer_name'] ?? '—') ?></span></td>
            <td class="text-end text-nowrap">
              <div class="d-inline-flex gap-1">
                <?php if ($m['status'] === 'pending'): ?>
                  <form method="POST" class="d-inline" data-confirm="Confirm this as a genuine lost/found match?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="confirm">
                    <input type="hidden" name="match_id" value="<?= (int)$m['id'] ?>">
                    <input type="hidden" name="s" value="<?= e($status) ?>">
                    <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-review"><i class="ti ti-circle-check me-1"></i>Confirm</button>
                  </form>
                  <form method="POST" class="d-inline" data-confirm="Dismiss this match as a false positive?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="ignore">
                    <input type="hidden" name="match_id" value="<?= (int)$m['id'] ?>">
                    <input type="hidden" name="s" value="<?= e($status) ?>">
                    <button type="submit" class="btn btn-ops btn-ops-sm btn-ops-reject"><i class="ti ti-circle-x me-1"></i></button>
                  </form>
                <?php else: ?>
                  <span class="text-muted" style="font-size:0.75rem">—</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($matches)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No matches<?= $status ? ' with this status' : '' ?>.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($pg['total_pages'] > 1): ?>
<?php $qs = http_build_query(array_filter(['s' => $status], static fn($v) => $v !== '' && $v !== null)); ?>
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