<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Forbidden');
}
// ============================================================
// includes/telegram.php — Telegram bot notifications
//
// Bot created via @BotFather; its token is stored in the settings
// table (admin/settings.php → key "telegram_bot_token") or via the
// TELEGRAM_BOT_TOKEN env var as a fallback. Users link their Telegram
// account with a one-time pairing code (see api/telegram_webhook.php).
//
// Override TELEGRAM_API_BASE in tests to point at a mock server.
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

// ─── CONFIG ───────────────────────────────────────────────────
function tg_bot_token(): string
{
    $stored = get_setting('telegram_bot_token', '');
    return $stored !== '' ? (string)$stored : (string)env('TELEGRAM_BOT_TOKEN', '');
}

/** Secret token shared with Telegram when registering the webhook. */
function tg_webhook_secret(): string
{
    $stored = get_setting('telegram_webhook_secret', '');
    return $stored !== '' ? (string)$stored : (string)env('TELEGRAM_WEBHOOK_SECRET', '');
}

/** API base — overridable in tests via TELEGRAM_API_BASE. */
function tg_api_base(): string
{
    return rtrim((string)env('TELEGRAM_API_BASE', 'https://api.telegram.org'), '/');
}

// ─── CORE SENDER ─────────────────────────────────────────────
/**
 * Send a text message to a Telegram chat via the Bot API.
 * Returns true on success; failures are logged, never thrown.
 */
function send_telegram(string $chatId, string $text, string $parseMode = 'HTML'): bool
{
    $token = tg_bot_token();
    if ($token === '' || $chatId === '' || $text === '') {
        return false;
    }

    $payload = [
        'chat_id'                  => $chatId,
        'text'                     => $text,
        'disable_web_page_preview' => true,
    ];
    if ($parseMode !== '') {
        $payload['parse_mode'] = $parseMode;
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => tg_api_base() . '/bot' . $token . '/sendMessage',
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'ARU-Lost-Found/1.0',
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);

    if ($error) {
        error_log("Telegram cURL error: $error");
        return false;
    }
    $decoded = json_decode((string)$response, true);
    if ($http_code !== 200 || empty($decoded['ok'])) {
        error_log('Telegram API error (HTTP ' . $http_code . '): ' . substr((string)$response, 0, 200));
        return false;
    }
    return true;
}

// ─── PAIRING ─────────────────────────────────────────────────
/**
 * Generate a single-use pairing code for a user. The user sends
 * "/start CODE" to the bot; api/telegram_webhook.php consumes it.
 */
function tg_new_pair_code(int $userId): string
{
    $pdo  = db();
    $code = strtoupper(bin2hex(random_bytes(5))); // 10 hex chars

    $pdo->prepare('DELETE FROM telegram_pair_codes WHERE user_id=? AND used=0')
        ->execute([$userId]); // one pending code per user

    $pdo->prepare(
        'INSERT INTO telegram_pair_codes (user_id, code, expires_at) VALUES (?,?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
    )->execute([$userId, $code]);
    return $code;
}

