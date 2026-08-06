<?php
// ============================================================
// pages/verify_pickup.php — Pickup verification (QR destination)
//
// The QR code on every approved claim's receipt points here with
// ?ref=ARU-XXXXXXXX. Security staff scan it at the point of handover
// to confirm the claim is valid and see who may collect the item.
//
// Deliberately privacy-light: shows the item, claim status and
// claimant name — no phone/email — and only for the exact reference
// code (which only the claimant/staff have).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

$ref = strtoupper(trim((string)($_GET['ref'] ?? '')));

// The ref is only 32 bits of entropy, so throttle lookups per IP to
// make brute-forcing reference codes impractical.
if ($ref !== '') {
    $rlKey = 'verify_rl_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'));
    $rlFile = cache_dir() . '/' . $rlKey . '.log';
    $now = time();
    $hits = is_file($rlFile)
        ? array_values(array_filter(array_map('intval', file($rlFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []), static fn ($t) => $t > $now - 60))
        : [];
    if (count($hits) >= 20) {
        http_response_code(429);
        exit('Too many verification attempts — please try again shortly.');
    }
    $hits[] = $now;
    @file_put_contents($rlFile, implode("\n", $hits) . "\n");
}

$claim = null;
if ($ref !== '' && preg_match('/^ARU-[A-F0-9]{8}$/i', $ref)) {
    $stmt = db()->prepare(
        "SELECT cl.status AS claim_status, cl.reference_code, cl.created_at, cl.reviewed_at,
                cl.appeal_decision, cl.confidence_score,
                i.id AS item_id, i.title AS item_title, i.type AS item_type,
                i.status AS item_status, i.returned_to, i.returned_at,
                u.full_name AS claimant_name
         FROM claims cl
         JOIN items i ON i.id = cl.item_id
         JOIN users u ON u.id = cl.claimant_id
         WHERE cl.reference_code=?"
    );
    $stmt->execute([$ref]);
    $claim = $stmt->fetch() ?: null;
}

$page_title = 'Pickup Verification';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width:560px">
  <div class="card shadow-sm border-0">
    <div class="card-body p-4 text-center">
      <?php if (!$claim): ?>
        <div class="display-6 mb-3"><i class="ti ti-qrcode text-muted"></i></div>
        <h1 class="h4 fw-bold mb-2">No matching claim</h1>
        <p class="text-muted small mb-0">
          No approved claim matches this reference code. Check the code
          and try again — receipts are only valid for approved claims.
        </p>

      <?php elseif ($claim['claim_status'] === 'approved'): ?>
        <?php
            $returned = $claim['item_status'] === 'resolved' && $claim['returned_at'];
            $inCustody = $claim['item_status'] === 'in_custody';
        ?>
        <div class="display-6 mb-3">
          <i class="ti ti-circle-check text-<?= $returned ? 'primary' : 'success' ?>"></i>
        </div>
        <h1 class="h4 fw-bold mb-1">
          <?= $returned ? 'Item already returned' : 'Valid claim — approved' ?>
        </h1>
        <p class="text-muted small mb-3">Reference <strong><?= e($claim['reference_code']) ?></strong></p>

        <div class="text-start bg-body-tertiary rounded-3 p-3 mb-3">
          <div class="row g-2 small">
            <div class="col-5 text-muted">Item</div>
            <div class="col-7 fw-semibold text-end"><?= e($claim['item_title']) ?></div>
            <div class="col-5 text-muted">Type</div>
            <div class="col-7 fw-semibold text-end text-capitalize"><?= e($claim['item_type']) ?> item</div>
            <div class="col-5 text-muted">Claimant</div>
            <div class="col-7 fw-semibold text-end"><?= e($claim['claimant_name']) ?></div>
            <?php if ($claim['confidence_score'] > 0): ?>
              <div class="col-5 text-muted">Verification</div>
              <div class="col-7 fw-semibold text-end"><?= (int)$claim['confidence_score'] ?>% match</div>
            <?php endif; ?>
            <div class="col-5 text-muted">Approved</div>
            <div class="col-7 fw-semibold text-end"><?= e(fmt_date($claim['reviewed_at'])) ?></div>
            <?php if ($returned): ?>
              <div class="col-5 text-muted">Collected by</div>
              <div class="col-7 fw-semibold text-end"><?= e($claim['returned_to'] ?? $claim['claimant_name']) ?></div>
              <div class="col-5 text-muted">Returned on</div>
              <div class="col-7 fw-semibold text-end"><?= e(fmt_date($claim['returned_at'])) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($returned): ?>
          <span class="badge bg-primary-subtle text-primary mb-1"><i class="ti ti-history me-1"></i>This item has been handed over</span>
        <?php elseif ($inCustody): ?>
          <span class="badge bg-warning-subtle text-warning-emphasis mb-1"><i class="ti ti-shield-check me-1"></i>Item held at the security office</span>
        <?php else: ?>
          <span class="badge bg-success-subtle text-success mb-1"><i class="ti ti-building-community me-1"></i>Item awaiting pickup</span>
        <?php endif; ?>

        <p class="text-muted small mt-3 mb-0">
          The claimant should present their student/staff ID plus this receipt
          to collect the item.
        </p>

      <?php else: ?>
        <div class="display-6 mb-3"><i class="ti ti-alert-triangle text-warning"></i></div>
        <h1 class="h4 fw-bold mb-2">Claim not currently valid</h1>
        <p class="text-muted small mb-0">
          This reference code belongs to a claim that is no longer approved
          (status: <strong class="text-capitalize"><?= e($claim['claim_status']) ?></strong>).
          Contact the security office for assistance.
        </p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
