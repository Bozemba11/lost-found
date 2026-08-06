<?php
/**
 * Conservative dead-CSS pruner for a single stylesheet.
 *
 * Removes a rule only when EVERY class token in its selector belongs to a
 * confirmed-dead family (legacy class reworked out; no longer referenced in
 * any template, JS, or dynamic prefix). Mixed selectors (e.g. a dead class
 * descendant of a live Bootstrap class) are preserved, as are at-rules
 * (@media/@supports) unless they end up empty after pruning nested rules.
 *
 * Usage: php scripts/prune_dead_css.php assets/css/style.css
 */

$target = $argv[1] ?? null;
if (!$target) {
    fwrite(STDERR, "Usage: php scripts/prune_dead_css.php <file>\n");
    exit(2);
}
if (!file_exists($target)) {
    fwrite(STDERR, "Not found: $target\n");
    exit(1);
}

// Confirmed-dead legacy families (plain class, or BEM descendants of each).
$dead = [
    'bg-system-bg',
    'aru-app-body',
    'aru-brand-icon',
    'aru-dropdown',
    'aru-page-eyebrow',
    'aru-page-header',
    'aru-footer-brand',
    'aru-footer-nav',
    'hero-section',
    'hero-eyebrow',
    'hero-lead',
    'hero-report-paths',
    'hero-path',
    'hero-path-icon',
    'activity-item',
    'activity-icon',
    'activity-content',
    'activity-time',
    'stat-icon-circle',
    'dash-panel',
    'dash-action',
    'dash-table',
    'dash-empty',
    'home-stat',
];

function isDeadClass(string $c, array $dead): bool {
    foreach ($dead as $p) {
        if ($c === $p) {
            return true;
        }
        if (strncmp($c, $p . '-', strlen($p) + 1) === 0) {
            return true;
        }
        if (strncmp($c, $p . '__', strlen($p) + 2) === 0) {
            return true;
        }
    }
    return false;
}

// A rule is dropped only if it has at least one class and ALL are dead.
function allDead(string $selector, array $dead): bool {
    if (!preg_match_all('/\.([A-Za-z0-9_-]+)/', $selector, $m)) {
        return false;
    }
    foreach ($m[1] as $c) {
        if (!isDeadClass($c, $dead)) {
            return false;
        }
    }
    return true;
}

$lenCapsule = function ($b): string {
    return $b === '' ? '' : $b;
};

function prune(string $css, array $dead): string {
    $out    = '';
    $len    = strlen($css);
    $i      = 0;
    $padded = 0;
    while ($i < $len) {
        $br = strpos($css, '{', $i);
        if ($br === false) {
            $out .= substr($css, $i);
            break;
        }
        $prelude = rtrim(substr($css, $i, $br - $i));
        // The leading whitespace between the previous rule and this prelude is
        // preserved so output stays readable.
        $lead = substr($css, $i, $br - $i - strlen($prelude));

        // Find matching close brace (respect nesting).
        $depth = 1;
        $j     = $br + 1;
        while ($j < $len && $depth > 0) {
            if ($css[$j] === '{') {
                $depth++;
            } elseif ($css[$j] === '}') {
                $depth--;
            }
            $j++;
        }
        $body = substr($css, $br + 1, $j - $br - 2);

        $isAt = preg_match('/^\s*@(\S+)/', $prelude, $am);
        if ($isAt) {
            $kind = $am[1];
            // Nested at-rules we can recurse into.
            if (in_array(strtolower($kind), ['media', 'supports', 'container', 'keyframes'], true)) {
                $inner = prune($body, $dead);
                if (trim($inner) === '') {
                    // empty at-rule after pruning -> drop it and following whitespace
                    $out .= $lead;
                    $i    = $j;
                    continue;
                }
                $out .= $prelude . '{' . $inner . '}';
            } else {
                // @font-face, @import, @charset, @layer: keep verbatim.
                $out .= $lead . $prelude . '{' . $body . '}';
            }
        } else {
            if (allDead($prelude, $dead)) {
                // drop rule entirely (and the trailing whitespace we skip) 
                $out .= $lead;
            } else {
                $out .= $lead . $prelude . '{' . $body . '}';
            }
        }
        $i = $j;
        // skip up to newline spacing that we already consumed via next iteration
        $pad = 0;
        $i   += 0;
    }
    return $out;
}

$in   = file_get_contents($target);
$out  = prune($in, $dead);
$orig = trim($in) === trim($out);

if ($orig) {
    echo "Already clean — nothing removed in $target\n";
    exit(0);
}

file_put_contents($target, $out);
echo "Pruned $target\n";