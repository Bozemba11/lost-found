<?php
// ============================================================
// pages/claim_receipt.php — Download a claim receipt (PDF)
//
// Streams the printable receipt for an approved claim. Access is
// limited to the claimant, the finder (item reporter) and staff.
// Every download is written to the audit log.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/receipt.php';

require_login();
$user = current_user();

$claimId = (int)($_GET['id'] ?? 0);
$receipt = $claimId > 0 ? claim_receipt_data($claimId) : null;

if (!$receipt) {
    aru_404();
}
if (!can_view_claim_receipt($user, $receipt)) {
    http_response_code(403);
    exit('Access denied.');
}

// Only approved claims have receipts; anything else is a 404 so we
// don't leak claim existence.
if ($receipt['status'] !== 'approved') {
    aru_404();
}

// Build the PDF first so the audit entry only records successful
// downloads (generation failures still hit the global error handler).
$pdf = claim_receipt_pdf($receipt);

log_audit('receipt', 'claim', $claimId, 'Downloaded claim receipt PDF', (int)$user['id']);

$filename = 'receipt_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$receipt['reference_code']) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

echo $pdf;
exit;
