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

// ── Search ──────────────────────────────────────────────────
/**
 * Whether the items FULLTEXT index (ft_items_search) exists. Checked once
 * per request so MATCH() queries can fall back to LIKE on installations
 * that haven't run migration 006 yet.
 */
function items_fulltext_available(): bool
{
    static $avail = null;
    if ($avail === null) {
        try {
            $stmt = db()->query("SHOW INDEX FROM items WHERE Key_name = 'ft_items_search'");
            $avail = $stmt->fetch() !== false;
        } catch (\PDOException $e) {
            $avail = false;
        }
    }
    return $avail;
}

// ── Search & autocomplete ────────────────────────────────────
/**
 * Split a search query into normalized, de-duplicated keyword tokens.
 * Punctuation is removed; only tokens of at least $minLen characters are
 * kept (matches the FULLTEXT innodb_ft_min_token_size of 3).
 */
function search_tokens(string $q, int $minLen = 3): array
{
    $q = mb_strtolower(trim((string)$q));
    $q = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $q) ?? $q;
    $words = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $seen  = [];
    $tokens = [];
    foreach ($words as $w) {
        if (mb_strlen($w) >= $minLen && !isset($seen[$w])) {
            $seen[$w] = true;
            $tokens[] = $w;
        }
    }
    return $tokens;
}

/**
 * Which lookup-table rows (categories/locations) match a token, with typo
 * tolerance. Exact, substring, then Levenshtein (<= ~35% of longer name)
 * matches are all accepted so "walet" resolves to the "Wallet" category.
 *
 * @param array  $rows  Rows each having an 'id' and 'name' key.
 * @param string $token Lowercased keyword token.
 * @return int[] Matching ids (possibly empty).
 */
function fuzzy_ids_by_name(array $rows, string $token): array
{
    $ids  = [];
    $tlen = mb_strlen($token);
    foreach ($rows as $r) {
        $name = mb_strtolower(trim((string)($r['name'] ?? '')));
        if ($name === '') {
            continue;
        }
        // Name-level substring (handles "wallet" inside "Wallets & Purses").
        if (mb_strpos($name, $token) !== false) {
            $ids[] = (int)$r['id'];
            continue;
        }
        // Word-level typo tolerance: compare the token to each word of the
        // name so a single typo still resolves ("walet" → "wallets").
        if ($tlen < 3 || !function_exists('levenshtein')) {
            continue;
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [$name];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3) {
                continue;
            }
            $dist = levenshtein($word, $token);
            $max  = max(mb_strlen($word), $tlen);
            if ($dist > 0 && $dist <= max(1, (int)round($max * 0.4))) {
                $ids[] = (int)$r['id'];
                break;
            }
        }
    }
    return array_values(array_unique($ids));
}

/**
 * Build a "did you mean" suggestion from the closest known category /
 * location names when a query returns nothing. Returns null when no token
 * can be improved, e.g. "wallet fone" → "wallet phone".
 */
function suggest_search(string $q, array $categories, array $locations): ?string
{
    $tokens = search_tokens($q);
    if (!$tokens || !function_exists('levenshtein')) {
        return null;
    }
    $pool = [];
    foreach (array_merge($categories, $locations) as $r) {
        $name = mb_strtolower(trim((string)($r['name'] ?? '')));
        if ($name === '') {
            continue;
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $w) {
            if (mb_strlen($w) >= 3 && !in_array($w, $pool, true)) {
                $pool[] = $w;
            }
        }
    }
    if (!$pool) {
        return null;
    }

    $changed = false;
    $out     = [];
    foreach ($tokens as $t) {
        $best    = $t;
        $bestDist = 0;
        foreach ($pool as $word) {
            if ($word === $t) {
                $best = $t;
                $bestDist = 0;
                break;
            }
            $d = levenshtein($word, $t);
            $limit = max(1, (int)round(max(mb_strlen($word), mb_strlen($t)) * 0.5));
            if ($d <= $limit && ($best === $t || $d < $bestDist)) {
                $best = $word;
                $bestDist = $d;
            }
        }
        if ($best !== $t) {
            $changed = true;
        }
        $out[] = $best;
    }
    return $changed ? implode(' ', $out) : null;
}

/**
 * Wrap each search token in <mark> tags (case-insensitive) for highlighting.
 * $text must already be HTML-escaped.
 */
function highlight_terms(string $text, string $q): string
{
    $tokens = search_tokens($q, 2);
    if (!$tokens) {
        return $text;
    }
    $pats = array_map(static fn(string $t): string => preg_quote($t, '/'), $tokens);
    return preg_replace('/(' . implode('|', $pats) . ')/iu', '<mark>$1</mark>', $text) ?? $text;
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

// ── System settings (admin/settings.php) ────────────────────
/**
 * Read a stored setting, falling back to $default when unset.
 * Settings are key/value rows in the `settings` table and never
 * override the hardcoded environment fallbacks when absent.
 */
function get_setting(string $key, $default = null)
{
    $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key=?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return ($value === false || $value === null || $value === '') ? $default : $value;
}

function set_setting(string $key, $value): void
{
    db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?,?)
         ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
    )->execute([$key, (string)$value]);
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

/**
 * Ready-to-echo Bootstrap badge for an item status. Single source of
 * truth for the "badge bg-{colour}">{label}</span> pattern so it is
 * not re-declared on every page that renders a status badge.
 */
function item_status_badge(string $status): string
{
    return '<span class="badge bg-' . item_status_color($status) . '">'
        . e(item_status_label($status)) . '</span>';
}

/**
 * Canonical contact-preference display map: label, Tabler icon, colour.
 * Single source of truth for item_detail / my_reports / edit forms.
 */
