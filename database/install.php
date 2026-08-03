<?php
// ============================================================
// database/install.php — first-time installer (CLI)
//
// 1. Creates the database (if missing) and applies schema.sql.
// 2. Seeds categories + locations (from schema.sql).
// 3. Creates the admin and security accounts with password_hash()
//    of the passwords YOU provide — no credential ships in the repo.
//
// Usage:
//   php database/install.php
//
// Passwords (admin / security) are read from the ADMIN_PASSWORD and
// SECURITY_PASSWORD environment variables, or prompted interactively.
// In a non-interactive shell (CI/pipelines) a random password is
// generated and printed instead.
//
// Safe to re-run: exits early if the database is already initialised.
// ============================================================

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

function install_out(string $msg): void { echo $msg . PHP_EOL; }

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// ── 1. Guard against re-running on an existing database ──────
$pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE `" . DB_NAME . "`");

$hasItems = false;
try {
    $hasItems = (bool)$pdo->query("SELECT COUNT(*) FROM items")->fetchColumn();
} catch (PDOException $e) {
    $hasItems = false;
}

if ($hasItems && !in_array('--force', $argv, true)) {
    install_out("Database '" . DB_NAME . "' already contains data.");
    install_out("Refusing to wipe it. For upgrades run: php database/migrate.php");
    install_out("To start over from scratch add --force (DESTROYS ALL DATA).");
    exit(1);
}

// ── 2. Apply schema ──────────────────────────────────────────
install_out("Applying database/schema.sql ...");
$schemaSql = file_get_contents(__DIR__ . '/schema.sql');
if ($schemaSql === false) {
    install_out("ERROR: cannot read database/schema.sql");
    exit(1);
}
try {
    $pdo->exec($schemaSql);
} catch (PDOException $e) {
    install_out("ERROR applying schema: " . $e->getMessage());
    exit(1);
}
$pdo->exec("USE `" . DB_NAME . "`");
install_out("   schema OK (categories, locations, tables created).");

// ── 2b. Record the migrations that schema.sql already covers ──
// schema.sql is the full current schema, so every existing migration
// is considered applied on a fresh install. This keeps a subsequent
// `php database/migrate.php` a no-op instead of failing on
// duplicate-column ALTERs.
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `version`    VARCHAR(190) NOT NULL,
        `name`       VARCHAR(190) NOT NULL,
        `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`version`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$migrationFiles = glob(__DIR__ . '/migrations/*.sql');
sort($migrationFiles, SORT_NATURAL);
$stmt = $pdo->prepare("INSERT IGNORE INTO schema_migrations (version, name) VALUES (?, ?)");
foreach ($migrationFiles as $file) {
    $stmt->execute([basename($file, '.sql'), basename($file)]);
}
install_out("   migrations baseline recorded (" . count($migrationFiles) . ").");

// ── 3. Create admin + security accounts ──────────────────────
function install_password(string $label, string $envKey): string
{
    $val = env($envKey, '');
    if ($val !== '') {
        install_out("   {$label}: using password from {$envKey}.");
        return $val;
    }
    if (defined('STDIN') && stream_isatty(STDIN)) {
        while (true) {
            echo "   {$label} password (min 8 chars): ";
            $pw = trim(fgets(STDIN));
            if (strlen($pw) >= 8) {
                return $pw;
            }
            install_out("   Password too short — try again.");
        }
    }
    $random = bin2hex(random_bytes(8));
    install_out("   {$label}: no {$envKey} set and shell is non-interactive → generated: {$random}");
    return $random;
}

$adminPw    = install_password('Admin', 'ADMIN_PASSWORD');
$securityPw = install_password('Security', 'SECURITY_PASSWORD');

$adminEmail    = env('ADMIN_EMAIL', 'admin@aru.ac.tz');
$securityEmail = env('SECURITY_EMAIL', 'security@aru.ac.tz');

$stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?,?,?,?)");
$stmt->execute(['System Administrator', $adminEmail, hash_password($adminPw), 'admin']);
$adminId = (int)$pdo->lastInsertId();
$stmt->execute(['Campus Security Desk', $securityEmail, hash_password($securityPw), 'security']);
$securityId = (int)$pdo->lastInsertId();

$prefStmt = $pdo->prepare("INSERT INTO notification_preferences (user_id) VALUES (?)");
$prefStmt->execute([$adminId]);
$prefStmt->execute([$securityId]);

install_out("");
install_out("Created accounts:");
install_out("  Admin    -> {$adminEmail}   (role: admin)");
install_out("  Security -> {$securityEmail}   (role: security)");
install_out("");
install_out("Install complete. Login at " . APP_URL . "/auth/login.php");
install_out("Record your passwords somewhere safe — they are not stored anywhere else.");