/** Look up a pending (unused, unexpired) code. Returns user_id or null. */
function tg_find_pair_code(string $code): ?int
{
    $stmt = db()->prepare(
        'SELECT user_id FROM telegram_pair_codes
         WHERE code=? AND used=0 AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([strtoupper(trim($code))]);
    $userId = $stmt->fetchColumn();
    return $userId === false ? null : (int)$userId;
}

/**
 * Mark a code used and bind the chat id to the user. Atomic: the
 * UPDATE only claims the code while it is still unused, so two
 * concurrent /start deliveries of the same code cannot both win.
 */
function tg_consume_pair_code(string $code, string $chatId): ?int
{
    $pdo = db();
    $userId = tg_find_pair_code($code);
    if ($userId === null) {
        return null;
    }
    $upd = $pdo->prepare('UPDATE telegram_pair_codes SET used=1 WHERE code=? AND used=0');
    $upd->execute([strtoupper(trim($code))]);
    if ($upd->rowCount() !== 1) {
        return null; // already consumed by a concurrent request
    }
    $pdo->prepare('UPDATE users SET telegram_chat_id=? WHERE id=?')->execute([$chatId, $userId]);
    return $userId;
}

/** Drop the chat binding for a user. */
function tg_unlink(int $userId): void
{
    db()->prepare('UPDATE users SET telegram_chat_id=NULL WHERE id=?')->execute([$userId]);
}

// ─── USER LOOKUP ─────────────────────────────────────────────
/**
 * Return the linked chat id for a user IF the Telegram channel is
 * enabled in their notification preferences. Null otherwise.
 */
function tg_user_chat_id(int $userId): ?string
{
    $prefs = get_notification_prefs($userId);
    if (empty($prefs['telegram'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT telegram_chat_id FROM users WHERE id=?');
    $stmt->execute([$userId]);
    $chatId = $stmt->fetchColumn();
    return $chatId !== false && $chatId !== null && $chatId !== '' ? (string)$chatId : null;
}

// ─── MESSAGE BUILDER ─────────────────────────────────────────
/** Wrap a message body with the app header. HTML-safe (escaped). */
function tg_build_message(string $body): string
{
    return '🔔 <b>' . e(APP_NAME) . '</b>' . "\n\n" . $body;
}

// ─── NOTIFICATION FUNCTIONS ─────────────────────────────────

/** Notify a finder via Telegram that a claim was submitted on their item. */
function tg_claim_received(int $finder_id, string $item_title, int $item_id): void
{
    $chatId = tg_user_chat_id($finder_id);
    if (!$chatId) {
        return;
    }
    $url = APP_URL . '/pages/item_detail.php?id=' . $item_id;
    send_telegram($chatId, tg_build_message(
        '📥 <b>New Claim Received</b>' . "\n"
        . 'Someone has claimed your found item: <b>' . e($item_title) . '</b>.' . "\n\n"
        . 'The administrator will verify the claim against your ownership clues before approving it.' . "\n\n"
        . 'View item: ' . $url
    ));
}

/** Notify a claimant via Telegram that their claim was approved. */
function tg_claim_approved(int $claimant_id, string $item_title, string $ref_code): void
{
    $chatId = tg_user_chat_id($claimant_id);
    if (!$chatId) {
        return;
    }
    $url = APP_URL . '/pages/item_detail.php';
    send_telegram($chatId, tg_build_message(
        '✅ <b>Claim Approved!</b>' . "\n"
        . 'Your claim for <b>' . e($item_title) . '</b> has been approved.' . "\n\n"
        . '<b>Reference Code:</b> <code>' . e($ref_code) . '</code>' . "\n\n"
        . 'Visit the ARU Security Post with your ID and reference code to collect your item.' . "\n\n"
        . 'Details: ' . $url
    ));
}

/** Notify a claimant via Telegram that their claim was rejected. */
function tg_claim_rejected(int $claimant_id, string $item_title, string $reason): void
{
    $chatId = tg_user_chat_id($claimant_id);
    if (!$chatId) {
        return;
    }
    send_telegram($chatId, tg_build_message(
        '❌ <b>Claim Not Approved</b>' . "\n"
        . 'Your claim for <b>' . e($item_title) . '</b> was not approved.' . "\n\n"
        . '<b>Reason:</b> ' . e($reason) . "\n\n"
        . 'If you believe this is incorrect, please contact the ARU Security Office.'
    ));
}

/** Notify one reporter about a potential match. */
function tg_match_alert(int $userId, string $theirTitle, string $otherTitle, int $otherItemId): void
{
    $chatId = tg_user_chat_id($userId);
    if (!$chatId) {
        return;
    }
    $url = APP_URL . '/pages/item_detail.php?id=' . $otherItemId;
    send_telegram($chatId, tg_build_message(
        '🔎 <b>Possible Match</b>' . "\n"
        . 'Your report <b>' . e($theirTitle) . '</b> may match <b>' . e($otherTitle) . '</b>.' . "\n\n"
        . 'View: ' . $url
    ));
}

/** Notify a user that a new item matches one of their saved searches. */
function tg_saved_search_match(int $userId, string $searchLabel, string $itemTitle, int $itemId): void
{
    $chatId = tg_user_chat_id($userId);
    if (!$chatId) {
        return;
    }
    $url = APP_URL . '/pages/item_detail.php?id=' . $itemId;
    send_telegram($chatId, tg_build_message(
        '⭐ <b>Saved Search Hit</b>' . "\n"
        . 'A new report may match your saved search'
        . ($searchLabel !== '' ? ' <b>' . e($searchLabel) . '</b>' : '') . ':' . "\n"
        . '<b>' . e($itemTitle) . '</b>' . "\n\n"
        . 'View: ' . $url
    ));
}