function contact_pref_labels(): array
{
    return [
        'phone'    => ['Phone', 'phone', 'success'],
        'email'    => ['Email', 'mail', 'info'],
        'whatsapp' => ['WhatsApp', 'brand-whatsapp', 'success'],
    ];
}

/**
 * One contact-preference entry as [label, icon, colour], falling back
 * to "Phone" for an unknown/empty preference.
 */
function contact_pref_label(?string $pref): array
{
    $labels = contact_pref_labels();
    return $labels[$pref ?? 'phone'] ?? $labels['phone'];
}

function claim_status_color(string $status): string
{
    return [
        'pending'  => 'warning',
        'appealed' => 'info',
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
    // Re-encode in place first: strips ALL embedded metadata (EXIF/GPS,
    // XMP, ICC, PNG text chunks) — GD never writes metadata, and JPEG
    // EXIF orientation is baked into the pixels so photos stay upright.
    // Then downscale + transcode to WebP from the clean file.
    if (!strip_image_metadata($destDir . $name)) {
        log_exception(new RuntimeException('Upload: metadata strip failed for ' . $destDir . $name));
    }
    generate_image_variants($destDir . $name);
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

// ── Simple file cache ───────────────────────────────────────
// Small TTL key/value cache persisted under storage/cache. Used for
// the expensive homepage/dashboard stats so they are not recomputed
// (multiple COUNT/SUM scans + 3 subqueries) on every render. All data
// is serialized PHP; storage/ is denied from the web via .htaccess.
function cache_dir(): string
{
    static $dir = null;
    if ($dir === null) {
        $dir = dirname(__DIR__) . '/storage/cache';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            $dir = sys_get_temp_dir() . '/aru_lf_cache';
        }
    }
    return $dir;
}

function cache_key_file(string $key): string
{
    return cache_dir() . '/' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $key) . '.cache';
}

function cache_get(string $key, int $ttl): mixed
{
    $file = cache_key_file($key);
    if (!is_file($file) || (time() - filemtime($file)) < max(0, $ttl)) {
        return null;
    }
    $data = @file_get_contents($file);
    if ($data === false) {
        return null;
    }
    $value = @unserialize($data);
    return $value === false ? null : $value;
}

function cache_set(string $key, $value): void
{
    $file = cache_key_file($key);
    if (!@file_put_contents($file, serialize($value), LOCK_EX)) {
        return;
    }
    @chmod($file, 0664);
}

function cache_clear(string $key): void
{
    $file = cache_key_file($key);
    if (is_file($file)) {
        @unlink($file);
    }
}

/**
 * Invalidate the shared item-stats cache. Call after any mutation that
 * changes item counts / statuses / claims / users so dashboards and the
 * public homepage reflect the change immediately.
 */
function invalidate_stats_cache(): void
{
    cache_clear('item_stats');
}

/**
 * Drop the per-user session-cached unread badge after a notification is
 * created or read, so the header badge refreshes immediately.
 */
function clear_unread_cache(int $userId): void
{
    unset($_SESSION['unread_' . $userId]);
}

// ── Image processing (GD) ───────────────────────────────────
/**
 * Downscale and re-encode an uploaded image. Writes two WebP variants
 * next to the original so cards never ship full-size 5 MB JPEGs:
 *   <name>.webp        → ≤1600px, quality 82   (item detail)
 *   thumb_<name>.webp  → ≤480px,  quality 78   (cards / strips)
 *
 * Best-effort: if GD/WebP is unavailable or the file is unreadable it
 * silently skips and the app falls back to the original image.
 */
/**
 * Re-encode an uploaded image in place, stripping ALL embedded metadata
 * (EXIF/GPS, XMP, ICC profiles, PNG tEXt/iTXt chunks, etc.). GD never
 * writes metadata, so a load → re-save cycle is a complete strip.
 *
 * JPEG EXIF orientation (values 2–8) is applied to the pixels first so
 * phone photos don't come out sideways after the tag is removed.
 *
 * Best-effort: returns false (leaving the original untouched) when GD is
 * unavailable or the file cannot be decoded — the caller decides whether
 * that is fatal.
 */
function strip_image_metadata(string $path): bool
{
    if (!function_exists('imagecreatetruecolor') || !is_file($path)) {
        return false;
    }
    $info = @getimagesize($path);
    $mime = $info[2] ?? null;
    $loader = match ($mime) {
        IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        IMAGETYPE_PNG  => 'imagecreatefrompng',
        IMAGETYPE_WEBP => 'imagecreatefromwebp',
        default        => null,
    };
    if (!$loader || !function_exists($loader)) {
        return false;
    }
    $img = @$loader($path);
    if (!$img) {
        return false;
    }

    // Bake EXIF orientation into the pixels (JPEG only) before the strip.
    if ($mime === IMAGETYPE_JPEG && function_exists('exif_read_data')
        && function_exists('imageflip') && function_exists('imagerotate')) {
        $exif   = @exif_read_data($path);
        $orient = (int)($exif['Orientation'] ?? 1);
        if ($orient > 1 && $orient <= 8) {
            if (function_exists('imagepalettetotruecolor')) {
                @imagepalettetotruecolor($img);
            }
            $bg = imagecolorallocate($img, 255, 255, 255);
            switch ($orient) {
                case 2: @imageflip($img, IMG_FLIP_HORIZONTAL); break;
                case 3: $rot = @imagerotate($img, 180, $bg); if ($rot) { imagedestroy($img); $img = $rot; } break;
                case 4: @imageflip($img, IMG_FLIP_VERTICAL); break;
                case 5: $rot = @imagerotate($img, 90, $bg);  if ($rot) { imagedestroy($img); $img = $rot; } @imageflip($img, IMG_FLIP_HORIZONTAL); break;
                case 6: $rot = @imagerotate($img, -90, $bg); if ($rot) { imagedestroy($img); $img = $rot; } break;
                case 7: $rot = @imagerotate($img, -90, $bg); if ($rot) { imagedestroy($img); $img = $rot; } @imageflip($img, IMG_FLIP_VERTICAL); break;
                case 8: $rot = @imagerotate($img, 90, $bg);  if ($rot) { imagedestroy($img); $img = $rot; } break;
            }
        }
    }

    // Re-encode to a temp file in the same dir, then swap it in.
    // GD output carries zero metadata. JPEG gets opaque white corners;
    // PNG/WebP preserve alpha.
    $tmp = $path . '.strip';
    if ($mime === IMAGETYPE_JPEG) {
        $ok = @imagejpeg($img, $tmp, 90);
    } elseif ($mime === IMAGETYPE_PNG) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $ok = @imagepng($img, $tmp, 6);
    } else {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $ok = @imagewebp($img, $tmp, 85);
    }
    imagedestroy($img);
    if (!$ok || !is_file($tmp)) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {          // rename() overwrites on Win + POSIX
        @copy($tmp, $path);               // fallback for locked/AV'd targets
        @unlink($tmp);
    }
    return true;
}

