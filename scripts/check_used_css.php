<?php
/**
 * Dead-CSS analyzer (read-only). Scans PHP templates and flags CSS selector
 * rules whose classes never appear — either literally or as a prefix-build —
 * in any template. Dynamic PHP-built selectors such as `class="btn-ops-<?= ... ?>"`
 * are recognized because the literal `btn-ops-` prefix is present in source.
 *
 * Usage: php scripts/check_used_css.php [public.css|style.css|admin.css]
 */

$root  = dirname(__DIR__);
$which = isset($argv[1]) ? $argv[1] : 'public.css';
$css   = $root . '\\assets\\css\\' . $which;
if (!file_exists($css)) {
    fwrite(STDERR, "CSS file not found: $css\n");
    exit(1);
}

// Build a class/id vocabulary from every PHP template (grab literal strings).
$vocab = [];
$iter  = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($iter as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    $src = file_get_contents($f->getPathname());
    foreach (['"', "'"] as $q) {
        $pattern = '/' . $q . '([^' . $q . ']*)' . $q . '/s';
        if (preg_match_all($pattern, $src, $m)) {
            foreach ($m[1] as $lit) {
                foreach (preg_split('/\s+/', trim($lit)) as $w) {
                    if (preg_match('/^[A-Za-z_][-A-Za-z0-9_.]*$/', $w, $w2)) {
                        $vocab[$w2[0]] = 1;
                    }
                }
            }
        }
    }
}

$raw  = file_get_contents($css);
$rules = [];
preg_match_all('/([^{}]+)[{]/s', $raw, $m);
$unused = [];
$used   = 0;
foreach ($m[1] as $selRaw0) {
    $selRaw0 = trim($selRaw0);
    if ($selRaw0 === '' || strpos($selRaw0, '@') !== false) {
        continue; // at-rules / keyframes / media skipped
    }
    $sel = trim(explode(',', $selRaw0)[0]);
    $tokens = [];
    if (preg_match_all('/(?:\.|#)([A-Za-z0-9_-]+)/', $sel, $tk)) {
        $tokens = $tk[1];
    }
    if (!$tokens) {
        continue;
    }
    $any = false;
    foreach ($tokens as $t) {
        if (isset($vocab[$t])) {
            $any = true;
            break;
        }
        foreach ($vocab as $v => $noop) {
            if (strlen($v) >= 3 && strlen($v) < strlen($t)
                && strncmp($t, $v, strlen($v)) === 0) {
                $any = true;
                break;
            }
        }
        if ($any) {
            break;
        }
    }
    if ($any) {
        $used++;
    } else {
        $unused[] = $sel;
    }
}

echo $which . ' - rules scanned: ' . ($used + count($unused)) . "\n";
echo '  used: ' . $used . '  candidate-unused: ' . count($unused) . "\n\n";

foreach ($unused as $u) {
    if (strlen($u) > 90) {
        $u = substr($u, 0, 90) . '...';
    }
    echo '  ' . $u . "\n";
}