<?php
// ============================================================
// includes/helpers.php — Shared helpers used across the app
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

// ─── QUICK CATEGORY CHIPS (single source of truth) ─────────────
// Icons are Tabler icon names — the report pages render them as
// <i class="ti ti-{icon}">. Defined here first so the per-page
// guarded defines in report_lost/report_found are skipped.
if (!defined('QUICK_CATEGORIES')) {
    define('QUICK_CATEGORIES', [
        ['label' => 'Phone',    'icon' => 'mobile',        'cat_id' => 1],
        ['label' => 'Wallet',   'icon' => 'wallet',        'cat_id' => 7],
        ['label' => 'Laptop',   'icon' => 'device-laptop', 'cat_id' => 1],
        ['label' => 'Keys',     'icon' => 'key',           'cat_id' => 4],
        ['label' => 'ID Card',  'icon' => 'id',            'cat_id' => 2],
        ['label' => 'Backpack', 'icon' => 'backpack',      'cat_id' => 5],
        ['label' => 'Charger',  'icon' => 'plug',          'cat_id' => 1],
        ['label' => 'Other',    'icon' => 'box',           'cat_id' => 9],
    ]);
}

// ── Database ────────────────────────────────────────────────
function db(): PDO
{
    static $pdo = null;
    static $lastPing = 0;

    // If the connection has been idle a while it may have been dropped by
    // the server (wait_timeout / server restart → "MySQL server has gone
    // away", SQLSTATE HY000/2006). Ping cheaply and reconnect when dead.
    if ($pdo !== null && (time() - $lastPing) > 15) {
        try {
            $pdo->query('SELECT 1')->fetchColumn();
            $lastPing = time();
        } catch (PDOException $e) {
            $pdo = null;
        }
    }

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 5,
            ]);
            $lastPing = time();
        } catch (PDOException $e) {
            if (function_exists('log_exception')) {
                log_exception($e);
            }
            http_response_code(500);
            exit('Database connection failed. Check config/db.php and that MySQL is running.');
        }
    }
    return $pdo;
}

// ── Output / sanitising ─────────────────────────────────────
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function sanitize(?string $s): string
{
    return trim(strip_tags((string)$s));
}

// ── Lookup tables ───────────────────────────────────────────
function get_categories(): array
{
    return db()->query('SELECT id, name, icon FROM categories ORDER BY id')->fetchAll();
}

function get_locations(): array
{
    return db()->query('SELECT id, name FROM locations ORDER BY id')->fetchAll();
}

// ── Formatting ──────────────────────────────────────────────
function fmt_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('M j, Y', $ts) : e($date);
}

function time_ago(?string $ts): string
{
    if (!$ts) {
        return '';
    }
    $diff = time() - strtotime($ts);
    if ($diff < 60)      return 'just now';
    if ($diff < 3600)    return (int)floor($diff / 60) . ' min ago';
    if ($diff < 86400)   return (int)floor($diff / 3600) . ' hr ago';
    if ($diff < 604800)  return (int)floor($diff / 86400) . ' day' . ((int)floor($diff / 86400) !== 1 ? 's' : '') . ' ago';
    return date('M j', strtotime($ts));
}

function category_placeholder_image(string $catName): string
{
    return APP_URL . '/assets/images/placeholder-item.svg';
}

// ── Badge colours (Bootstrap) ───────────────────────────────
function item_type_color(string $type): string
{
    return $type === 'lost' ? 'danger' : 'success';
}

function item_status_color(string $status): string
{
    return [
        'open'       => 'success',
        'in_custody' => 'info',
        'claimed'    => 'warning',
        'resolved'   => 'primary',
        'archived'   => 'secondary',
    ][$status] ?? 'secondary';
}

function item_status_label(string $status): string
{
    return [
        'open'       => 'Open',
        'in_custody' => 'In Custody',
        'claimed'    => 'Claimed',
        'resolved'   => 'Resolved',
        'archived'   => 'Archived',
    ][$status] ?? ucfirst((string)$status);
}

function claim_status_color(string $status): string
{
    return [
        'pending'  => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
    ][$status] ?? 'secondary';
}

// ── Pagination ──────────────────────────────────────────────
function paginate(int $total, int $page = 1, int $perPage = 12): array
{
    $perPage     = max(1, $perPage);
    $totalPages  = max(1, (int)ceil($total / $perPage));
    $page        = min(max(1, $page), $totalPages);
    return [
        'page'        => $page,
        'per_page'    => $perPage,
        'offset'      => ($page - 1) * $perPage,
        'total_pages' => $totalPages,
    ];
}

