<?php
// ============================================================
// scripts/lint.php — syntax lint every PHP file in the project
//
// Runs the PHP tokenizer-level syntax check (`php -l`) over all
// .php files outside vendor/ and the composer cache, and exits
// non-zero if any file fails. Invoke via: composer lint
// ============================================================

$root   = dirname(__DIR__);
$exclude = ['vendor', '.git', 'var'];
$ext    = 'php';

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

$failed = 0;
$total  = 0;

foreach ($it as $file) {
    /** @var SplFileInfo $file */
    if ($file->getExtension() !== $ext || $file->getBasename()[0] === '.') {
        continue;
    }
    $rel = substr($file->getPathname(), strlen($root) + 1);
    $parts = explode(DIRECTORY_SEPARATOR, $rel);
    if (in_array($parts[0], $exclude, true)) {
        continue;
    }
    $total++;

    $cmd   = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1';
    $out   = [];
    $code  = 0;
    exec($cmd, $out, $code);

    if ($code !== 0) {
        echo "FAIL $rel\n    " . implode("\n    ", $out) . "\n";
        $failed++;
    }
}

echo $failed === 0
    ? "Lint OK — $total files, no syntax errors.\n"
    : "Lint FAILED — $failed of $total files have syntax errors.\n";

exit($failed > 0 ? 1 : 0);