function generate_image_variants(string $srcPath): void
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
        return;
    }
    $info = @getimagesize($srcPath);
    $mime = $info[2] ?? null;
    $loader = match ($mime) {
        IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        IMAGETYPE_PNG  => 'imagecreatefrompng',
        IMAGETYPE_WEBP => 'imagecreatefromwebp',
        default        => null,
    };
    if (!$loader || !function_exists($loader)) {
        return;
    }
    $img = @$loader($srcPath);
    if (!$img) {
        return;
    }
    $srcW = imagesx($img);
    $srcH = imagesy($img);
    if ($srcW < 1 || $srcH < 1) {
        imagedestroy($img);
        return;
    }
    $dir  = pathinfo($srcPath, PATHINFO_DIRNAME) . DIRECTORY_SEPARATOR;
    $base = pathinfo($srcPath, PATHINFO_FILENAME);

    write_webp_variant($img, $srcW, $srcH, 1600, $dir . $base . '.webp', 82);
    write_webp_variant($img, $srcW, $srcH, 480,  $dir . 'thumb_' . $base . '.webp', 78);
    imagedestroy($img);
}

function write_webp_variant($img, int $srcW, int $srcH, int $maxDim, string $outPath, int $quality): void
{
    if ($srcW <= $maxDim && $srcH <= $maxDim) {
        imagewebp($img, $outPath, $quality);
        return;
    }
    $scale = min($maxDim / $srcW, $maxDim / $srcH, 1.0);
    $dstW  = max(1, (int)round($srcW * $scale));
    $dstH  = max(1, (int)round($srcH * $scale));
    $dst = @imagecreatetruecolor($dstW, $dstH);
    if (!$dst) {
        return;
    }
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    if (@imagecopyresampled($dst, $img, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH)) {
        imagewebp($dst, $outPath, $quality);
    }
    imagedestroy($dst);
}

/**
 * Web URL for an uploaded image under a subdir of UPLOAD_DIR. When a WebP
 * variant exists it returns that (preferring thumbnails when $variant is
 * 'thumb'), otherwise it falls back to the original upload.
 */
