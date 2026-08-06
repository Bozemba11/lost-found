<?php
// ============================================================
// tests/Integration/NotificationPrefsTest.php — notification prefs
//
// Exercises the real /pages/notification_settings.php save path over
// HTTP (logged-in session + CSRF) and verifies the guided writes land
// in notification_preferences.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../support/bootstrap.php';

final class NotificationPrefsTest extends WebTestCase
{
    public function testPreferencesAreSavedOverHttp(): void
    {
        $student = new WebClient();
        $this->assertTrue($student->login('student@aru.ac.tz', 'TestPass@123'));

        $page = $student->get('/pages/notification_settings.php');
        $this->assertSame(200, $page['code']);
        $tok = $student->csrf($page['body']);
        $this->assertNotSame('', $tok);

        $r = $student->post('/pages/notification_settings.php', [
            'csrf_token'       => $tok,
            'in_app'           => '1',
            'email'            => '0',
            'whatsapp'         => '0',
            'potential_matches' => '0',
            'claims_updates'   => '1',
        ]);
        // POST saves then issues a 302 back to the settings page carrying a
        // one-shot flash message — follow it (like a browser) to read the flash.
        $this->assertSame(302, $r['code'], 'settings save must redirect (PRG)');
        $landed = $student->get($student->location($r));
        $this->assertSame(200, $landed['code']);
        $this->assertStringContainsStringIgnoringCase('saved', $landed['body']);

        $uid = (int)TestDb::pdo()->query("SELECT id FROM users WHERE email='student@aru.ac.tz'")->fetchColumn();
        $stmt = TestDb::pdo()->prepare(
            'SELECT in_app, email, whatsapp, potential_matches, claims_updates
             FROM notification_preferences WHERE user_id=?'
        );
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        $this->assertSame('1', (string)$row['in_app']);
        $this->assertSame('0', (string)$row['email']);
        $this->assertSame('0', (string)$row['whatsapp']);
        $this->assertSame('0', (string)$row['potential_matches']);
        $this->assertSame('1', (string)$row['claims_updates']);
    }

    public function testSettingsPageRequiresAuthentication(): void
    {
        $anon = new WebClient();
        $r = $anon->get('/pages/notification_settings.php');
        $this->assertSame(302, $r['code'], 'anonymous users must be redirected to login');
        $this->assertStringContainsString('/auth/login.php', $anon->location($r));
    }
}