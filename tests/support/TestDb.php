<?php
// ============================================================
// tests/support/TestDb.php — isolated test database
//
// Builds a throwaway MySQL database (default aru_lost_found_test)
// from database/schema.sql + all migrations, so HTTP/security/load
// tests never touch a live dev database. The schema.sql file's own
// CREATE DATABASE / USE lines are stripped and the target schema is
// selected directly.
// ============================================================

declare(strict_types=1);

final class TestDb
{
    public const DB_NAME = 'aru_lost_found_test';

    private static ?PDO $pdo = null;

    private static function info(): array
    {
        return [
            'host' => (string)env('DB_HOST', 'localhost'),
            'port' => (int)env('DB_PORT', 3306),
            'user' => (string)env('DB_USER', 'root'),
            'pass' => (string)env('DB_PASS', ''),
        ];
    }

    private static function server(): PDO
    {
        $i = self::info();
        return new PDO(
            "mysql:host={$i['host']};port={$i['port']};charset=utf8mb4",
            $i['user'],
            $i['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $i = self::info();
            self::$pdo = new PDO(
                "mysql:host={$i['host']};port={$i['port']};dbname=" . self::DB_NAME . ";charset=utf8mb4",
                $i['user'],
                $i['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        }
        return self::$pdo;
    }

    /** Rebuild the test database from schema.sql + migrations. */
    public static function reset(): void
    {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('pdo_mysql extension missing — cannot run DB-backed tests.');
        }
        $s = self::server();
        $s->exec("DROP DATABASE IF EXISTS `" . self::DB_NAME . "`");
        $s->exec("CREATE DATABASE `" . self::DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        self::$pdo = null;

        $pdo = self::pdo();

        // Rewrite the schema's hardcoded DB name to the test schema, then
        // run it whole. CREATE DATABASE/USE become no-ops against the already
        // selected database and every following DDL/DML targets it.
        $schema = (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        $schema = str_replace('`aru_lost_found`', '`' . self::DB_NAME . '`', $schema);
        $pdo->exec($schema);

        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [] as $file) {
            try {
                $pdo->exec((string)file_get_contents($file));
            } catch (Throwable $e) {
                // schema.sql already carries some migrated columns, so a fresh
                // build trips idempotent ALTERs. Treat duplicate-object errors
                // as expected; anything else is a genuine failure to surface.
                $native = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
                $expected = [1050, 1051, 1060, 1061];
                if (!in_array($native, $expected, true)) {
                    fwrite(STDERR, 'TestDb: unexpected failure in ' . basename($file) . ' — ' . $e->getMessage() . PHP_EOL);
                }
            }
        }
    }

    /** Standard roles every HTTP test can log in as (known passwords). */
    public static function seedAccounts(): void
    {
        $pdo = self::pdo();
        foreach ([
            ['admin',    'admin@aru.ac.tz'],
            ['security', 'security@aru.ac.tz'],
            ['student',  'student@aru.ac.tz'],
        ] as [$role, $email]) {
            $pdo->prepare('INSERT INTO users (full_name, email, password, role) VALUES (?,?,?,?)')
                ->execute([ucfirst($role), $email, password_hash('TestPass@123', PASSWORD_DEFAULT), $role]);
            $pdo->prepare('INSERT INTO notification_preferences (user_id) VALUES (?)')
                ->execute([(int)$pdo->lastInsertId()]);
        }
    }
}