function image_src(string $uploadSubdir, ?string $imagePath, string $variant = 'full'): string
{
    if (!$imagePath) {
        return '';
    }
    $base = pathinfo($imagePath, PATHINFO_FILENAME);
    $ext  = strtolower((string)pathinfo($imagePath, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $cand = ($variant === 'thumb' ? 'thumb_' : '') . $base . '.webp';
        if (is_file(UPLOAD_DIR . '/' . $uploadSubdir . '/' . $cand)) {
            return APP_URL . '/uploads/' . $uploadSubdir . '/' . $cand;
        }
    }
    return APP_URL . '/uploads/' . $uploadSubdir . '/' . $imagePath;
}

/**
 * Remove an uploaded image plus any generated WebP variants
 * (storage/items only — not used for claims proof images).
 */
function delete_upload(string $subdir, ?string $imagePath): void
{
    if (!$imagePath) {
        return;
    }
    $dir  = UPLOAD_DIR . '/' . $subdir . '/';
    $base = pathinfo($imagePath, PATHINFO_FILENAME);
    $ext  = strtolower((string)pathinfo($imagePath, PATHINFO_EXTENSION));
    $files = [$imagePath];
    if ($ext !== 'webp') {
        $files[] = $base . '.webp';
    }
    $files[] = 'thumb_' . $base . '.webp';
    foreach ($files as $f) {
        if (is_file($dir . $f)) {
            @unlink($dir . $f);
        }
    }
}

function set_flash(string $key, string $msg): void
{
    $_SESSION['flash'][$key] = $msg;
}

function is_dev_env(): bool
{
    $env = defined('APP_ENV') ? APP_ENV : 'production';
    return in_array($env, ['local', 'dev', 'development'], true);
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

// ── Claim review (admin + security) ─────────────────────────
/**
 * Compute a 0–100 "ownership confidence" score by comparing the
 * claimant's answers against the finder's recorded expectations.
 *
 * High-value items (see report_found) surface this to reviewers so a
 * text-only proof is never the sole basis for a decision — Weakness 1.
 */
function claim_confidence(array $questions, array $answers): int
{
    $questions = array_values(array_filter($questions ?: [], static fn ($qa) => is_array($qa)));
    if (!$questions) {
        return 0;
    }
    // Local tokeniser (self-contained — deliberately does not depend on the
    // match module) so this helper works wherever it is loaded.
    $keywords = static function (string $text): array {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
        $words = array_filter($words, static fn ($w) => mb_strlen(trim((string)$w)) >= 4);
        return array_values(array_unique(array_map('trim', $words)));
    };
    $answered = 0;
    $total    = 0;
    foreach ($questions as $i => $qa) {
        $expected = trim((string)($qa['a'] ?? ''));
        $given    = trim((string)($answers[$i] ?? ''));
        if ($expected === '' && $given === '') {
            continue;
        }
        if ($given === '') {
            continue; // unanswered question — no credit
        }
        $answered++;
        if ($expected === '') {
            $total += 50; // question had no recorded answer — partial credit
            continue;
        }
        $expKw = $keywords($expected);
        $givKw = $keywords($given);
        if (!$expKw) {
            $total += 50;
            continue;
        }
        $overlap = count(array_intersect($expKw, $givKw));
        $total  += (int)round(min(1.0, $overlap / count($expKw)) * 100);
    }
    return $answered === 0 ? 0 : (int)round($total / $answered);
}

/**
 * High-value categories (Electronics, ID & Documents, Accessories &
 * Jewelry, Wallets & Purses). Items in these get is_high_value=1 so the
 * review workflow demands the finder weigh in and surfaces the confidence
 * score (Weakness 1 & 2).
 */
function is_high_value_category(int $categoryId): bool
{
    return in_array($categoryId, [1, 2, 3, 7], true);
}

/**
 * Record the finder's opinion on a claim. The finder gets a Confirm /
 * Object / No Opinion choice and optionally a note. Advisory for normal
 * items; a hard gate for high-value items. Returns ['ok', 'message'].
 */
function set_finder_opinion(int $claimId, int $userId, string $opinion, ?string $note = null): array
{
    if (!in_array($opinion, ['confirm', 'object', 'no_opinion'], true)) {
        return ['ok' => false, 'message' => 'Invalid opinion.'];
    }
    $pdo = db();
    // Only the finder (reporter) of the item may state an opinion, and only
    // while the claim is still under review.
    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.item_id, i.user_id AS finder_id, i.title AS item_title
         FROM claims cl JOIN items i ON i.id = cl.item_id
         WHERE cl.id=? AND cl.status IN ('pending','appealed')"
    );
    $stmt->execute([$claimId]);
    $c = $stmt->fetch();
    if (!$c || (int)$c['finder_id'] !== (int)$userId) {
        return ['ok' => false, 'message' => 'You cannot give an opinion on this claim.'];
    }

    $pdo->prepare(
        "UPDATE claims SET finder_opinion=?, finder_opinion_at=NOW(), finder_opinion_note=?
         WHERE id=? AND status IN ('pending','appealed')"
    )->execute([$opinion, $note ?: null, $claimId]);

    $label = ['confirm' => 'confirmed', 'object' => 'objected to', 'no_opinion' => 'no opinion on'][$opinion];
    log_audit('finder_opinion', 'claim', $claimId, "Finder {$label} '{$c['item_title']}'" . ($note ? " — {$note}" : ''), $userId);
    return ['ok' => true, 'message' => "Thanks — your opinion has been recorded."];
}

/**
 * Reject stale pending claims whose decision deadline has passed.
 * Returned as a positive count when the cron worker has resolved any.
 */
function expire_stale_claims(int $days): int
{
    $pdo = db();
    $expired = $pdo->query(
        "SELECT c.id, c.claimant_id, i.title AS item_title, i.id AS item_id
         FROM claims c JOIN items i ON i.id = c.item_id
         WHERE c.status='pending' AND c.decision_due_at IS NOT NULL AND c.decision_due_at < NOW()"
    )->fetchAll();
    if (!$expired) {
        return 0;
    }
    $stmt = $pdo->prepare(
        "UPDATE claims
         SET status='rejected', reject_reason=?,
             reviewed_at=NOW(), decision_due_at=NULL
         WHERE status='pending'
           AND decision_due_at IS NOT NULL AND decision_due_at < NOW()"
    );
    $stmt->execute(['Claim expired — no decision was made within ' . (int)$days . ' days.']);
    $count = $stmt->rowCount();
    if ($count > 0) {
        invalidate_stats_cache();
        foreach ($expired as $c) {
            add_notification((int)$c['claimant_id'],
                "Your claim for '{$c['item_title']}' expired without a decision.",
                '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');
        }
    }
    return $count;
}

/**
 * Approve or reject a pending (or appealed) claim. Shared by the admin
 * and security dashboards so every decision flows through the same
 * validation, item status transition and notification path.
 *
 * Server-side hardening (Weakness 3 & 5): no operation ever relies on the
 * UI alone — the item type, claim status, item status and the claimant↔
 * reviewer relationship are all re-validated here.
 *
 * Returns ['ok' => bool, 'message' => string] — callers flash the
 * message and redirect.
 */
function review_claim(int $claimId, string $action, int $reviewerId, ?string $rejectReason = null): array
{
    $pdo = db();

    // Weakness 3: re-validate every server-side invariant. The claim must
    // exist, target a *found* item, still be pending, and the item must
    // still be claimable — never trust the UI for these.
    $claim = $pdo->prepare(
        "SELECT cl.*, i.title AS item_title, i.user_id AS finder_id, i.type AS item_type,
                i.status AS item_status, i.is_high_value,
                i.verification_questions AS finder_questions,
                u.email AS claimant_email, u.full_name AS claimant_name
         FROM claims cl
         JOIN items i ON i.id = cl.item_id
         JOIN users u ON u.id = cl.claimant_id
         WHERE cl.id=?"
    );
    $claim->execute([$claimId]);
    $c = $claim->fetch();

    if (!$c) {
        return ['ok' => false, 'message' => 'Claim not found.'];
    }
    if ($c['item_type'] !== 'found') {
        return ['ok' => false, 'message' => 'This claim does not target a found item and cannot be approved.'];
    }
    if (!in_array($c['status'], ['pending', 'appealed'], true)) {
        return ['ok' => false, 'message' => 'This claim has already been processed.'];
    }
    if ($c['item_status'] !== 'open' && $c['item_status'] !== 'in_custody') {
        return ['ok' => false, 'message' => "The item is {$c['item_status']} and is no longer claimable."];
    }

    // Weakness 5 — conflict of interest. A reviewer who is either a party
    // to the claim (claimant) or owns the item (finder) must never decide
    // it. Escalate to another administrator / the security office.
    if ((int)$reviewerId === (int)$c['claimant_id']) {
        log_audit('blocked_conflict', 'claim', $claimId, 'Reviewer is the claimant — decision blocked', $reviewerId);
        return ['ok' => false, 'message' => 'You cannot decide on this claim — you are the claimant. Another administrator or the security office must review it.'];
    }
    if ((int)$reviewerId === (int)$c['finder_id']) {
        log_audit('blocked_conflict', 'claim', $claimId, 'Reviewer is the finder of the item — decision blocked', $reviewerId);
        return ['ok' => false, 'message' => 'You cannot decide on this claim — you are the finder of the item. Another administrator or the security office must review it.'];
    }

    // Weakness 1 — structured verification: recompute confidence from the
    // finder's questions and the claimant's answers, trusted server-side.
    $questions   = json_decode((string)$c['finder_questions'], true) ?: [];
    $answers     = json_decode((string)$c['verification_answers'], true) ?: [];
    $confidence  = claim_confidence($questions, $answers);
    $highValue   = (int)$c['is_high_value'] === 1;
    $finderOp    = $c['finder_opinion'] ?? 'pending';

    // High-value items must have the finder weigh in (Weakness 2).
    if ($action === 'approve' && $highValue && $finderOp === 'pending') {
        return ['ok' => false, 'message' => 'This is a high-value item — wait for the finder to weigh in (Confirm / Object / No Opinion) before approving.'];
    }

    try {
        if ($action === 'approve') {
            // Finder objection is advisory for normal items; a hard block
            // for high-value items (weakness 2).
            if ($highValue && $finderOp === 'object') {
                log_audit('blocked_objection', 'claim', $claimId, 'High-value claim blocked — finder objected', $reviewerId);
                return ['ok' => false, 'message' => 'The finder objected to this claim. Review their objection before approving.'];
            }

            $ref = generate_ref();

            // Approve atomically so concurrent requests cannot double-approve.
            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                "UPDATE claims
                 SET status='approved', reference_code=?, reviewed_by=?, reviewed_at=NOW(),
                     confidence_score=?, decision_due_at=NULL
                 WHERE id=? AND status IN ('pending','appealed')"
            );
            $upd->execute([$ref, $reviewerId, $confidence, $claimId]);
            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'This claim was already processed.'];
            }
            if ($c['status'] === 'appealed') {
                $pdo->prepare(
                    "UPDATE claims SET appeal_decision='upheld', appeal_decision_by=?, appeal_decision_at=NOW() WHERE id=?"
                )->execute([$reviewerId, $claimId]);
            }

            // Guard: the item must still be claimable. If it already has an
            // approved claim, reject this instead of double-approving.
            $itm = $pdo->prepare("UPDATE items SET status='claimed' WHERE id=? AND status IN ('open','in_custody')");
            $itm->execute([$c['item_id']]);
            if ($itm->rowCount() !== 1) {
                $pdo->prepare("UPDATE claims SET status='rejected', reject_reason=?, reviewed_by=?, reviewed_at=NOW()
                               WHERE item_id=? AND status IN ('pending','appealed')")
                    ->execute(['Another claim was already approved for this item.', $reviewerId, $c['item_id']]);
                $pdo->commit();
                return ['ok' => false, 'message' => 'This item already has an approved claim — the competing claim was rejected.'];
            }

            // Reject any remaining pending claims on the same item so exactly
            // one approved claim can ever exist.
            $pdo->prepare("UPDATE claims SET status='rejected', reject_reason=?, reviewed_by=?, reviewed_at=NOW()
                           WHERE item_id=? AND status IN ('pending','appealed')")
                ->execute(['Another claim was approved for this item.', $reviewerId, $c['item_id']]);
            $pdo->commit();

            add_notification($c['claimant_id'],
                "Your claim for '{$c['item_title']}' has been approved. Reference code: {$ref}",
                '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');
            add_notification($c['finder_id'],
                "A claim for your found item '{$c['item_title']}' was approved and the item is now claimed.",
                '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');

            require_once __DIR__ . '/mailer.php';
            require_once __DIR__ . '/whatsapp.php';
            require_once __DIR__ . '/telegram.php';
            if (check_email_pref($c['claimant_id'], 'claims_updates')) {
                notify_claim_approved($c['claimant_email'], $c['claimant_name'], $c['item_title'], $ref);
            }
            wa_claim_approved($c['claimant_id'], $c['item_title'], $ref);
            tg_claim_approved($c['claimant_id'], $c['item_title'], $ref);

            log_audit('approve', 'claim', $claimId, 'Approved. Reference: ' . $ref . ' (confidence ' . $confidence . ')', $reviewerId);
            invalidate_stats_cache();
            return ['ok' => true, 'message' => "Claim #{$claimId} approved. Reference: {$ref}"];
        }

        if ($action === 'reject') {
            $reason = trim(sanitize((string)$rejectReason));
            $pdo->prepare("UPDATE claims SET status='rejected', reject_reason=?, reviewed_by=?, reviewed_at=NOW(),
                           appeal_decision='none', appeal_decision_by=NULL, appeal_decision_at=NULL,
                           decision_due_at=NULL WHERE id=?")
                ->execute([$reason ?: null, $reviewerId, $claimId]);

            add_notification($c['claimant_id'],
                "Your claim for '{$c['item_title']}' was not approved." . ($reason ? " Reason: {$reason}" : '') .
                ' You may appeal this decision.',
                '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');

            require_once __DIR__ . '/mailer.php';
            require_once __DIR__ . '/whatsapp.php';
            require_once __DIR__ . '/telegram.php';
            if (check_email_pref($c['claimant_id'], 'claims_updates')) {
                notify_claim_rejected($c['claimant_email'], $c['claimant_name'], $c['item_title'], $reason ?: 'No reason given');
            }
            wa_claim_rejected($c['claimant_id'], $c['item_title'], $reason ?: 'No reason given');
            tg_claim_rejected($c['claimant_id'], $c['item_title'], $reason ?: 'No reason given');

            log_audit('reject', 'claim', $claimId, $reason ?: 'Rejected without reason', $reviewerId);
            invalidate_stats_cache();
            return ['ok' => true, 'message' => "Claim #{$claimId} rejected."];
        }

        return ['ok' => false, 'message' => 'Unknown claim action.'];
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_exception($e);
        return ['ok' => false, 'message' => 'Something went wrong while processing the claim.'];
    }
}

/**
 * Decide a claimant's appeal of a rejected claim (Weakness 4).
 *
 *   'uphold'    → overrides the rejection, approves the claim
 *   'dismiss'   → the original rejection stands
 *
 * Only an admin/security reviewer who is NOT a party to the claim may
 * decide — reuses the same conflict-of-interest and item validation.
 */
function review_appeal(int $claimId, string $decision, int $reviewerId, ?string $note = null): array
{
    if (!in_array($decision, ['uphold', 'dismiss'], true)) {
        return ['ok' => false, 'message' => 'Unknown appeal decision.'];
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT cl.*, i.title AS item_title, i.user_id AS finder_id, i.type AS item_type,
                i.status AS item_status, i.is_high_value,
                i.verification_questions AS finder_questions,
                u.email AS claimant_email, u.full_name AS claimant_name
         FROM claims cl
         JOIN items i ON i.id = cl.item_id
         JOIN users u ON u.id = cl.claimant_id
         WHERE cl.id=? AND cl.status='appealed'"
    );
    $stmt->execute([$claimId]);
    $c = $stmt->fetch();
    if (!$c) {
        return ['ok' => false, 'message' => 'Claim is not awaiting an appeal decision.'];
    }
    if ($c['item_type'] !== 'found') {
        return ['ok' => false, 'message' => 'This claim does not target a found item.'];
    }
    if ($c['item_status'] !== 'open' && $c['item_status'] !== 'in_custody') {
        return ['ok' => false, 'message' => 'The item is no longer claimable, so this appeal cannot be upheld.'];
    }
    // Weakness 5 — conflict of interest applies to appeals too.
    if ((int)$reviewerId === (int)$c['claimant_id'] || (int)$reviewerId === (int)$c['finder_id']) {
        log_audit('blocked_conflict', 'claim', $claimId, 'Reviewer is a party to the appeal — blocked', $reviewerId);
        return ['ok' => false, 'message' => 'You cannot decide this appeal — you are a party to it. Another administrator or the security office must review it.'];
    }

    $note = trim(sanitize((string)$note));

    try {
        if ($decision === 'dismiss') {
            $pdo->prepare(
                "UPDATE claims SET status='rejected', appeal_decision='dismissed', appeal_decision_by=?, appeal_decision_at=NOW(), decision_due_at=NULL WHERE id=?"
            )->execute([$reviewerId, $claimId]);

            add_notification($c['claimant_id'],
                "Your appeal for '{$c['item_title']}' was dismissed — the original decision stands." . ($note ? " Note: {$note}" : ''),
                '/pages/item_detail.php?id=' . $c['item_id'], 'claims_updates');
            log_audit('appeal_dismiss', 'claim', $claimId, $note ?: 'Appeal dismissed', $reviewerId);
            return ['ok' => true, 'message' => "Appeal for claim #{$claimId} dismissed."];
        }

        // uphold → run the normal approve path (it accepts 'appealed').
        return review_claim($claimId, 'approve', $reviewerId, null);
    } catch (\PDOException $e) {
        log_exception($e);
        return ['ok' => false, 'message' => 'Something went wrong while processing the appeal.'];
    }
}

/**
 * A rejected claimant may appeal the decision (Weakness 4). Validates that
 * the caller is the claimant and the claim was rejected (not yet decided).
 */
function submit_appeal(int $claimId, int $userId, string $reason): array
{
    $reason = trim(sanitize($reason));
    if ($reason === '') {
        return ['ok' => false, 'message' => "Please explain why you're appealing the decision."];
    }
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.item_id, cl.status, cl.appeal_decision, i.title AS item_title
         FROM claims cl JOIN items i ON i.id = cl.item_id
         WHERE cl.id=? AND cl.claimant_id=? AND cl.status='rejected'"
    );
    $stmt->execute([$claimId, $userId]);
    $c = $stmt->fetch();
    if (!$c) {
        return ['ok' => false, 'message' => 'This claim is not eligible for appeal.'];
    }
    if ($c['appeal_decision'] !== 'none') {
        return ['ok' => false, 'message' => 'An appeal decision has already been made for this claim.'];
    }
    $pdo->prepare("UPDATE claims SET status='appealed', appeal_reason=? WHERE id=? AND status='rejected'")
        ->execute([$reason, $claimId]);
    log_audit('appeal', 'claim', $claimId, 'Appealed by claimant: ' . $reason, $userId);
    return ['ok' => true, 'message' => "Your appeal for '{$c['item_title']}' has been submitted and will be reviewed."];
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

// ── Login brute-force protection ─────────────────────────────
/**
 * True when more than $max failed attempts for this (email, IP) pair
 * happened within the last $minutes — used to lock the login form.
 */
function login_attempt_blocked(string $email, string $ip, int $max = 5, int $minutes = 15): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - $minutes * 60);
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE email=? AND ip=? AND attempted_at >= ?'
    );
    $stmt->execute([strtolower($email), $ip, $cutoff]);
    return (int)$stmt->fetchColumn() >= $max;
}

