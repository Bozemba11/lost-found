<?php
// ============================================================
// admin/export.php — Export items/claims as CSV
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');

$type = sanitize($_GET['type'] ?? '');
$pdo  = db();

switch ($type) {
    case 'open':
        $rows = $pdo->query("
            SELECT i.id, i.type, i.title, i.description, c.name AS category,
                   l.name AS location, i.date_occurred, i.status,
                   i.ownership_verification,
                   u.full_name AS reporter, u.email AS reporter_email, i.created_at
            FROM items i
            JOIN categories c ON c.id=i.category_id
            JOIN locations  l ON l.id=i.location_id
            JOIN users      u ON u.id=i.user_id
            WHERE i.status='open'
            ORDER BY i.created_at DESC
        ")->fetchAll();
        $filename = 'aru_open_items_' . date('Y-m-d') . '.csv';
        $headers  = ['ID','Type','Title','Description','Category','Location','Date','Status','Verification Detail','Reporter','Email','Reported At'];
        break;

    case 'resolved':
        $rows = $pdo->query("
            SELECT i.id, i.type, i.title, c.name AS category,
                   l.name AS location, i.date_occurred, i.status, i.updated_at,
                   u.full_name AS reporter, u.email
            FROM items i
            JOIN categories c ON c.id=i.category_id
            JOIN locations  l ON l.id=i.location_id
            JOIN users      u ON u.id=i.user_id
            WHERE i.status='resolved'
            ORDER BY i.updated_at DESC
        ")->fetchAll();
        $filename = 'aru_resolved_items_' . date('Y-m-d') . '.csv';
        $headers  = ['ID','Type','Title','Category','Location','Date Lost/Found','Status','Resolved At','Reporter','Reporter Email'];
        break;

    case 'claims':
        $rows = $pdo->query("
            SELECT cl.id, i.title AS item_title, i.type AS item_type,
                   u.full_name AS claimant, u.email AS claimant_email,
                   u.student_id, cl.status, cl.reference_code,
                   cl.proof_description, cl.admin_note, cl.created_at
            FROM claims cl
            JOIN items i ON i.id=cl.item_id
            JOIN users  u ON u.id=cl.claimant_id
            ORDER BY cl.created_at DESC
        ")->fetchAll();
        $filename = 'aru_claims_' . date('Y-m-d') . '.csv';
        $headers  = ['Claim ID','Item','Item Type','Claimant','Email','Reg No.','Status','Reference Code','Proof','Admin Note','Submitted At'];
        break;

    default:
        set_flash('error','Invalid export type.');
        header("Location: " . APP_URL . "/admin/dashboard.php"); exit;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel

// Neutralise CSV formula injection: a cell that begins with =, +, - or @
// is treated by Excel/Sheets as a formula. We prefix it with a single quote
// so it is rendered as plain text instead of being executed.
$sanitise = static function (?string $value) {
    if ($value === null) return '';
    if (isset($value[0]) && strspn($value[0], "=+-@\t\r") === 1) {
        $value = "'" . $value;
    }
    return $value;
};

fputcsv($out, $headers);
foreach ($rows as $row) {
    fputcsv($out, array_map($sanitise, $row));
}
fclose($out);
exit;