// ── File uploads ────────────────────────────────────────────
function upload_image(array $file, string $destDir): ?string
{
    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE   => 'file exceeds server upload_max_filesize',
        UPLOAD_ERR_FORM_SIZE  => 'file exceeds MAX_FILE_SIZE form limit',
        UPLOAD_ERR_PARTIAL    => 'file was only partially uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'server upload temp dir is missing',
        UPLOAD_ERR_CANT_WRITE => 'server cannot write file to disk',
        UPLOAD_ERR_EXTENSION  => 'upload stopped by a PHP extension',
    ];

    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code !== UPLOAD_ERR_NO_FILE) {
            log_exception(new RuntimeException(
                'Upload rejected: ' . ($uploadErrors[$code] ?? ('upload error code ' . $code))
                . ' (server upload_max_filesize=' . ini_get('upload_max_filesize') . '; file="' . basename((string)($file['name'] ?? '')) . '")'
            ));
        }
        return null;
    }
    if ((int)$file['size'] > MAX_UPLOAD_BYTES) {
        return null;
    }
    $ext = strtolower((string)pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }

    // Verify the real MIME type (not just the extension).
    if (class_exists('finfo') && is_file($file['tmp_name'])) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    } else {
        $mime = $file['type'] ?? '';
    }
    if (!in_array((string)$mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return null;
    }

    if (!is_dir($destDir) && !@mkdir($destDir, 0775, true)) {
        log_exception(new RuntimeException('Upload: failed to create destination dir: ' . $destDir));
        return null;
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $destDir . $name)) {
        $reason = error_get_last()['message'] ?? 'move_uploaded_file returned false';
        log_exception(new RuntimeException('Upload: failed to move uploaded file to ' . $destDir . $name . ' — ' . $reason));
        return null;
    }
    return $name;
}

// ── Logging ─────────────────────────────────────────────────
function log_exception(Throwable $e): void
{
    $dir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents(
        $dir . '/app.log',
        '[' . date('c') . '] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL,
        FILE_APPEND
    );
}

// ── Flash messages ──────────────────────────────────────────
function set_flash(string $key, string $msg): void
{
    $_SESSION['flash'][$key] = $msg;
}

function get_flash(string $key): ?string
{
    return $_SESSION['flash'][$key] ?? null;
}

function consume_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/**
 * Renders bootstrap alert markup for every queued flash message
 * and clears the queue. Used by the admin panel layout.
 */
function flash_html(): string
{
    $out = '';
    foreach (consume_flashes() as $type => $msg) {
        $cls = in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info';
        $out .= '<div class="alert alert-' . $cls . ' alert-dismissible fade show" role="alert">'
            . e($msg)
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
            . '</div>';
    }
    return $out;
}

/**
 * Write an immutable audit trail entry for an admin action.
 */
function log_audit(string $action, string $entityType, ?int $entityId = null, ?string $details = null, ?int $userId = null, ?string $ip = null): void
{
    $userId = $userId ?? (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
    $ip     = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? null);
    if ($ip !== null && strlen($ip) > 45) {
        $ip = substr($ip, 0, 45);
    }
    db()->prepare(
        'INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?,?,?,?,?,?)'
    )->execute([$userId, $action, $entityType, $entityId, $details, $ip]);
}

