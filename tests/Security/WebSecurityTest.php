<?php
// ============================================================
// tests/Security/WebSecurityTest.php — security probe payloads
//
// Sends hostile input to the live app and asserts the defences:
// SQL injection probes must never leak data or raise SQL errors,
// stored + reflected XSS must be escaped, a POST without a CSRF
// token must be inert, deactivated accounts cannot sign in, and
// repeated failed logins trip the brute-force limiter.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../support/bootstrap.php';

final class WebSecurityTest extends WebTestCase
{
    private static function seedItem(string $title, string $description, int $userId = 0): int
    {
        $pdo = TestDb::pdo();
        $cat = (int)$pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
        $loc = (int)$pdo->query('SELECT id FROM locations  ORDER BY id LIMIT 1')->fetchColumn();
        if ($userId === 0) {
            $userId = (int)$pdo->query("SELECT id FROM users WHERE email='student@aru.ac.tz'")->fetchColumn();
        }
        $pdo->prepare(
            'INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,status)
             VALUES (?,?,?,?,?,?,?, \'open\')'
        )->execute([$userId, 'found', $cat, $loc, $title, $description, date('Y-m-d')]);
        return (int)$pdo->lastInsertId();
    }

    // ── SQL injection ────────────────────────────────────────
    public function testSqlInjectionProbesDoNotErrorOrLeakData(): void
    {
        $before = (int)TestDb::pdo()->query('SELECT COUNT(*) FROM items')->fetchColumn();
        $c      = new WebClient();

        $payloads = [
            "' OR '1'='1",
            "' UNION SELECT id,title,description FROM items -- ",
            "1'; DROP TABLE items; --",
            '" OR ""="',
        ];

        foreach ($payloads as $payload) {
            $r = $c->get('/pages/browse.php?q=' . urlencode($payload));
            $this->assertSame(200, $r['code'], "probe [$payload] must render normally");
            foreach (['SQLSTATE', 'PDOException', 'Fatal error', 'Warning:', 'syntax error'] as $marker) {
                $this->assertStringNotContainsString($marker, $r['body'], "probe [$payload] leaked [$marker]");
            }
        }

        $after = (int)TestDb::pdo()->query('SELECT COUNT(*) FROM items')->fetchColumn();
        $this->assertSame($before, $after, 'DROP/UNION probes must not have mutated the table');
    }

    // ── XSS ─────────────────────────────────────────────────
    public function testStoredXssInItemTitleIsEscapedOnDetailPage(): void
    {
        $payload = '<script>alert(1)</script>';
        $id      = self::seedItem($payload . 'Wallet', 'harmless description');

        $c = new WebClient();
        $r = $c->get('/pages/item_detail.php?id=' . $id);
        $this->assertSame(200, $r['code']);
        $this->assertStringContainsString('&lt;script&gt;', $r['body']);
        $this->assertStringNotContainsString($payload, $r['body'], 'script tag must be escaped, never emitted raw');
    }

    public function testReflectedXssInSearchIsEscaped(): void
    {
        $c = new WebClient();
        $payload = '<script>alert("x")</script>';
        $r = $c->get('/pages/browse.php?q=' . urlencode($payload));
        $this->assertSame(200, $r['code']);
        $this->assertStringContainsString('&lt;script&gt;', $r['body']);
        $this->assertStringNotContainsString('<script>alert("x")</script>', $r['body']);
    }

    // ── CSRF ────────────────────────────────────────────────
    public function testPostWithoutCsrfTokenIsInert(): void
    {
        $claimant = (int)TestDb::pdo()->query("SELECT id FROM users WHERE email='student@aru.ac.tz'")->fetchColumn();
        $id       = self::seedItem('CSRF Target Item', 'waiting');
        $pdo      = TestDb::pdo();
        $pdo->prepare(
            "INSERT INTO claims (item_id, claimant_id, proof_description, status) VALUES (?,?,?, 'pending')"
        )->execute([$id, $claimant, 'proof']);

        $admin = new WebClient();
        $this->assertTrue($admin->login('admin@aru.ac.tz', 'TestPass@123'));

        $r = $admin->post('/admin/dashboard.php', ['action' => 'approve', 'claim_id' => '1']);
        $this->assertSame(200, $r['code'], 'a tokenless POST must be dropped, not acted on');

        $claim = $pdo->prepare('SELECT status FROM claims WHERE item_id=?');
        $claim->execute([$id]);
        $this->assertSame('pending', $claim->fetchColumn(), 'claim must stay pending without a valid token');

        $item = $pdo->prepare('SELECT status FROM items WHERE id=?');
        $item->execute([$id]);
        $this->assertSame('open', $item->fetchColumn(), 'item must stay open');
    }

    // ── is_active enforcement ───────────────────────────────
    public function testDeactivatedAccountCannotSignIn(): void
    {
        $pdo = TestDb::pdo();
        $pdo->prepare("INSERT INTO users (full_name,email,password,role,is_active) VALUES (?,?,?,?,0)")
            ->execute(['Disabled User', 'disabled@aru.ac.tz', password_hash('TestPass@123', PASSWORD_DEFAULT), 'student']);

        $c  = new WebClient();
        $page = $c->get('/auth/login.php');
        $tok  = $c->csrf($page['body']);

        $r = $c->post('/auth/login.php', [
            'csrf_token' => $tok,
            'email'      => 'disabled@aru.ac.tz',
            'password'   => 'TestPass@123',
            'redirect'   => '',
        ]);
        $this->assertNotSame(302, $r['code'], 'inactive account must not get a session');
        $this->assertStringContainsString('Incorrect email or password', $r['body']);

        $dash = $c->get('/pages/dashboard.php');
        $this->assertSame(302, $dash['code'], 'inactive account must stay logged out');
    }

    // ── brute-force rate limiting ───────────────────────────
    public function testRepeatedFailedLoginsTriggerTheRateLimiter(): void
    {
        $pdo = TestDb::pdo();
        $pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
            ->execute(['Victim User', 'victim@aru.ac.tz', password_hash('TestPass@123', PASSWORD_DEFAULT), 'student']);

        $c = new WebClient();

        for ($i = 0; $i < 5; $i++) {
            $page = $c->get('/auth/login.php');
            $tok  = $c->csrf($page['body']);
            $r = $c->post('/auth/login.php', [
                'csrf_token' => $tok,
                'email'      => 'victim@aru.ac.tz',
                'password'   => 'WrongPass' . $i,
                'redirect'   => '',
            ]);
            $this->assertNotSame(302, $r['code'], "attempt $i should fail");
        }

        // The 6th attempt — even with the CORRECT password — must be blocked.
        $page = $c->get('/auth/login.php');
        $tok  = $c->csrf($page['body']);
        $r = $c->post('/auth/login.php', [
            'csrf_token' => $tok,
            'email'      => 'victim@aru.ac.tz',
            'password'   => 'TestPass@123',
            'redirect'   => '',
        ]);
        $this->assertStringContainsString('Too many failed attempts', $r['body']);
        $this->assertNotSame(302, $r['code']);

        $dash = $c->get('/pages/dashboard.php');
        $this->assertSame(302, $dash['code'], 'rate-limited account must not be authenticated');
    }
}