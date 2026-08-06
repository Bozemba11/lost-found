<?php
// ============================================================
// scripts/cleanup_uploads.php — CLI: strip metadata from uploads
//
// Re-encodes every uploaded original (items + claims) through GD,
// which drops all embedded metadata (EXIF/GPS, XMP, ICC, PNG text
// chunks) — same sanitizer the upload path applies at ingest — and
// regenerates the WebP + thumbnail variants from the clean file.
//
// Run once after deploying the upload hardening, and any time you
// restore an old backup or import images produced before the fix.
//
// Usage:
//   php scripts/cleanup_uploads.php            # strip + regen variants
//   php scripts/cleanup_uploads.php --dry-run  # report only, no writes
// ============================================================

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/includes/helpers.php';

$dryRun = in_array('--dry-run', $argv, true);
$dirs   = [UPLOAD_ITEMS, UPLOAD_CLAIMS];
$seen   = 0;
$stripped = 0;
$variantOk = 0;
$failed  = 0;

foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $files = [];
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        foreach (glob($dir . '*.' . $ext) ?: [] as $f) {
            $files[] = $f;
        }
    }
    foreach ($files as $f) {
        $base = basename($f);
        // Skip thumbnail variants — they are GD output, already clean.
        // Note: full-size .webp files are processed too: they may be
        // legacy originals uploaded as WebP (which can carry an EXIF
        // chunk), and re-encoding them is harmless either way.
        if (str_starts_with($base, 'thumb_')) {
            continue;
        }
        $seen++;

        if ($dryRun) {
            echo "  would process: $f" . PHP_EOL;
            continue;
        }

        if (strip_image_metadata($f)) {
            $stripped++;
        } else {
            $failed++;
            echo "  STRIP-FAIL:   $f" . PHP_EOL;
        }
        generate_image_variants($f);
        if (is_file(str_replace('.' . pathinfo($f, PATHINFO_EXTENSION), '.webp', $f))) {
            $variantOk++;
        }
    }
}

printf(
    "%d original(s) seen, %d metadata-stripped, %d with webp variant, %d failed%s" . PHP_EOL,
    $seen,
    $stripped,
    $variantOk,
    $failed,
    $dryRun ? ' (dry run)' : ''
);
exit($failed ? 1 : 0);
