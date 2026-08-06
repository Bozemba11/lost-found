<?php
// ============================================================
// includes/mailer.php — Transactional email via PHPMailer
//
// Credentials come from the environment (config/app.php):
//   SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_SECURE
//
// When SMTP is not configured — or the PHPMailer dependency
// (vendor/) is missing, e.g. a fresh clone where vendor/ is
// gitignored — the app still keeps working:
//   • In DEV modes (APP_ENV = local/dev/development) the full
//     rendered email is saved to storage/dev-mailbox/ and viewed at
//     /dev/mailbox.php — a MailHog-style mailbox, no SMTP server.
//   • Otherwise a one-line notice is appended to storage/logs/mail.log.
// A missing dependency is never a fatal error.
// ============================================================

declare(strict_types=1);

$mailerAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($mailerAutoload)) {
    require_once $mailerAutoload;
    define('MAILER_AVAILABLE', true);
} else {
    define('MAILER_AVAILABLE', false);
}

function smtp_configured(): bool
{
    return SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '';
}

function mailer_available(): bool
{
    return MAILER_AVAILABLE && class_exists('\PHPMailer\PHPMailer\PHPMailer');
}

/**
 * Compatibility helper used by auth/forgot_password.php:
 * send_email($to, $name, $subject, $html).
 */
function send_email(string $to, string $name, string $subject, string $html): bool
{
    return send_mail($to, $subject, $html);
}

/**
 * Write a rendered mail to the local dev mailbox (storage/dev-mailbox/)
 * so it can be inspected in a browser at /dev/mailbox.php.
 */
