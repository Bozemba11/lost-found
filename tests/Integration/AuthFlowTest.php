<?php
// ============================================================
// tests/Integration/AuthFlowTest.php — HTTP auth flows
//
// The review's core complaint: the old suite "never touches HTTP,
// CSRF, sessions, [or] the actual page code". These tests drive the
// real auth/register.php and auth/login.php over HTTP with a browser
// cookie jar and extracted CSRF tokens, asserting on redirects,
// rendered errors, and resulting DB state.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../support/bootstrap.php';

final class AuthFlowTest extends WebTestCase
{
    private function uniqueEmail(string $tag = 'user'): string
    {
        return substr(md5(uniqid((string)mt_rand(), true)), 0, 10) . "_$tag@aru.ac.tz";
    }

    public function testRegistrationCreatesAccountLogsInAndReachesDashboard(): void
    {
        $email = $this->uniqueEmail();
        $c     = new WebClient();

        $page = $c->get('/auth/register.php');
        $tok  = $c->csrf($page['body']);
        $this->assertNotSame('', $tok, 'register form should expose a CSRF token');

        $r = $c->post('/auth/register.php', [
            'csrf_token'       => $tok,
            'full_name'        => 'Integration Student',
            'email'            => $email,
            'student_id'       => 'BSc-2023-0000',
            'password'         => 'TestPass@123',
            'password_confirm' => 'TestPass@123',
        ]);

        $this->assertSame(302, $r['code']);
        $this->assertStringContainsString('/pages/dashboard.php', $c->location($r));

        $pdo = TestDb::pdo();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email=?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        $this->assertNotFalse($user, 'user should be persisted');
        $this->assertSame('student', $user['role']);
        $this->assertNotSame('TestPass@123', $user['password'], 'password must be hashed');

        $pref = $pdo->prepare('SELECT COUNT(*) FROM notification_preferences WHERE user_id=?');
        $pref->execute([(int)$user['id']]);
        $this->assertSame(1, (int)$pref->fetchColumn(), 'default preference row is created');

        $dashboard = $c->get('/pages/dashboard.php');
        $this->assertSame(200, $dashboard['code'], 'registration should leave a valid session');
    }

    public function testRegistrationRejectsNonOfficialEmail(): void
    {
        $c  = new WebClient();
        $page = $c->get('/auth/register.php');
        $tok  = $c->csrf($page['body']);

        $r = $c->post('/auth/register.php', [
            'csrf_token'       => $tok,
            'full_name'        => 'Outsider',
            'email'            => 'example@gmail.com',
            'password'         => 'TestPass@123',
            'password_confirm' => 'TestPass@123',
        ]);

        $this->assertSame(200, $r['code'], 'invalid registration should re-render the form');
        $this->assertStringContainsStringIgnoringCase('official @aru.ac.tz', $r['body']);

        $pdo = TestDb::pdo();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email=?');
        $stmt->execute(['example@gmail.com']);
        $this->assertSame(0, (int)$stmt->fetchColumn(), 'non-ARU email must not be stored');
    }

    public function testLoginWithWrongPasswordFailsAndLeavesUserUnauthenticated(): void
    {
        $c = new WebClient();
        $page = $c->get('/auth/login.php');
        $tok  = $c->csrf($page['body']);

        $r = $c->post('/auth/login.php', [
            'csrf_token' => $tok,
            'email'      => 'student@aru.ac.tz',
            'password'   => 'WrongPass!',
            'redirect'   => '',
        ]);
        $this->assertNotSame(302, $r['code'], 'failed login must not redirect away');
        $this->assertStringContainsString('Incorrect email or password', $r['body']);

        $dash = $c->get('/pages/dashboard.php');
        $this->assertSame(302, $dash['code'], 'unauthenticated user must be bounced from the dashboard');
        $this->assertStringContainsString('/auth/login.php', $c->location($dash));
    }

    public function testStudentLoginReachesStudentDashboard(): void
    {
        $c = new WebClient();
        $this->assertTrue($c->login('student@aru.ac.tz', 'TestPass@123'));
        $this->assertSame(200, $c->get('/pages/dashboard.php')['code']);
    }

    public function testAdminLoginReachesAdminDashboard(): void
    {
        $c = new WebClient();
        $this->assertTrue($c->login('admin@aru.ac.tz', 'TestPass@123'));
        $this->assertSame(200, $c->get('/admin/dashboard.php')['code']);
    }
}