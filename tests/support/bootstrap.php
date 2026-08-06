<?php
// ============================================================
// tests/support/bootstrap.php — shared bootstrapping for the
// integration, security and load suites.
//
// Loads the support classes and declares an abstract WebTestCase
// that (once per process) builds the isolated test database and
// boots the PHP dev server, skipping the suite cleanly when an
// external server or DB is unavailable (so `phpunit` still works
// on machines without a running MySQL).
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/TestDb.php';
require_once __DIR__ . '/HttpServer.php';
require_once __DIR__ . '/WebClient.php';

use PHPUnit\Framework\TestCase;

abstract class WebTestCase extends TestCase
{
    private static bool $bootAttempted = false;
    private static bool $ready = false;

    private static function boot(): void
    {
        if (self::$bootAttempted) {
            return;
        }
        self::$bootAttempted = true;
        try {
            TestDb::reset();
            TestDb::seedAccounts();
            HttpServer::base();
            register_shutdown_function(static function (): void {
                if (HttpServer::isRunning()) {
                    HttpServer::shutdown();
                }
            });
            self::$ready = true;
        } catch (Throwable $e) {
            fwrite(STDERR, "\n[WebTestCase] environment unavailable: " . $e->getMessage() . "\n");
            self::$ready = false;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        static::boot();
        if (!self::$ready) {
            $this->markTestSkipped('MySQL test DB / HTTP server unavailable; run database first and retry.');
        }
    }
}