function dev_mailbox_store(string $to, string $subject, string $html): void
{
    $dir = dirname(__DIR__) . '/storage/dev-mailbox';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
    @file_put_contents(
        $dir . '/' . $id . '.json',
        json_encode([
            'id'         => $id,
            'created_at' => date(DATE_ATOM),
            'to'         => $to,
            'subject'    => $subject,
            'html'       => $html,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function send_mail(string $to, string $subject, string $html): bool
{
    if (!smtp_configured() || !mailer_available()) {
        // In dev, deliver to the local mailbox instead of dropping the mail.
        if (is_dev_env()) {
            dev_mailbox_store($to, $subject, $html);
            return true;
        }
        $reason = !smtp_configured() ? 'SMTP not configured' : 'PHPMailer dependency (vendor/) missing';
        @file_put_contents(
            dirname(__DIR__) . '/storage/logs/mail.log',
            '[' . date('c') . "] {$reason} — skipped mail to {$to}: {$subject}" . PHP_EOL,
            FILE_APPEND
        );
        return false;
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->Port       = SMTP_PORT;
        $mail->Port       = SMTP_PORT;
        $mail->SMTPSecure = SMTP_SECURE; // 'tls' | 'ssl' | ''
        $mail->CharSet    = 'UTF-8';
        // Cap connection/read timeouts so a slow/hung SMTP server never
        // blocks the request or the background match worker for long.
        $mail->Timeout = 5;

        $mail->setFrom(SMTP_FROM !== '' ? SMTP_FROM : SMTP_USER, SMTP_FROM_NAME !== '' ? SMTP_FROM_NAME : APP_NAME);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $html));

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        if (function_exists('log_exception')) {
            log_exception($e);
        }
        return false;
    }
}

// ── Message builders ────────────────────────────────────────
function mail_layout(string $title, string $bodyHtml): string
{
    $name = e(APP_NAME);
    $url  = e(APP_URL);
    return <<<HTML
    <div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden">
      <div style="background:#1e3a8a;color:#fff;padding:18px 24px;font-size:18px;font-weight:bold">{$name}</div>
      <div style="padding:24px">
        <h2 style="margin:0 0 12px;font-size:18px;color:#111827">{$title}</h2>
        <div style="color:#374151;font-size:14px;line-height:1.6">{$bodyHtml}</div>
        <p style="margin:24px 0 0;color:#6b7280;font-size:12px">
          <a href="{$url}" style="color:#1e3a8a">{$url}</a> · ARU Lost &amp; Found
        </p>
      </div>
    </div>
    HTML;
}

function notify_claim_received(string $email, string $name, string $itemTitle, int $claimId, int $itemId): void
{
    $url = APP_URL . '/pages/item_detail.php?id=' . $itemId;
    $html = mail_layout(
        'A claim was submitted on your found item',
        "<p>Hi " . e($name) . ",</p>
         <p>Someone has submitted a claim for your found item <strong>" . e($itemTitle) . "</strong> (claim #{$claimId}).</p>
         <p>The administrator will verify the claim against the ownership clues you recorded, then approve or reject it. No action is needed from you.</p>
         <p><a href=\"{$url}\" style=\"color:#1e3a8a\">View your item</a></p>"
    );
    send_mail($email, 'New claim on your found item — ' . APP_NAME, $html);
}

function notify_claim_approved(string $email, string $name, string $itemTitle, string $ref): void
{
    $html = mail_layout(
        'Your claim has been approved!',
        "<p>Hi " . e($name) . ",</p>
         <p>Your claim for <strong>" . e($itemTitle) . "</strong> has been <strong>approved</strong>.</p>
         <p>Your reference code is <strong style=\"font-size:16px\">" . e($ref) . "</strong> — quote it when collecting the item.</p>"
    );
    send_mail($email, 'Claim approved — ' . APP_NAME, $html);
}

function notify_claim_rejected(string $email, string $name, string $itemTitle, string $reason = ''): void
{
    $reasonText = $reason !== '' ? " The reason given: " . e($reason) : '';
    $html = mail_layout(
        'Update on your claim',
        "<p>Hi " . e($name) . ",</p>
         <p>Unfortunately your claim for <strong>" . e($itemTitle) . "</strong> was not approved.{$reasonText}</p>"
    );
    send_mail($email, 'Claim update — ' . APP_NAME, $html);
}

function notify_custody(string $email, string $name, string $itemTitle, int $itemId): void
{
    $url  = APP_URL . '/pages/item_detail.php?id=' . $itemId;
    $html = mail_layout(
        'Your found item is now in custody',
        "<p>Hi " . e($name) . ",</p>
         <p><strong>" . e($itemTitle) . "</strong> has been moved to the Security Office for safe keeping.</p>
         <p><a href=\"{$url}\" style=\"color:#1e3a8a\">View item</a></p>"
    );
    send_mail($email, 'Item in custody — ' . APP_NAME, $html);
}

function notify_resolved(string $email, string $name, string $itemTitle, int $itemId): void
{
    $url  = APP_URL . '/pages/item_detail.php?id=' . $itemId;
    $html = mail_layout(
        'Item resolved',
        "<p>Hi " . e($name) . ",</p>
         <p>Your item <strong>" . e($itemTitle) . "</strong> has been marked as resolved. Thank you for using " . e(APP_NAME) . "!</p>
         <p><a href=\"{$url}\" style=\"color:#1e3a8a\">View item</a></p>"
    );
    send_mail($email, 'Item resolved — ' . APP_NAME, $html);
}

function notify_match(string $email, string $name, string $lostTitle, string $foundTitle, int $foundId): void
{
    $url  = APP_URL . '/pages/item_detail.php?id=' . $foundId;
    $html = mail_layout(
        'Possible match for your lost item',
        "<p>Hi " . e($name) . ",</p>
         <p>Your lost report <strong>" . e($lostTitle) . "</strong> may match the found item <strong>" . e($foundTitle) . "</strong>.</p>
         <p><a href=\"{$url}\" style=\"color:#1e3a8a\">Review the possible match</a></p>"
    );
    send_mail($email, 'Possible match — ' . APP_NAME, $html);
}

function notify_match_found(string $email, string $name, string $foundTitle, string $lostTitle, int $lostId): void
{
    $url  = APP_URL . '/pages/item_detail.php?id=' . $lostId;
    $html = mail_layout(
        "You may have found someone's lost item",
        "<p>Hi " . e($name) . ",</p>
         <p>Your found report <strong>" . e($foundTitle) . "</strong> may match the lost item <strong>" . e($lostTitle) . "</strong>.</p>
         <p><a href=\"{$url}\" style=\"color:#1e3a8a\">Review the possible match</a></p>"
    );
    send_mail($email, 'Possible match — ' . APP_NAME, $html);
}