/** Record one failed sign-in attempt. */
function record_failed_login(string $email, string $ip): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?,?)')
        ->execute([strtolower($email), $ip]);
    // Opportunistic prune so the table never grows unbounded.
    db()->exec("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)");
}

/** Forget this user's failed attempts after a successful sign-in. */
function clear_failed_login(string $email, string $ip): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email=? AND ip=?')
        ->execute([strtolower($email), $ip]);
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
    // Cached for a short TTL (default 60s) — the underlying query does
    // multiple COALESCE(SUM()) scans plus 3 subquery counts, so it should
    // never run on every homepage/dashboard render. Mutations call
    // invalidate_stats_cache() to refresh it immediately.
    $ttl = max(5, (int)env('STATS_CACHE_TTL', 60));
    $cached = cache_get('item_stats', $ttl);
    if (is_array($cached)) {
        return $cached;
    }
    try {
        $row = db()->query(
            "SELECT
                 COALESCE(SUM(type='lost'  AND status='open'),0)  AS lost_open,
                 COALESCE(SUM(type='found' AND status='open'),0)  AS found_open,
                 COALESCE(SUM(status='resolved'),0)               AS resolved,
                 COALESCE(SUM(status IN ('claimed','in_custody')),0) AS claimed,
                 COALESCE(SUM(status='in_custody'),0)             AS in_custody,
                 COALESCE(SUM(status='claimed'),0)                AS claimed_pending,
                 (SELECT COUNT(*) FROM items WHERE is_hidden=0)   AS total_items,
                 (SELECT COUNT(*) FROM users)                     AS total_users,
                 (SELECT COUNT(*) FROM claims WHERE status='pending') AS pending_claims
             FROM items WHERE is_hidden = 0"
        )->fetch();
    } catch (\PDOException $e) {
        log_exception($e);
        $row = false;
    }
    $stats = $row ?: [
        'lost_open' => 0, 'found_open' => 0, 'resolved' => 0, 'claimed' => 0,
        'in_custody' => 0, 'claimed_pending' => 0,
        'total_items' => 0, 'total_users' => 0, 'pending_claims' => 0,
    ];
    cache_set('item_stats', $stats);
    return $stats;
}