// ── CSRF ────────────────────────────────────────────────────
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    return isset($_POST['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals(csrf_token(), $_POST['csrf_token']);
}

// ── Form error helpers ──────────────────────────────────────
function field_error(string $field, array $errors): string
{
    return isset($errors[$field]) ? 'is-invalid' : '';
}

function field_error_text(string $field, array $errors): string
{
    return isset($errors[$field]) ? (string)$errors[$field] : '';
}

// ── Passwords / refs / email domain ─────────────────────────
function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function verify_password(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function generate_ref(): string
{
    return 'ARU-' . strtoupper(bin2hex(random_bytes(4)));
}

/**
 * ARU only allows accounts with official @aru.ac.tz addresses.
 */
function is_aru_email(string $email): bool
{
    return (bool)preg_match('/@aru\.ac\.tz$/i', trim($email));
}

// ── Stats ───────────────────────────────────────────────────
function get_item_stats(): array
{
    try {
        $row = db()->query(
            "SELECT
                 COALESCE(SUM(type='lost'  AND status='open'),0)  AS lost_open,
                 COALESCE(SUM(type='found' AND status='open'),0)  AS found_open,
                 COALESCE(SUM(status='resolved'),0)               AS resolved,
                 COALESCE(SUM(status IN ('claimed','in_custody')),0) AS claimed,
                 COALESCE(SUM(status='in_custody'),0)             AS in_custody,
                 COALESCE(SUM(status='claimed'),0)                AS claimed_pending,
                 (SELECT COUNT(*) FROM items)                     AS total_items,
                 (SELECT COUNT(*) FROM users)                     AS total_users,
                 (SELECT COUNT(*) FROM claims WHERE status='pending') AS pending_claims
             FROM items"
        )->fetch();
    } catch (\PDOException $e) {
        log_exception($e);
        $row = false;
    }
    return $row ?: [
        'lost_open' => 0, 'found_open' => 0, 'resolved' => 0, 'claimed' => 0,
        'in_custody' => 0, 'claimed_pending' => 0,
        'total_items' => 0, 'total_users' => 0, 'pending_claims' => 0,
    ];
}

function unread_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

// ── Notifications ───────────────────────────────────────────
function get_notification_prefs(int $userId): array
{
    $defaults = [
        'in_app' => 1, 'email' => 1, 'whatsapp' => 0,
        'community_broadcasts' => 1, 'priority_items' => 1,
        'potential_matches' => 1, 'claims_updates' => 1,
        'frequency' => 'realtime',
    ];
    $stmt = db()->prepare('SELECT * FROM notification_preferences WHERE user_id=?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ? array_merge($defaults, $row) : $defaults;
}

function save_notification_prefs(int $userId, array $post): void
{
    $prefs = get_notification_prefs($userId);
    foreach (['in_app', 'email', 'whatsapp', 'community_broadcasts', 'priority_items', 'potential_matches', 'claims_updates'] as $field) {
        $prefs[$field] = !empty($post[$field]) ? 1 : 0;
    }
    $prefs['frequency'] = in_array($post['frequency'] ?? '', ['realtime', 'daily', 'weekly'], true)
        ? $post['frequency'] : 'realtime';

    db()->prepare(
        "INSERT INTO notification_preferences
            (user_id, in_app, email, whatsapp, community_broadcasts, priority_items, potential_matches, claims_updates, frequency)
         VALUES (?,?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
            in_app=VALUES(in_app), email=VALUES(email), whatsapp=VALUES(whatsapp),
            community_broadcasts=VALUES(community_broadcasts), priority_items=VALUES(priority_items),
            potential_matches=VALUES(potential_matches), claims_updates=VALUES(claims_updates),
            frequency=VALUES(frequency)"
    )->execute([
        $userId, $prefs['in_app'], $prefs['email'], $prefs['whatsapp'],
        $prefs['community_broadcasts'], $prefs['priority_items'],
        $prefs['potential_matches'], $prefs['claims_updates'], $prefs['frequency'],
    ]);
}

/**
 * In-app notification, respecting the user's preferences.
 */
function add_notification(int $userId, string $message, ?string $link = null, string $type = 'general'): void
{
    $prefs = get_notification_prefs($userId);
    if (empty($prefs['in_app'])) {
        return;
    }
    $typeKeys = ['community_broadcasts', 'priority_items', 'potential_matches', 'claims_updates'];
    if (in_array($type, $typeKeys, true) && empty($prefs[$type])) {
        return;
    }
    db()->prepare('INSERT INTO notifications (user_id, type, message, link) VALUES (?,?,?,?)')
        ->execute([$userId, $type, $message, $link]);
}

/**
 * Should this user receive emails for the given notification type?
 */
function check_email_pref(int $userId, string $type = 'general'): bool
{
    $prefs = get_notification_prefs($userId);
    if (empty($prefs['email'])) {
        return false;
    }
    $typeKeys = ['community_broadcasts', 'priority_items', 'potential_matches', 'claims_updates'];
    if (in_array($type, $typeKeys, true) && empty($prefs[$type])) {
        return false;
    }
    return true;
}

// ── Automatic match detection ───────────────────────────────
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
         WHERE i.id=?"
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

    // Narrow the candidate pool with a LIKE filter on the strongest keywords.
    $terms  = array_slice(array_unique(array_merge($titleKw, $descKw)), 0, 6);
    $where  = [];
    $params = [$otherType, (int)$item['user_id']];
    foreach ($terms as $w) {
        $where[]  = '(LOWER(i.title) LIKE ? OR LOWER(i.description) LIKE ?)';
        $params[] = '%' . $w . '%';
        $params[] = '%' . $w . '%';
    }

    $stmt = $pdo->prepare(
        "SELECT i.id, i.user_id, i.type, i.title, i.description,
                u.email AS reporter_email, u.full_name AS reporter_name
         FROM items i
         JOIN users u ON u.id = i.user_id
         WHERE i.type=? AND i.status='open' AND i.user_id<>?
           AND (" . implode(' OR ', $where) . ")
         ORDER BY i.created_at DESC"
    );
    $stmt->execute($params);

    $found = 0;
    foreach ($stmt->fetchAll() as $cand) {
        $score = match_score($titleKw, $descKw, match_keywords($cand['title']), match_keywords($cand['description']));
        if ($score < MATCH_THRESHOLD) {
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

    if (check_email_pref((int)$lost['user_id'], 'potential_matches')) {
        notify_match($lost['reporter_email'], $lost['reporter_name'], $lost['title'], $found['title'], (int)$found['id']);
    }
    if (check_email_pref((int)$found['user_id'], 'potential_matches')) {
        notify_match_found($found['reporter_email'], $found['reporter_name'], $found['title'], $lost['title'], (int)$lost['id']);
    }
}
