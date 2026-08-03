<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Forbidden');
}
// ============================================================
// includes/whatsapp.php — WhatsApp notifications via CallMeBot
// Free API: https://api.callmebot.com/whatsapp.php
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

// ─── CORE SENDER ─────────────────────────────────────────────
/**
 * Send a WhatsApp message via CallMeBot API.
 *
 * @param string $phone   Recipient phone (will be URL-encoded)
 * @param string $api_key CallMeBot API key
 * @param string $text    Message body (will be URL-encoded)
 * @return bool           True on success
 */
function send_whatsapp(string $phone, string $api_key, string $text): bool {
    $url = 'https://api.callmebot.com/whatsapp.php?phone='
         . urlencode($phone)
         . '&text=' . urlencode($text)
         . '&apikey=' . urlencode($api_key);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'ARU-Lost-Found/1.0',
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        error_log("WhatsApp cURL error: $error");
        return false;
    }

    // CallMeBot returns 200 on success; some error cases return text starting with "Error"
    if ($http_code !== 200 || stripos($response, 'Error') === 0) {
        error_log("WhatsApp API error (HTTP $http_code): " . substr($response, 0, 200));
        return false;
    }

    return true;
}

// ─── PHONE FORMATTING ────────────────────────────────────────
/**
 * Normalize phone number: if it starts with 0, prepend +255 (Tanzania).
 */
function wa_format_phone(string $phone): string {
    $phone = trim($phone);
    if ($phone === '') return '';
    // Strip any non-digit except leading +
    $phone = '+' . preg_replace('/[^0-9]/', '', $phone);
    // If original started with 0 (now +0), replace +0 with +255
    if (strpos($phone, '+0') === 0) {
        $phone = '+255' . substr($phone, 2);
    }
    return $phone;
}

// ─── GET USER WHATSAPP INFO ─────────────────────────────────
function wa_user_info(int $user_id): ?array {
    $stmt = db()->prepare("SELECT phone, wa_api_key, notify_whatsapp FROM users WHERE id=?");
    $stmt->execute([$user_id]);
    $row = $stmt->fetch();
    if (!$row) return null;

    // Only proceed if WhatsApp is enabled and API key exists
    if (empty($row['notify_whatsapp']) || empty($row['wa_api_key'])) {
        return null;
    }

    $phone = wa_format_phone($row['phone']);
    if ($phone === '') return null;

    return [
        'phone'   => $phone,
        'api_key' => $row['wa_api_key'],
    ];
}

// ─── MESSAGE BUILDER ─────────────────────────────────────────
function wa_build_message(string $body): string {
    return "🔔 *ARU Lost & Found*\n\n" . $body;
}

// ─── NOTIFICATION FUNCTIONS ─────────────────────────────────

/**
 * Notify a lost-item reporter via WhatsApp about a possible match.
 */
function wa_match(int $user_id, string $lost_title, string $found_title, int $found_id): void {
    $info = wa_user_info($user_id);
    if (!$info) return;

    $url = APP_URL . "/pages/item_detail.php?id=" . $found_id;
    $msg = wa_build_message(
        "*Match Found!*\n"
        . "A found item may match your lost report.\n\n"
        . "*Your Lost Item:* $lost_title\n"
        . "*Found Item:* $found_title\n\n"
        . "View details: $url"
    );

    send_whatsapp($info['phone'], $info['api_key'], $msg);
}

/**
 * Notify a finder via WhatsApp that a claim was submitted on their found item.
 */
function wa_claim_received(int $finder_id, string $item_title, int $item_id): void {
    $info = wa_user_info($finder_id);
    if (!$info) return;

    $url = APP_URL . "/pages/item_detail.php?id=" . $item_id;
    $msg = wa_build_message(
        "*New Claim Received*\n"
        . "Someone has claimed your found item: *$item_title*.\n\n"
        . "The administrator will verify the claim against your ownership clues before approving it.\n\n"
        . "View your item: $url"
    );

    send_whatsapp($info['phone'], $info['api_key'], $msg);
}

/**
 * Notify a claimant via WhatsApp that their claim was approved.
 */
function wa_claim_approved(int $claimant_id, string $item_title, string $ref_code): void {
    $info = wa_user_info($claimant_id);
    if (!$info) return;

    $url = APP_URL . "/pages/item_detail.php";
    $msg = wa_build_message(
        "*Claim Approved!*\n"
        . "Your claim for *$item_title* has been approved.\n\n"
        . "*Reference Code:* $ref_code\n\n"
        . "Visit the ARU Security Post with your ID and reference code to collect your item.\n\n"
        . "Details: $url"
    );

    send_whatsapp($info['phone'], $info['api_key'], $msg);
}

/**
 * Notify a claimant via WhatsApp that their claim was rejected.
 */
function wa_claim_rejected(int $claimant_id, string $item_title, string $reason): void {
    $info = wa_user_info($claimant_id);
    if (!$info) return;

    $msg = wa_build_message(
        "*Claim Not Approved*\n"
        . "Your claim for *$item_title* was not approved.\n\n"
        . "*Reason:* $reason\n\n"
        . "If you believe this is incorrect, please contact the ARU Security Office."
    );

    send_whatsapp($info['phone'], $info['api_key'], $msg);
}
