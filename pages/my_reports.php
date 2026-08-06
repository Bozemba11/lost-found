<?php
// ============================================================
// pages/my_reports.php — User's own reports and claims
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
$pdo = db();
$uid = $_SESSION['user_id'];

// ── POST: finder opinion on a claim, or a claimant's appeal ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'opinion') {
        $result = set_finder_opinion(
            (int)($_POST['claim_id'] ?? 0),
            (int)$uid,
            (string)($_POST['opinion'] ?? ''),
            $_POST['opinion_note'] ?? null
        );
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        header("Location: " . APP_URL . "/pages/my_reports.php"); exit;
    }

    if ($action === 'appeal') {
        $result = submit_appeal(
            (int)($_POST['claim_id'] ?? 0),
            (int)$uid,
            (string)($_POST['appeal_reason'] ?? '')
        );
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        header("Location: " . APP_URL . "/pages/my_reports.php"); exit;
    }
}

$my_items = $pdo->prepare("
    SELECT i.*, c.name AS cat_name, l.name AS loc_name
    FROM items i
    JOIN categories c ON c.id=i.category_id
    JOIN locations  l ON l.id=i.location_id
    WHERE i.user_id = ?
    ORDER BY i.created_at DESC
");
$my_items->execute([$uid]);
$my_items = $my_items->fetchAll();

$my_claims = $pdo->prepare("
    SELECT cl.*, i.title AS item_title, i.id AS item_id,
           i.contact_preference, i.contact_value
    FROM claims cl
    JOIN items i ON i.id = cl.item_id
    WHERE cl.claimant_id = ?
    ORDER BY cl.created_at DESC
");
$my_claims->execute([$uid]);
$my_claims = $my_claims->fetchAll();

$user_stats = $pdo->prepare("
    SELECT
      SUM(status='open' AND type='lost')   AS lost_open,
      SUM(status='open' AND type='found')  AS found_open,
      SUM(status='resolved')               AS resolved
    FROM items WHERE user_id = ?
");
$user_stats->execute([$uid]);
$user_stats = $user_stats->fetch() ?: ['lost_open' => 0, 'found_open' => 0, 'resolved' => 0];

// Claims submitted against the logged-in user's own found items, so the
// finder can weigh in (Confirm / Object / No Opinion) — Weakness 2.
$finder_claims = $pdo->prepare("
    SELECT cl.*, i.title AS item_title, i.id AS item_id,
           u.full_name AS claimant_name, u.student_id AS claimant_student_id
    FROM claims cl
    JOIN items i ON i.id = cl.item_id
    JOIN users u ON u.id = cl.claimant_id
    WHERE i.user_id = ? AND cl.status IN ('pending','appealed')
    ORDER BY cl.created_at DESC
");
$finder_claims->execute([$uid]);
$finder_claims = $finder_claims->fetchAll();

$opinion_labels = [
    'pending'   => ['Awaiting your input', 'secondary'],
    'confirm'   => ['You confirmed', 'success'],
    'object'    => ['You objected', 'danger'],
    'no_opinion'=> ['You had no opinion', 'info'],
];

$page_title = 'My Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5 class="mb-0"><i class="ti ti-clipboard-list me-1"></i>My Reports &amp; Claims</h5>
  <a href="<?= APP_URL ?>/pages/report_lost.php" class="btn btn-lost btn-sm me-1"><i class="ti ti-search-off me-1"></i>Report Lost</a>
  <a href="<?= APP_URL ?>/pages/report_found.php" class="btn btn-found btn-sm"><i class="ti ti-hand-grab me-1"></i>Report Found</a>
</div>

<section class="stats-summary stats-summary--personal mb-3" aria-labelledby="my-stats-heading">
  <div class="stats-summary__head">
    <h2 id="my-stats-heading" class="stats-summary__title">Your report summary</h2>
    <p class="stats-summary__hint">Your filed reports only</p>
  </div>
  <div class="stats-summary__grid">
    <article class="stats-summary__card stats-summary__card--lost">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-alert-circle"></i></span>
      <span class="stats-summary__label">Open lost</span>
      <span class="stats-summary__value"><?= (int)$user_stats['lost_open'] ?></span>
    </article>
    <article class="stats-summary__card stats-summary__card--found">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-circle-check"></i></span>
      <span class="stats-summary__label">Open found</span>
      <span class="stats-summary__value"><?= (int)$user_stats['found_open'] ?></span>
    </article>
    <article class="stats-summary__card stats-summary__card--resolve">
      <span class="stats-summary__icon" aria-hidden="true"><i class="ti ti-rosette"></i></span>
      <span class="stats-summary__label">Reunited</span>
      <span class="stats-summary__value"><?= (int)$user_stats['resolved'] ?></span>
    </article>
  </div>
</section>

<!-- My Reports -->
<h6 class="text-muted mb-2">Items I Reported</h6>
<?php if (empty($my_items)): ?>
  <div class="text-center py-4 text-muted">
    <i class="ti ti-clipboard-list" style="font-size:36px"></i>
    <p class="mt-2">You haven't reported any items yet.</p>
    <a href="<?= APP_URL ?>/pages/report_lost.php" class="btn btn-lost btn-sm me-1"><i class="ti ti-search-off me-1"></i>Report Lost</a>
    <a href="<?= APP_URL ?>/pages/report_found.php" class="btn btn-found btn-sm"><i class="ti ti-hand-grab me-1"></i>Report Found</a>
  </div>
<?php else: ?>
<div class="table-responsive mb-4">
  <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>Title</th><th>Type</th><th>Category</th><th>Location</th><th>Date</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($my_items as $item): ?>
    <tr>
      <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>"><?= e($item['title']) ?></a></td>
      <td><span class="badge bg-<?= item_type_color($item['type']) ?>"><?= $item['type'] ?></span></td>
      <td><?= e($item['cat_name']) ?></td>
      <td><?= e($item['loc_name']) ?></td>
      <td><?= fmt_date($item['date_occurred']) ?></td>
      <td><?= item_status_badge($item['status']) ?></td>
      <td class="text-nowrap">
        <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-primary me-1"><i class="ti ti-eye"></i></a>
        <a href="<?= APP_URL ?>/pages/edit_report.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="ti ti-edit"></i></a>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- Claims on my items (finder opinion) -->
<h6 class="text-muted mb-2">Claims on My Found Items</h6>
<?php if (empty($finder_claims)): ?>
  <div class="text-center py-4 text-muted">
    <i class="ti ti-file-check" style="font-size:36px"></i>
    <p class="mt-2">No open claims on your found items right now.</p>
  </div>
<?php else: ?>
<div class="table-responsive mb-4">
  <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>Item</th><th>Claimant</th><th>Claim Proof</th><th>Your Input</th><th>Submitted</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($finder_claims as $fc): ?>
      <?php [$opLabel, $opTone] = $opinion_labels[$fc['finder_opinion']] ?? [$fc['finder_opinion'], 'secondary']; ?>
      <tr>
        <td><a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$fc['item_id'] ?>"><?= e($fc['item_title']) ?></a></td>
        <td>
          <?= e($fc['claimant_name']) ?>
          <?php if ($fc['claimant_student_id']): ?><br><small class="text-muted"><?= e($fc['claimant_student_id']) ?></small><?php endif; ?>
        </td>
        <td style="max-width:240px"><span class="d-inline-block text-truncate" style="max-width:220px" title="<?= e($fc['proof_description']) ?>"><?= e($fc['proof_description']) ?></span></td>
        <td>
          <span class="badge bg-<?= $opTone ?>"><?= e($opLabel) ?></span>
          <?php if (!empty($fc['finder_opinion_note'])): ?>
            <small class="d-block text-muted"><?= e($fc['finder_opinion_note']) ?></small>
          <?php endif; ?>
        </td>
        <td><span class="text-muted small"><?= fmt_date($fc['created_at']) ?></span></td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#opinionModal<?= (int)$fc['id'] ?>"><i class="ti ti-shield me-1"></i>Weigh In</button>
          <div class="modal fade" id="opinionModal<?= (int)$fc['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST" novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="opinion">
                  <input type="hidden" name="claim_id" value="<?= (int)$fc['id'] ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Your Opinion — Claim on "<?= e($fc['item_title']) ?>"</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <p class="small text-muted">Do you believe <?= e($fc['claimant_name']) ?> is the rightful owner? Your opinion is advisory — the final decision stays with the administrator / security office.</p>
                    <div class="d-grid gap-2">
                      <button type="submit" name="opinion" value="confirm" class="btn btn-success">Yes — I confirm this owner</button>
                      <button type="submit" name="opinion" value="object" class="btn btn-danger">No — I object to this claim</button>
                      <button type="submit" name="opinion" value="no_opinion" class="btn btn-outline-secondary">No opinion</button>
                    </div>
                    <div class="mt-3">
                      <label class="form-label small" for="opinionNote<?= (int)$fc['id'] ?>">Note (optional)</label>
                      <textarea name="opinion_note" id="opinionNote<?= (int)$fc['id'] ?>" rows="2" class="form-control form-control-sm" placeholder="e.g. The serial number they gave matches."></textarea>
                    </div>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- My Claims -->
<h6 class="text-muted mb-2">Claims I Submitted</h6>
<?php if (empty($my_claims)): ?>
  <div class="text-center py-4 text-muted">
    <i class="ti ti-file-check" style="font-size:36px"></i>
    <p class="mt-2">You haven't submitted any claims yet.</p>
  </div>
<?php else: ?>
<div class="table-responsive">
  <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>Item Claimed</th><th>Status</th><th>Reference Code</th><th>Date</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($my_claims as $cl): ?>
    <tr>
      <td>
        <div><?= e($cl['item_title']) ?></div>
        <?php if ($cl['status'] === 'approved' && $cl['contact_preference']): ?>
          <?php $cp = contact_pref_label($cl['contact_preference']); ?>
          <div class="small text-success mt-1">
            <i class="ti ti-<?= $cp[1] ?> me-1"></i>
            <?= e($cl['contact_value'] ? "{$cp[0]}: {$cl['contact_value']}" : $cp[0]) ?>
          </div>
        <?php endif; ?>
      </td>
      <td>
        <span class="badge bg-<?= claim_status_color($cl['status']) ?>">
          <?= ucfirst($cl['status']) ?>
        </span>
        <?php if ((int)$cl['confidence_score'] > 0): ?>
          <span class="badge bg-secondary" title="Ownership verification score"><?= (int)$cl['confidence_score'] ?>%</span>
        <?php endif; ?>
        <?php if ($cl['status'] === 'rejected' && !empty($cl['reject_reason'])): ?>
          <div class="small text-danger mt-1"><?= e($cl['reject_reason']) ?></div>
        <?php endif; ?>
        <?php if ($cl['status'] === 'appealed'): ?>
          <div class="small text-info mt-1"><i class="ti ti-clock me-1"></i>Appeal under review</div>
        <?php endif; ?>
      </td>
      <td><?= $cl['reference_code'] ? '<strong>'.e($cl['reference_code']).'</strong>' : '—' ?></td>
      <td><?= fmt_date($cl['created_at']) ?></td>
      <td class="text-end text-nowrap">
        <?php if ($cl['status'] === 'approved' && !empty($cl['reference_code'])): ?>
          <a href="<?= APP_URL ?>/pages/claim_receipt.php?id=<?= (int)$cl['id'] ?>" class="btn btn-sm btn-outline-success" title="Download receipt (PDF)">
            <i class="ti ti-file-download me-1"></i>Receipt
          </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= $cl['item_id'] ?>" class="btn btn-sm btn-outline-secondary">View Item</a>
        <?php if ($cl['status'] === 'rejected' && $cl['appeal_decision'] === 'none'): ?>
          <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#appealModal<?= (int)$cl['id'] ?>"><i class="ti ti-alert-triangle me-1"></i>Appeal</button>
          <div class="modal fade" id="appealModal<?= (int)$cl['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST" novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="appeal">
                  <input type="hidden" name="claim_id" value="<?= (int)$cl['id'] ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">Appeal Rejection — "<?= e($cl['item_title']) ?>"</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <?php if (!empty($cl['reject_reason'])): ?>
                      <p class="small text-muted">Rejection reason: <strong><?= e($cl['reject_reason']) ?></strong></p>
                    <?php endif; ?>
                    <label for="appealReason<?= (int)$cl['id'] ?>" class="form-label small">Why are you appealing?</label>
                    <textarea name="appeal_reason" id="appealReason<?= (int)$cl['id'] ?>" rows="3" class="form-control form-control-sm" required
                      placeholder="e.g. The serial number was on the receipt I uploaded…"></textarea>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning">Submit Appeal</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
