<?php
// ============================================================
// includes/receipt.php — Claim receipts: QR codes + PDFs
//
// Powers the "QR code per claim for pickup" feature:
//   - claim_qr_png()        : PNG QR encoding the pickup-verification URL
//   - claim_receipt_data()  : one query pulling claim + item + people
//   - claim_receipt_pdf()   : printable PDF receipt with the QR embedded
//   - can_view_claim_receipt(): authorization helper for receipt views
//
// Uses endroid/qr-code (composer) for QR generation and FPDF for the
// PDF — both pure PHP, no shell tools, shared-host friendly.
// ============================================================

declare(strict_types=1);

// Guarded like whatsapp.php — refuse direct/unauthorised access.
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Forbidden');
}

// ── QR code helpers ───────────────────────────────────────────
/**
 * The URL encoded into a claim's QR code. Scanning it opens the
 * pickup-verification page, so the security office can confirm the
 * claim at the point of handover.
 */
function claim_qr_url(string $ref): string
{
    return APP_URL . '/pages/verify_pickup.php?ref=' . urlencode($ref);
}

/**
 * Generate a QR code PNG (binary string) for the given payload.
 * Error-correction level M + quiet zone margin keep it scannable on
 * paper and phone screens. Returns '' when the library is missing.
 */
function claim_qr_png(string $ref, int $size = 420): string
{
    // Deliberately degrades to '' (rather than throwing) so pages can
    // skip the <img> gracefully on installs without the composer lib.
    if (!class_exists(\Endroid\QrCode\QrCode::class)) {
        return '';
    }
    try {
        $qr = new \Endroid\QrCode\QrCode(
            claim_qr_url($ref),
            errorCorrectionLevel: \Endroid\QrCode\ErrorCorrectionLevel::Medium,
            size: max(128, $size),
            margin: 8,
        );
        return (new \Endroid\QrCode\Writer\PngWriter())->write($qr)->getString();
    } catch (\Throwable $e) {
        log_exception($e);
        return '';
    }
}

/**
 * Data URI for inline <img> tags — avoids a temp file per request.
 */
function claim_qr_data_uri(string $ref, int $size = 320): string
{
    $png = claim_qr_png($ref, $size);
    return $png !== '' ? 'data:image/png;base64,' . base64_encode($png) : '';
}

// ── Receipt data ──────────────────────────────────────────────
/**
 * Load everything needed to render a claim receipt: the claim itself
 * plus the item, claimant, finder and category/location names.
 * Returns null when the claim does not exist.
 */
