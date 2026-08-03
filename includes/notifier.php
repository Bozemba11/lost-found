<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Forbidden');
}
// ============================================================
// includes/notifier.php — Unified multi-channel notification
// Fires email AND WhatsApp for every event.
// All failures are logged — never thrown.
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/whatsapp.php';

// ─── MATCH NOTIFICATIONS ────────────────────────────────────

/**
 * Notify ALL channels about a found-item match.
 *
 * @param int    $user_id     Lost-item reporter user ID (for WhatsApp)
 * @param string $email       Lost-item reporter email (for email)
 * @param string $name        Lost-item reporter full name
 * @param string $lost_title  Title of lost item
 * @param string $found_title Title of found item
 * @param int    $found_id    ID of found item
 */
function notify_all_match(int $user_id, string $email, string $name, string $lost_title, string $found_title, int $found_id): void {
    try {
        notify_match($email, $name, $lost_title, $found_title, $found_id);
    } catch (\Throwable $e) {
        error_log("notifier: notify_match($user_id) failed: " . $e->getMessage());
    }
    try {
        wa_match($user_id, $lost_title, $found_title, $found_id);
    } catch (\Throwable $e) {
        error_log("notifier: wa_match($user_id) failed: " . $e->getMessage());
    }
}

// ─── CLAIM NOTIFICATIONS ────────────────────────────────────

/**
 * Notify ALL channels that a claim was received on a found item.
 *
 * @param int    $finder_id  User ID of the finder (for WhatsApp)
 * @param string $email      Finder's email (for email)
 * @param string $name       Finder's full name
 * @param string $item_title Title of the found item
 * @param int    $claim_id   ID of the claim
 * @param int    $item_id    ID of the found item
 */
function notify_all_claim_received(int $finder_id, string $email, string $name, string $item_title, int $claim_id, int $item_id): void {
    try {
        notify_claim_received($email, $name, $item_title, $claim_id, $item_id);
    } catch (\Throwable $e) {
        error_log("notifier: notify_claim_received($finder_id) failed: " . $e->getMessage());
    }
    try {
        wa_claim_received($finder_id, $item_title, $item_id);
    } catch (\Throwable $e) {
        error_log("notifier: wa_claim_received($finder_id) failed: " . $e->getMessage());
    }
}

/**
 * Notify ALL channels that a claim was approved.
 *
 * @param int    $claimant_id  User ID of the claimant (for WhatsApp)
 * @param string $email        Claimant's email (for email)
 * @param string $name         Claimant's full name
 * @param string $item_title   Title of the claimed item
 * @param string $ref_code     Approval reference code
 */
function notify_all_claim_approved(int $claimant_id, string $email, string $name, string $item_title, string $ref_code): void {
    try {
        notify_claim_approved($email, $name, $item_title, $ref_code);
    } catch (\Throwable $e) {
        error_log("notifier: notify_claim_approved($claimant_id) failed: " . $e->getMessage());
    }
    try {
        wa_claim_approved($claimant_id, $item_title, $ref_code);
    } catch (\Throwable $e) {
        error_log("notifier: wa_claim_approved($claimant_id) failed: " . $e->getMessage());
    }
}

/**
 * Notify ALL channels that a claim was rejected.
 *
 * @param int    $claimant_id  User ID of the claimant (for WhatsApp)
 * @param string $email        Claimant's email (for email)
 * @param string $name         Claimant's full name
 * @param string $item_title   Title of the claimed item
 * @param string $reason       Rejection reason
 */
function notify_all_claim_rejected(int $claimant_id, string $email, string $name, string $item_title, string $reason): void {
    try {
        notify_claim_rejected($email, $name, $item_title, $reason);
    } catch (\Throwable $e) {
        error_log("notifier: notify_claim_rejected($claimant_id) failed: " . $e->getMessage());
    }
    try {
        wa_claim_rejected($claimant_id, $item_title, $reason);
    } catch (\Throwable $e) {
        error_log("notifier: wa_claim_rejected($claimant_id) failed: " . $e->getMessage());
    }
}
