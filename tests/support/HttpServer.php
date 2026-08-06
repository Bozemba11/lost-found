<?php
// ============================================================
// tests/support/HttpServer.php — boots a PHP built-in server
//
// Starts `php -S 127.0.0.1:<free port> -t <root> router.php` as a
// child process pointed at the isolated TestDb database, and points
// APP_URL at the ephemeral port so header() redirects (which use
// APP_URL) stay on the same origin the client talks to.
// ============================================================

declare(strict_types=1);

final class HttpServer
{
    private static ?string $base = null;
    private static $proc = null;
    private static string $log = '';

    public static function base(): string
    {
        if (self::$base === null) {
            self::start();
        }
        return self::$base;
    }

    public static function isRunning(): bool
    {
        return self::$base !== null;
    }

    private static function start(): void
    {
        $port = self::freePort();
        $root = dirname(__DIR__, 2);
        self::$log = sys_get_temp_dir() . '/lfu_test_server_' . $port . '.log';

        $base = "http://127.0.0.1:$port";
        $env  = [];
        foreach (getenv() as $key => $val) {
            if (is_string($val)) {
                $env[$key] = $val;
            }
        }
        $env['APP_URL'] = $base;
        $env['DB_NAME'] = TestDb::DB_NAME;

        $cmd = [PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=1', '-S', "127.0.0.1:$port", '-t', $root, $root . DIRECTORY_SEPARATOR . 'router.php'];
        $desc = [0 => ['file', 'NUL', 'r'], 1 => ['file', self::$log, 'a'], 2 => ['file', self::$log, 'a']];

        self::$proc = proc_open($cmd, $desc, $pipes, $root, $env);

        $deadline = microtime(true) + 15.0;
        do {
            usleep(150000);
            $ctx = stream_context_create(['http' => ['timeout' => 2, 'follow_location' => 0]]);
            $res = @file_get_contents($base . '/index.php', false, $ctx);
            if ($res !== false) {
                self::$base = $base;
                return;
            }
        } while (microtime(true) < $deadline);

        $contents = file_exists(self::$log) ? (string)file_get_contents(self::$log) : '(no server log)';
        self::shutdown();
        throw new RuntimeException("Test HTTP server failed to start on :$port\n$contents");
    }

    public static function shutdown(): void
    {
        if (is_resource(self::$proc)) {
            proc_terminate(self::$proc);
            proc_close(self::$proc);
            self::$proc = null;
        }
        self::$base = null;
    }

    private static function freePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $name = (string)stream_socket_get_name($sock, false);
        fclose($sock);
        return (int)substr((string)strrchr($name, ':'), 1);
    }
}