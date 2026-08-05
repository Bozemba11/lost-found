<?php
// ============================================================
// scripts/build_assets.php — CLI asset minifier (no build toolchain)
//
// Minifies the hand-written CSS files into *.min.css next to them,
// using a deliberately conservative transform — strip /* */ comments,
// collapse whitespace, and drop spaces around braces / semicolons /
// commas / combinators. It never rewrites selectors or values, so it
// cannot break a rule. The public/admin pages serve the .min files
// with a ?v= version query and far-future cache headers.
//
// Usage:
//   php scripts/build_assets.php            # regenerate all *.min.css
//   php scripts/build_assets.php --check    # exit 1 if any is stale
// ============================================================

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$dir       = dirname(__DIR__) . '/assets/css';
$checkOnly = in_array('--check', $argv, true);
$anyStale  = false;

function minify_css(string $css): string
{
    $css = preg_replace('#/\*.*?\*/#s', '', $css);          // comments
    $css = preg_replace('/[ \t\r\n\f]+/', ' ', $css);        // collapse whitespace
    $css = preg_replace('/\s*([{};,])\s*/', '$1', $css);     // around braces/semis/commas
    $css = preg_replace('/\s*([>+~])\s*/', '$1', $css);      // combinators
    $css = preg_replace('/;}/', '}', $css);                  // trailing ;
    return trim($css);
}

foreach (glob($dir . '/*.css') as $src) {
    $base = basename($src);
    if (str_ends_with($base, '.min.css')) {
        continue;
    }
    $min = substr($src, 0, -4) . '.min.css';
    $out = minify_css((string)file_get_contents($src)) . "\n";

    if (is_file($min) && file_get_contents($min) === $out) {
        echo "  ok    $base -> " . basename($min) . PHP_EOL;
        continue;
    }
    $anyStale = true;
    if ($checkOnly) {
        echo "STALE   $base -> " . basename($min) . PHP_EOL;
        continue;
    }
    file_put_contents($min, $out);
    $before = strlen(file_get_contents($src));
    $after  = strlen($out);
    printf("  min   %s -> %s  (%s -> %s bytes, -%d%%)\n",
        $base, basename($min), number_format($before), number_format($after),
        $before > 0 ? (int)round(100 * ($before - $after) / $before) : 0);
}

exit($checkOnly && $anyStale ? 1 : 0);