function claim_receipt_data(int $claimId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT cl.*, i.title AS item_title,
                i.description AS item_description, i.date_occurred,
                i.user_id AS finder_id,
                c.name AS category_name, l.name AS location_name,
                u.full_name AS claimant_name, u.email AS claimant_email,
                u.student_id AS claimant_student_id
         FROM claims cl
         JOIN items i   ON i.id = cl.item_id
         JOIN users u   ON u.id = cl.claimant_id
         LEFT JOIN categories c ON c.id = i.category_id
         LEFT JOIN locations  l ON l.id = i.location_id
         WHERE cl.id=?"
    );
    $stmt->execute([$claimId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Who may view/download a claim's receipt? The claimant, the finder
 * (item reporter), and staff (admin/security) all may.
 */
function can_view_claim_receipt(array $user, array $receipt): bool
{
    $role = $user['role'] ?? '';
    if (in_array($role, ['admin', 'security'], true)) {
        return true;
    }
    return (int)($receipt['claimant_id'] ?? 0) === (int)$user['id']
        || (int)($receipt['finder_id'] ?? 0) === (int)$user['id'];
}

// ── PDF receipt (FPDF) ────────────────────────────────────────
/**
 * Render a printable A5 claim receipt as a PDF string. Includes the
 * reference code, item + claimant details and the verification QR.
 * Falls back to English-only text when iconv is unavailable.
 */
function claim_receipt_pdf(array $c): string
{
    if (!class_exists('FPDF')) {
        throw new RuntimeException('FPDF is not installed — run `composer install`.');
    }

    // FPDF's core fonts are Latin-1 — transliterate UTF-8 safely.
    $t = static function (string $s): string {
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        $conv = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s);
        return $conv === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $conv;
    };

    $pdf = new FPDF('P', 'mm', 'A5');
    $pdf->SetMargins(12, 12, 12);
    $pdf->AddPage();

    // ── Header band ──
    $pdf->SetFillColor(194, 65, 12);   // brand orange
    $pdf->Rect(0, 0, 148, 26, 'F');
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 13);
    $pdf->SetXY(12, 6);
    $pdf->Cell(0, 7, $t((string)APP_NAME), 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetX(12);
    $pdf->Cell(0, 5, $t((string)APP_TAGLINE), 0, 1);
    $pdf->SetFont('Helvetica', 'B', 17);
    $pdf->SetXY(12, 14);
    $pdf->Cell(0, 10, 'CLAIM RECEIPT', 0, 1);

    // ── Reference + status ──
    $pdf->SetTextColor(28, 25, 23);
    $pdf->Ln(6);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(30, 7, 'Reference:', 0, 0);
    $pdf->SetFont('Courier', 'B', 13);
    $pdf->SetTextColor(194, 65, 12);
    $pdf->Cell(0, 7, $t((string)($c['reference_code'] ?? '—')), 0, 1);
    $pdf->SetTextColor(28, 25, 23);
    $pdf->SetFont('Helvetica', '', 8);
    $pdf->Cell(0, 5, 'Status: ' . strtoupper((string)($c['status'] ?? '')) . '  ·  Approved ' . $t(fmt_date($c['reviewed_at'] ?? null)), 0, 1);

    // ── Item details ──
    $pdf->Ln(3);
    $pdf->SetFillColor(245, 245, 244);
    $pdf->Rect(12, $pdf->GetY(), 124, 6, 'F');
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetX(12);
    $pdf->Cell(0, 6, 'ITEM', 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $rows = [
        'Item'      => $c['item_title'] ?? '',
        'Category'  => $c['category_name'] ?? '',
        'Location'  => $c['location_name'] ?? '',
        'Reported'  => $t(fmt_date($c['date_occurred'] ?? null)),
        'Description' => mb_strlen((string)($c['item_description'] ?? '')) > 90
            ? mb_substr((string)$c['item_description'], 0, 90) . '…'
            : (string)($c['item_description'] ?? ''),
    ];
    foreach ($rows as $label => $val) {
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell(22, 5, $t($label), 0, 0);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->MultiCell(102, 5, $t((string)$val), 0, 1);
    }

    // ── Claimant details ──
    $pdf->Ln(2);
    $pdf->SetFillColor(245, 245, 244);
    $pdf->Rect(12, $pdf->GetY(), 124, 6, 'F');
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetX(12);
    $pdf->Cell(0, 6, 'CLAIMANT', 0, 1);
    $pdf->SetFont('Helvetica', '', 8);
    $claimant = trim((string)($c['claimant_name'] ?? ''))
        . ($c['claimant_student_id'] ? '  (' . $t((string)$c['claimant_student_id']) . ')' : '');
    $pdf->Cell(0, 5, $t($claimant), 0, 1);
    $pdf->Cell(0, 5, $t((string)($c['claimant_email'] ?? '')), 0, 1);

    // ── QR ──
    $png = claim_qr_png((string)($c['reference_code'] ?? ''), 380);
    if ($png !== '') {
        $tmp = tempnam(sys_get_temp_dir(), 'aru_qr_');
        // FPDF 1.9 embeds palette PNGs fine but rejects alpha/truecolor
        // PNGs — endroid's default 16-colour palette output is compatible.
        if ($tmp !== false && file_put_contents($tmp, $png) !== false) {
            $y = $pdf->GetY() + 3;
            $pdf->Image($tmp, 148 / 2 - 26, $y, 52, 52, 'PNG');
            @unlink($tmp);
            $pdf->SetY($y + 56);
            $pdf->SetFont('Helvetica', 'B', 7);
            $pdf->Cell(0, 4, 'Scan to verify this claim at pickup', 0, 1, 'C');
            $pdf->SetFont('Helvetica', '', 6);
            $pdf->Cell(0, 4, $t(claim_qr_url((string)($c['reference_code'] ?? ''))), 0, 1, 'C');
        }
    }

    // ── Footer ──
    $pdf->Ln(2);
    $pdf->SetDrawColor(217, 119, 6);
    $pdf->Line(12, $pdf->GetY(), 136, $pdf->GetY());
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', '', 7);
    $pdf->SetTextColor(90, 90, 90);
    $pdf->MultiCell(124, 3.5, $t(
        'Present this receipt together with your student/staff ID at the ' . APP_NAME
        . ' office to collect the item. This receipt was generated on ' . date('Y-m-d H:i')
        . '. Keep the reference code private — it proves your claim.'
    ), 0, 1);

    return $pdf->Output('S');
}
