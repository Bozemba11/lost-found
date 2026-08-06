<?php
// ============================================================
// admin/backup.php — Database backup & restore
//
// Backup:   streams a complete SQL dump (schema + data) as a
//           downloadable .sql file, generated in pure PHP — no
//           mysqldump binary required, so it works on shared
//           hosting too.
// Restore:  accepts an uploaded .sql dump and executes it.
//           Destructive by nature — requires an explicit
//           confirmation checkbox and is strictly admin-only.
//
// The restore statement splitter is quote/comment-aware, so
// semicolons inside string values (e.g. a description containing
// ';') never break a statement.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('admin');
$pdo      = db();
$admin_id = (int)current_user()['id'];

// ── Statement splitter ───────────────────────────────────────
/**
 * Split a SQL dump into individual statements, honouring single
 * quotes ('...'), double quotes ("..."), backticks (`...`),
 * backslash escapes (the default MySQL mode) and both line and
 * block comments. Semicolons inside string literals are safe.
 */
function sql_split_statements(string $sql): array
{
    $statements = [];
    $current    = '';
    $len        = strlen($sql);
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $inLine     = false; // -- … or # …
    $inBlock    = false; // /* … */

    for ($i = 0; $i < $len; $i++) {
        $ch  = $sql[$i];
        $nxt = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($inLine) {
            if ($ch === "\n") {
                $inLine = false;
                $current .= "\n";
            }
            continue; // drop line comments
        }
        if ($inBlock) {
            if ($ch === '*' && $nxt === '/') {
                $inBlock = false;
                $i++;
            }
            continue; // drop block comments
        }

        if ($inSingle || $inDouble || $inBacktick) {
            $current .= $ch;
            if ($ch === '\\' && $nxt !== '') {   // backslash escape
                $current .= $nxt;
                $i++;
                continue;
            }
            if ($inSingle && $ch === "'")       { $inSingle = false;   continue; }
            if ($inDouble && $ch === '"')       { $inDouble = false;   continue; }
            if ($inBacktick && $ch === '`')     { $inBacktick = false; continue; }
            continue;
        }

        if ($ch === '-' && $nxt === '-') { $inLine = true; $i++; continue; }
        if ($ch === '#')                 { $inLine = true; continue; }
        if ($ch === '/' && $nxt === '*') { $inBlock = true; $i++; continue; }
        if ($ch === "'") { $inSingle = true;   $current .= $ch; continue; }
        if ($ch === '"') { $inDouble = true;   $current .= $ch; continue; }
        if ($ch === '`') { $inBacktick = true; $current .= $ch; continue; }

        if ($ch === ';') {
            $stmt = trim($current);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $current = '';
            continue;
        }

        $current .= $ch;
    }

    $stmt = trim($current);
    if ($stmt !== '') {
        $statements[] = $stmt;
    }

    return $statements;
}

// ── Dump generator ───────────────────────────────────────────
/**
 * Stream a complete dump of the current database: header, one
 * DROP + CREATE per table, and batched INSERTs (50 rows each).
 */
function db_stream_dump(PDO $pdo): void
{
    $head = "-- ============================================================\n"
          . "-- ARU Lost & Found — database backup\n"
          . "-- Generated: " . date('c') . "\n"
          . "-- Server: " . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n"
          . "-- Database: " . DB_NAME . "\n"
          . "-- Restoring this file REPLACES the current database.\n"
          . "-- ============================================================\n\n"
          . "SET NAMES utf8mb4;\n"
          . "SET FOREIGN_KEY_CHECKS = 0;\n"
          . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n";
    echo $head;

    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $table  = (string)$table;
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);

        echo "-- ------------------------------------------------------------\n";
        echo "-- Table structure for `{$table}`\n";
        echo "-- ------------------------------------------------------------\n";
        echo "DROP TABLE IF EXISTS `{$table}`;\n";
        echo $create[1] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `{$table}`");
        $first = $rows->fetch(PDO::FETCH_ASSOC);
        if ($first === false) {
            continue; // empty table
        }

        $cols    = array_keys($first);
        $colList = '`' . implode('`, `', $cols) . '`';
        $batch   = [];
        $flush   = static function () use (&$batch, $table, $colList): void {
            if (!$batch) {
                return;
            }
            echo "INSERT INTO `{$table}` ({$colList}) VALUES\n  " . implode(",\n  ", $batch) . ";\n";
            $batch = [];
        };

        $write = static function (array $row) use ($pdo, &$batch, $flush): void {
            $vals = [];
            foreach ($row as $v) {
                $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            }
            $batch[] = '(' . implode(', ', $vals) . ')';
            if (count($batch) >= 50) {
                $flush();
            }
        };

        $write($first);
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $write($row);
        }
        $flush();
        echo "\n";

        // Push each table to the client as it is written so big dumps do not
        // pile up in memory. flush() only touches system-level buffers, so
        // callers capturing output with ob_start() are unaffected.
        if (function_exists('flush')) {
            flush();
        }
    }

    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
}