function unread_count(int $userId): int
{
    // Per-user session cache (default 30s) so the header badge does not
    // issue a COUNT against notifications on every single page view.
    // add_notification() and the mark-read actions clear it explicitly.
    $cacheKey = 'unread_' . $userId;
    $ttl      = max(5, (int)env('UNREAD_CACHE_TTL', 30));
    if (isset($_SESSION[$cacheKey]) && is_array($_SESSION[$cacheKey])
        && (time() - (int)($_SESSION[$cacheKey]['ts'] ?? 0)) < $ttl) {
        return (int)($_SESSION[$cacheKey]['count'] ?? 0);
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0 AND deleted_at IS NULL');
    $stmt->execute([$userId]);
    $count = (int)$stmt->fetchColumn();
    $_SESSION[$cacheKey] = ['count' => $count, 'ts' => time()];
    return $count;
}

// ── Notifications ───────────────────────────────────────────
function get_notification_prefs(int $userId): array
{
    $defaults = [
        'in_app' => 1, 'email' => 1, 'whatsapp' => 0, 'telegram' => 0,
        'potential_matches' => 1, 'claims_updates' => 1,
    ];
    $stmt = db()->prepare('SELECT * FROM notification_preferences WHERE user_id=?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ? array_merge($defaults, $row) : $defaults;
}

function save_notification_prefs(int $userId, array $post): void
{
    $prefs = get_notification_prefs($userId);
    foreach (['in_app', 'email', 'whatsapp', 'telegram', 'potential_matches', 'claims_updates'] as $field) {
        $prefs[$field] = !empty($post[$field]) ? 1 : 0;
    }

    db()->prepare(
        "INSERT INTO notification_preferences
            (user_id, in_app, email, whatsapp, telegram, potential_matches, claims_updates)
         VALUES (?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
            in_app=VALUES(in_app), email=VALUES(email), whatsapp=VALUES(whatsapp),
            telegram=VALUES(telegram),
            potential_matches=VALUES(potential_matches), claims_updates=VALUES(claims_updates)"
    )->execute([
        $userId, $prefs['in_app'], $prefs['email'], $prefs['whatsapp'], $prefs['telegram'],
        $prefs['potential_matches'], $prefs['claims_updates'],
    ]);
}

/**
 * In-app notification, respecting the user's preferences.
 *
 * $priority is optional — when omitted it is derived from the notification
 * type (see notification_priority_for_type()). Callers may override to e.g.
 * 'critical' for a high-stakes match.
 */
function add_notification(int $userId, string $message, ?string $link = null, string $type = 'general', ?string $priority = null): void
{
    $prefs = get_notification_prefs($userId);
    if (empty($prefs['in_app'])) {
        return;
    }
    $typeKeys = ['potential_matches', 'claims_updates'];
    if (in_array($type, $typeKeys, true) && empty($prefs[$type])) {
        return;
    }
    if ($priority === null) {
        $priority = notification_priority_for_type($type);
    }
    if (!in_array($priority, ['critical', 'high', 'medium', 'low'], true)) {
        $priority = 'medium';
    }
    db()->prepare('INSERT INTO notifications (user_id, type, priority, message, link) VALUES (?,?,?,?,?)')
        ->execute([$userId, $type, $priority, $message, $link]);
    clear_unread_cache($userId);
}

/**
 * Default priority for a notification type. Callers can still override by
 * passing an explicit $priority to add_notification().
 */
function notification_priority_for_type(string $type): string
{
    return match ($type) {
        'potential_matches' => 'high',
        'saved_search'      => 'high',
        'claims_updates'    => 'medium',
        default             => 'low',
    };
}

/**
 * Logical category a notification belongs to, used by the Notification
 * Center filters (All / Unread / Read / Claims / Matches / System).
 */
function notification_category(string $type): string
{
    return match (true) {
        in_array($type, ['claims_updates', 'claim_received', 'claim_approved', 'claim_rejected'], true) => 'claims',
        in_array($type, ['potential_matches', 'saved_search'], true)                                     => 'matches',
        default                                                                                          => 'system',
    };
}

/**
 * Badge metadata (Bootstrap label colours) for a priority value.
 */
function notification_priority_badge(string $priority): array
{
    return match ($priority) {
        'critical' => ['label' => 'Critical', 'class' => 'text-bg-danger'],
        'high'     => ['label' => 'High',     'class' => 'text-bg-warning'],
        'medium'   => ['label' => 'Medium',   'class' => 'text-bg-secondary'],
        default    => ['label' => 'Low',      'class' => 'text-bg-light border'],
    };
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
    $typeKeys = ['potential_matches', 'claims_updates'];
    if (in_array($type, $typeKeys, true) && empty($prefs[$type])) {
        return false;
    }
    return true;
}

/**
 * Should this user receive Telegram messages for the given type?
 * (The actual chat binding is checked in tg_user_chat_id().)
 */
function check_telegram_pref(int $userId, string $type = 'general'): bool
{
    $prefs = get_notification_prefs($userId);
    if (empty($prefs['telegram'])) {
        return false;
    }
    $typeKeys = ['potential_matches', 'claims_updates'];
    if (in_array($type, $typeKeys, true) && empty($prefs[$type])) {
        return false;
    }
    return true;
}

// ── Saved-search subscriptions ("notify me about X") ────────
function save_search(int $userId, string $label, array $where): void
{
    if ($label === '' && empty($where)) {
        return;
    }
    db()->prepare(
        'INSERT INTO saved_searches (user_id, label, q, type, category_id, location_id)
         VALUES (?,?,?,?,?,?)'
    )->execute([
        $userId,
        mb_substr($label, 0, 190) ?: null,
        isset($where['q']) && $where['q'] !== '' ? mb_substr((string)$where['q'], 0, 190) : null,
        !empty($where['type']) ? $where['type'] : null,
        !empty($where['cat']) && $where['cat'] > 0 ? (int)$where['cat'] : null,
        !empty($where['loc']) && $where['loc'] > 0 ? (int)$where['loc'] : null,
    ]);
}

function get_saved_searches(int $userId): array
{
    $s = db()->prepare('SELECT * FROM saved_searches WHERE user_id=? ORDER BY created_at DESC');
    $s->execute([$userId]);
    return $s->fetchAll();
}

/**
 * Notify users whose active saved search matches a newly reported
 * item. Called from the match worker alongside match_item() so it
 * never blocks the report submission request path.
 */
function notify_saved_search_matches(PDO $pdo, int $itemId): void
{
    $item = $pdo->prepare("SELECT id, type, title, description, category_id, location_id FROM items WHERE id=?");
    $item->execute([$itemId]);
    $item = $item->fetch();
    if (!$item) {
        return;
    }

    $kw = match_keywords($item['title'] . ' ' . $item['description']);
    if (!$kw) {
        // Fall back to matching against saved keyword strings.
        $kw = [];
    }

    $w = $pdo->prepare(
        "SELECT ss.*, u.full_name FROM saved_searches ss
         JOIN users u ON u.id = ss.user_id
         WHERE ss.active=1"
    );
    $w->execute();
    foreach ($w->fetchAll() as $s) {
        $match = false;
        // Type filter
        if (!empty($s['type']) && $s['type'] !== $item['type']) {
            continue;
        }
        if (!empty($s['category_id']) && (int)$s['category_id'] !== (int)$item['category_id']) {
            continue;
        }
        if (!empty($s['location_id']) && (int)$s['location_id'] !== (int)$item['location_id']) {
            continue;
        }
        // Keyword filter OR free-text label against the item text
        if (!empty($s['q'])) {
            $q   = mb_strtolower($s['q']);
            $hay = mb_strtolower($item['title'] . ' ' . $item['description']);
            foreach (match_keywords($s['q']) as $term) {
                if (mb_strpos($hay, $term) !== false) {
                    $match = true;
                    break;
                }
            }
            if (!$match && $q !== '' && $q === mb_strtolower($s['label'])) {
                $match = false;
            }
        } else {
            // No keyword — filtered on type/category/location only matches.
            $match = true;
        }

        if ($match) {
            add_notification(
                (int)$s['user_id'],
                "New " . $item['type'] . " report may match your saved search" .
                (!empty($s['label']) ? " '{$s['label']}'" : '') . ": {$item['title']}.",
                '/pages/item_detail.php?id=' . $itemId,
                'potential_matches'
            );
            if (check_telegram_pref((int)$s['user_id'], 'potential_matches')) {
                require_once __DIR__ . '/telegram.php';
                tg_saved_search_match(
                    (int)$s['user_id'],
                    (string)($s['label'] ?? ''),
                    (string)$item['title'],
                    $itemId
                );
            }
        }
    }
}

