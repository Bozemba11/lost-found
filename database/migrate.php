<?php
// ============================================================
// database/migrate.php — CLI migration runner
//
// Applies forward-only SQL migrations in database/migrations/
// (sorted by filename) that have not yet been recorded in the
// schema_migrations table. Re-running is safe — applied files
// are skipped.
//
// Usage:
//   php database/migrate.php            # apply pending migrations
//   php database/migrate.php --list     # show pending/applied
//   php database/migrate.php --redo 004 # force a migration to re-run
// ============================================================

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
// Reconnect to the target schema; if the database doesn't exist yet,
// create it (matches the CREATE DATABASE in schema.sql).
$pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE `" . DB_NAME . "`");

$migrationsDir = __DIR__ . '/migrations';

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `version`    VARCHAR(190) NOT NULL,
        `name`       VARCHAR(190) NOT NULL,
        `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`version`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

function applied_versions(PDO $pdo): array
{
    return array_map(fn($r) => $r['version'], $pdo->query("SELECT version FROM schema_migrations")->fetchAll());
}

function out(string $msg): void { echo $msg . PHP_EOL; }

$files = glob($migrationsDir . '/*.sql');
sort($files, SORT_NATURAL);

$applied = applied_versions($pdo);
$listOnly = in_array('--list', $argv, true);
$redo = null;
foreach ($argv as $arg) {
    if (str_starts_with((string)$arg, '--redo=')) {
        $redo = substr((string)$arg, 7);
    }
}

$pendingCount = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    $isApplied = in_array($version, $applied, true);
    $force = $redo !== null && str_starts_with($version, $redo);

    if ($listOnly || (!$isApplied && $redo === null) || ($isApplied && $force)) {
        out(($isApplied && $force ? '[redo]  ' : ($isApplied ? '[ok]    ' : '[apply] ')) . $version);
    }

    if ($listOnly) {
        continue;
    }

    if ($isApplied && !$force) {
        continue;
    }
    $pendingCount++;

    $sql = file_get_contents($file);
    if ($sql === false) {
        out("ERROR: could not read {$version}");
        exit(1);
    }

    try {
        $pdo->exec($sql);
        if ($force) {
            $pdo->prepare("DELETE FROM schema_migrations WHERE version=?")->execute([$version]);
        }
        $stmt = $pdo->prepare("INSERT IGNORE INTO schema_migrations (version, name) VALUES (?, ?)");
        $stmt->execute([$version, basename($file)]);
        out("   applied {$version}");
    } catch (PDOException $e) {
        out("FAILED {$version}: " . $e->getMessage());
        exit(1);
    }
}

if (!$listOnly) {
    out($pendingCount === 0 ? "Database is up to date (" . count($files) . " migrations)." : "Applied {$pendingCount} migration(s).");
}