// ── Restore (POST only, CSRF + confirmation) ─────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['action'] ?? '') === 'restore') {
    $err = null;

    if (empty($_POST['confirm'])) {
        $err = 'You must tick the confirmation box — restoring replaces all current data.';
    } else {
        $file = $_FILES['sql_file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = 'No file was uploaded (or the upload failed).';
        } elseif ((int)$file['size'] > 25 * 1048576) {
            $err = 'The file is larger than the 25 MB limit.';
        } elseif (strtolower((string)pathinfo($file['name'] ?? '', PATHINFO_EXTENSION)) !== 'sql') {
            $err = 'Only .sql files can be restored.';
        }
    }

    if ($err === null) {
        $sql = (string)file_get_contents($file['tmp_name']);
        if (!preg_match('/\b(CREATE\s+TABLE|INSERT\s+INTO)\b/i', $sql)) {
            $err = 'The file does not look like a SQL dump (no CREATE TABLE or INSERT statements found).';
        } else {
            $statements = sql_split_statements($sql);
            if (count($statements) > 5000) {
                $err = 'The dump contains too many statements (' . count($statements) . ') — refused.';
            }
        }
    }

    if ($err !== null) {
        set_flash('error', $err);
    } else {
        $ok = 0; $failed = 0; $firstError = null;
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($statements as $stmt) {
                try {
                    $pdo->exec($stmt);
                    $ok++;
                } catch (PDOException $e) {
                    $failed++;
                    $firstError = $firstError ?? $e->getMessage();
                    log_exception($e);
                }
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (PDOException $e) {
            log_exception($e);
            set_flash('error', 'Restore aborted mid-way: ' . $e->getMessage());
            header('Location: ' . APP_URL . '/admin/backup.php');
            exit;
        }

        log_audit('restore', 'database', null, "Restored dump: {$ok} OK, {$failed} failed", $admin_id);
        if ($failed === 0) {
            set_flash('success', "Database restored — {$ok} statements executed.");
        } else {
            set_flash('warning', "Restore finished with {$failed} failed statement(s) of " . ($ok + $failed) . '.'
                . ($firstError ? ' First error: ' . $firstError : ''));
        }
    }

    header('Location: ' . APP_URL . '/admin/backup.php');
    exit;
}

// ── Download (GET) ───────────────────────────────────────────
if (($_GET['action'] ?? '') === 'download') {
    log_audit('backup', 'database', null, 'Downloaded SQL dump', $admin_id);
    $filename = 'aru_lost_found_dump_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    // Stream in chunks — clear any inherited output buffers so the dump
    // is pushed straight to the client instead of accumulating in memory.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    db_stream_dump($pdo);
    exit;
}

$page_title    = 'Backup & Restore';
$page_subtitle = 'Download a full SQL dump of the database, or restore it from one.';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h4><?= e($page_title) ?></h4>
    <span class="text-muted"><?= e($page_subtitle) ?></span>
  </div>
  <a href="<?= APP_URL ?>/admin/health.php" class="btn btn-ops"><i class="ti ti-heartbeat me-1"></i>System Health</a>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="panel">
      <div class="panel-header"><span><i class="ti ti-database-export me-1"></i>Download Backup</span></div>
      <div class="panel-body has-padding">
        <p class="small text-muted mb-3">
          Streams a complete SQL dump of the <strong><?= e(DB_NAME) ?></strong> database — every table's structure
          (with <code>DROP TABLE IF EXISTS</code> for clean restores) and all rows as batched INSERTs. Generated in
          pure PHP, so it works even where the <code>mysqldump</code> binary is unavailable.
        </p>
        <div class="d-flex align-items-center gap-2">
          <a href="?action=download" class="btn btn-ops"><i class="ti ti-download me-1"></i>Download SQL Dump</a>
          <span class="text-muted small"><?= count($pdo->query('SHOW TABLES')->fetchAll()) ?> tables</span>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="panel">
      <div class="panel-header"><span><i class="ti ti-database-import me-1"></i>Restore from Dump</span></div>
      <div class="panel-body has-padding">
        <div class="alert alert-danger py-2 small mb-3">
          <i class="ti ti-alert-triangle me-1"></i><strong>Destructive.</strong> Restoring executes the uploaded
          dump against the live database — tables in the dump are dropped and recreated. Current data will be replaced.
        </div>
        <form method="POST" enctype="multipart/form-data" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="restore">
          <div class="mb-3">
            <label class="form-label small">SQL dump file (.sql, max 25 MB)</label>
            <input type="file" name="sql_file" class="form-control form-control-sm admin-form-control" accept=".sql" required>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="restoreConfirm" required>
            <label class="form-check-label small" for="restoreConfirm">
              I understand this <strong>replaces all current data</strong> in the database.
            </label>
          </div>
          <button type="submit" class="btn btn-ops btn-ops-reject" data-confirm="Restore this dump now? This overwrites the current database.">
            <i class="ti ti-database-import me-1"></i>Restore Database
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="panel">
  <div class="panel-header"><span><i class="ti ti-info-circle me-1"></i>Notes</span></div>
  <div class="panel-body has-padding">
    <ul class="small text-muted mb-0">
      <li>Every backup download and restore is recorded in the <a href="<?= APP_URL ?>/admin/audit_log.php">audit log</a>.</li>
      <li>The dump includes <code>SET FOREIGN_KEY_CHECKS = 0</code>, so tables may be restored in any order.</li>
      <li>Restoring an older dump only replaces the tables present in that dump; tables added later are left untouched.</li>
      <li>For very large databases the restore may exceed the PHP <code>max_execution_time</code>; prefer the CLI
        (<code>mysql &lt; backup.sql</code>) in that case.</li>
    </ul>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
