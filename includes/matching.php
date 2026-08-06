<?php
// ============================================================
// includes/matching.php — Automatic lost/found match detection
//
// A focused module for the match engine, split out of helpers.php
// (which handled it alongside generic utilities. It owns:
//   queue_match()        enqueue an item for the background worker
//   match_keywords() tokenise + normalise text for scoring
//   match_score()     weighted keyword similarity
//   match_item()      scan a report against open opposite-type items
//   notify_match_pair() symmetric notification for a matched pair
//
// The worker api/process_matches.php drains match_queue and calls
// match_item(); report pages call queue_match() so submission never
// blocks on matching or e-mail.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

// ── Enqueue ─────────────────────────────────────────────────
/**
 * Enqueue an item for background match-checking.
 *
 * Report pages call this instead of running the expensive scan inline,
 * so submission never blocks on matching or e-mail delivery. The cron
 * worker api/process_matches.php drains match_queue.
 */
function queue_match(int $itemId): void
{
    db()->prepare('INSERT IGNORE INTO match_queue (item_id) VALUES (?)')->execute([$itemId]);
}

// ── Tokenisation & scoring ──────────────────────────────────
/**
 * Split text into unique keyword tokens (>= 4 chars) for matching.
 */
function match_keywords(string $text): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
    $words = array_filter($words, static function ($w) {
        return mb_strlen(trim((string)$w)) >= 4;
    });
    return array_values(array_unique(array_map('trim', $words)));
}

/**
 * Weighted similarity between two reports.
 *
 * Weights are applied per shared keyword (they bias title matches much
 * higher than bare description overlap):
 *   title ∩ title = +3    title ∩ desc = +2    desc ∩ desc = +1
 *
 * A pair is reported as a potential match when it reaches at least
 * MATCH_THRESHOLD points (default 3) — i.e. one shared title keyword
 * or a few distinctive description words.
 */
function match_score(array $aTitle, array $aDesc, array $bTitle, array $bDesc): int
{
    $aTitle = array_flip($aTitle); $bTitle = array_flip($bTitle);
    $aDesc  = array_flip($aDesc);  $bDesc  = array_flip($bDesc);

    $score = 0;
    foreach ($aTitle as $word => $_) {
        if (isset($bTitle[$word])) $score += 3;
        if (isset($bDesc[$word]))  $score += 2;
    }
    foreach ($aDesc as $word => $_) {
        if (isset($bTitle[$word])) $score += 2;
        if (isset($bDesc[$word]))  $score += 1;
    }
    return $score;
}

/**
 * Run match detection for one item against all open items of the
 * opposite type. Strong pairs are recorded in match_log (deduped via
 * INSERT IGNORE) and BOTH reporters are notified symmetrically —
 * in-app plus email (respecting the recipient's preferences).
 *
 * Returns the number of new matches created.
 */
