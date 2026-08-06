<?php
// ============================================================
// api/telegram_webhook.php — Telegram bot webhook
//
// Telegram POSTs every update the bot receives here. We handle the
// pairing flow:
//
//   /start <CODE>  — link this chat to the account that generated CODE
//   /stop          — unlink this chat from any account
//   /help          — show what the bot can do
//
// The endpoint must be registered with Telegram via setWebhook,
// passing the same secret token (see admin/settings.php). Requests
// without a matching X-Telegram-Bot-Api-Secret-Token header are
// rejected unless no secret is configured yet.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/telegram.php';

// ── Secret-token check ───────────────────────────────────────
$expected = tg_webhook_secret();
$given    = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($expected !== '' && !hash_equals($expected, (string)$given)) {
    http_response_code(403);
    exit('Forbidden');
}

// Throttle command handling per IP. Before a webhook secret is set the
// endpoint is open (bootstrap state), so this stops anyone from brute-
// forcing pairing codes or spamming /stop against the DB.
$rlKey = 'tg_webhook_rl_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'));
$rlFile = cache_dir() . '/' . $rlKey . '.log';
$now = time();
$hits = is_file($rlFile)
    ? array_values(array_filter(array_map('intval', file($rlFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []), static fn ($t) => $t > $now - 60))
    : [];
if (count($hits) >= 60) {
    http_response_code(429);
    exit('Too many requests');
}
$hits[] = $now;
@file_put_contents($rlFile, implode("\n", $hits) . "\n");

// ── Parse the update ─────────────────────────────────────────
$raw = (string)file_get_contents('php://input');
$update = json_decode($raw, true);
if (!is_array($update)) {
    http_response_code(400);
    exit('Bad request');
}

$message = $update['message'] ?? null;
if (!is_array($message) || !isset($message['chat']['id']) || !isset($message['text'])) {
    exit; // not a text message — nothing to do
}

$chatId = (string)$message['chat']['id'];
$text   = trim((string)$message['text']);
$firstName = e((string)($message['from']['first_name'] ?? 'there'));

// ── Commands ─────────────────────────────────────────────────
if (preg_match('/^\/start(?:\s+([A-Za-z0-9]+))?\s*$/i', $text, $m)) {
    $code = strtoupper(trim($m[1] ?? ''));
    if ($code === '') {
        send_telegram($chatId, tg_build_message(
            '👋 Hi ' . $firstName . '! To link this chat to your ' . e(APP_NAME)
            . ' account, open your <b>Notification Settings</b> on the site,'
            . ' generate a pairing code, then send it here as:'
            . "\n\n<code>/start YOUR-CODE</code>"
        ));
        exit;
    }

    $userId = tg_consume_pair_code($code, $chatId);
    if ($userId === null) {
        send_telegram($chatId, tg_build_message(
            '❌ That pairing code is invalid or has expired. Generate a fresh one'
            . ' from <b>Notification Settings</b> on the ' . e(APP_NAME) . ' site and try again.'
        ));
        exit;
    }

    $stmt = db()->prepare('SELECT full_name FROM users WHERE id=?');
    $stmt->execute([$userId]);
    $name = e((string)($stmt->fetchColumn() ?: 'there'));

    send_telegram($chatId, tg_build_message(
        '✅ Chat linked, ' . $name . '! You will now receive alerts here.'
        . "\n\nSend <code>/stop</code> anytime to unlink."
    ));
    exit;
}

if (preg_match('/^\/stop\b/i', $text)) {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE telegram_chat_id=?');
    $stmt->execute([$chatId]);
    $userId = $stmt->fetchColumn();
    if ($userId !== false) {
        tg_unlink((int)$userId);
        send_telegram($chatId, tg_build_message('👋 Chat unlinked. You will no longer receive alerts here.'));
    } else {
        send_telegram($chatId, tg_build_message('ℹ️ This chat is not linked to any account.'));
    }
    exit;
}

if (preg_match('/^\/help\b/i', $text)) {
    send_telegram($chatId, tg_build_message(
        '🤖 <b>How to use this bot</b>' . "\n"
        . '/start CODE — link this chat to your account' . "\n"
        . '/stop — unlink this chat' . "\n"
        . '/help — show this message'
    ));
    exit;
}

// Unknown command — ignore quietly (Telegram bots shouldn't shout).
exit;