function match_item(PDO $pdo, int $itemId): int
{
    $stmt = $pdo->prepare(
        "SELECT i.id, i.user_id, i.type, i.title, i.description,
                u.email AS reporter_email, u.full_name AS reporter_name
         FROM items i
         JOIN users u ON u.id = i.user_id
         WHERE i.id=? AND i.is_hidden = 0"
    );
    $stmt->execute([$itemId]);
    $item = $stmt->fetch();
    if (!$item) {
        return 0;
    }

    $titleKw = match_keywords($item['title']);
    $descKw  = match_keywords($item['description']);
    if (!$titleKw && !$descKw) {
        return 0;
    }

    $otherType = $item['type'] === 'lost' ? 'found' : 'lost';

    // Narrow the candidate pool. With the FULLTEXT index present this is a
    // single index-backed boolean MATCH on the strongest keywords (space-
    // separated = OR); otherwise fall back to the old per-keyword LIKE OR.
    $terms  = array_slice(array_unique(array_merge($titleKw, $descKw)), 0, 6);
    $where  = [];
    $params = [$otherType, (int)$item['user_id']];
    if (items_fulltext_available()) {
        $where[] = 'MATCH(i.title, i.description) AGAINST(? IN BOOLEAN MODE)';
        $params[] = implode(' ', $terms);
    } else {
        foreach ($terms as $w) {
            $where[]  = '(LOWER(i.title) LIKE ? OR LOWER(i.description) LIKE ?)';
            $params[] = '%' . $w . '%';
            $params[] = '%' . $w . '%';
        }
    }

    $stmt = $pdo->prepare(
        "SELECT i.id, i.user_id, i.type, i.title, i.description,
                u.email AS reporter_email, u.full_name AS reporter_name
         FROM items i
         JOIN users u ON u.id = i.user_id
         WHERE i.type=? AND i.status='open' AND i.user_id<>? AND i.is_hidden = 0
           AND (" . implode(' OR ', $where) . ")
         ORDER BY i.created_at DESC"
    );
    $stmt->execute($params);

    $found     = 0;
    $threshold = (int)get_setting('match_threshold', MATCH_THRESHOLD); // hoisted: avoid a query per candidate
    foreach ($stmt->fetchAll() as $cand) {
        $candTitle = match_keywords($cand['title']);
        $candDesc  = match_keywords($cand['description']);
        $score     = match_score($titleKw, $descKw, $candTitle, $candDesc);

        // Reject false positives from a single shared word: at threshold 3
        // one common title keyword (e.g. "phone", "black") is enough to
        // trigger a match. Require at least two DISTINCT shared keywords
        // in addition to the score threshold, so a lone generic word can
        // never create a potential-match pair.
        $shared = count(array_unique(array_intersect(
            array_merge($titleKw, $descKw),
            array_merge($candTitle, $candDesc)
        )));
        if ($score < $threshold || $shared < 2) {
            continue;
        }

        // Normalise pair order: lost first, found second.
        $lostId  = $item['type'] === 'lost' ? $item['id'] : $cand['id'];
        $foundId = $item['type'] === 'found' ? $item['id'] : $cand['id'];

        $ins = $pdo->prepare('INSERT IGNORE INTO match_log (lost_item_id, found_item_id, score) VALUES (?,?,?)');
        $ins->execute([$lostId, $foundId, $score]);
        if ($ins->rowCount() === 0) {
            continue; // pair already recorded — dedup
        }

        notify_match_pair($item, $cand);
        $found++;
    }
    return $found;
}

// ── Notification ───────────────────────────────────────────────────────
/**
 * Symmetric notification for a matched pair. Both reporters get an
 * in-app notification and (if enabled + email available) an email.
 */
function notify_match_pair(array $item, array $cand): void
{
    $lost  = $item['type'] === 'lost'  ? $item : $cand;
    $found = $item['type'] === 'found' ? $item : $cand;

    add_notification(
        (int)$lost['user_id'],
        "Possible match: your lost report '{$lost['title']}' may match a found item '{$found['title']}'.",
        '/pages/item_detail.php?id=' . $found['id'],
        'potential_matches'
    );
    add_notification(
        (int)$found['user_id'],
        "Possible match: your found report '{$found['title']}' may relate to a lost item '{$lost['title']}'.",
        '/pages/item_detail.php?id=' . $lost['id'],
        'potential_matches'
    );

    require_once __DIR__ . '/mailer.php';
    require_once __DIR__ . '/telegram.php';

    if (check_email_pref((int)$lost['user_id'], 'potential_matches')) {
        notify_match($lost['reporter_email'], $lost['reporter_name'], $lost['title'], $found['title'], (int)$found['id']);
    }
    if (check_email_pref((int)$found['user_id'], 'potential_matches')) {
        notify_match_found($found['reporter_email'], $found['reporter_name'], $found['title'], $lost['title'], (int)$lost['id']);
    }

    tg_match_alert((int)$lost['user_id'], $lost['title'], $found['title'], (int)$found['id']);
    tg_match_alert((int)$found['user_id'], $found['title'], $lost['title'], (int)$lost['id']);
}