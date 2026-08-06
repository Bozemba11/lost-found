<?php
// ============================================================
// tests/Integration/ClaimApprovalTest.php — the approval transaction
//
// Drives the real admin/dashboard.php POST approve handler over HTTP
// (session + CSRF) and asserts the atomic outcome: claim approved
// with a reference code, item moved to 'claimed', audit trail row.
// Also asserts the guard rails: no double-approval, and a reviewer
// who is a party to the claim is blocked server-side.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../support/bootstrap.php';

final class ClaimApprovalTest extends WebTestCase
{
    /** @return array{claim:int, item:int, claimant:int} */
    private function seedPendingClaim(int $claimantId, int $finderId): array
    {
        $pdo = TestDb::pdo();
        $cat = (int)$pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
        $loc = (int)$pdo->query('SELECT id FROM locations  ORDER BY id LIMIT 1')->fetchColumn();

        $pdo->prepare(
            "INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,
                                ownership_verification,verification_questions,is_high_value,status)
             VALUES (?,?,?,?,?,?,?,?,?,0,'open')"
        )->execute([
            $finderId, 'found', $cat, $loc, 'Integration Test Wallet',
            'A brown leather wallet found on a bench', date('Y-m-d'),
            'Scratched emblem on the front',
            '[{"q":"What is inside the wallet?","a":"student card and bus pass"}]',
        ]);
        $item = (int)$pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO claims (item_id,claimant_id,proof_description,verification_answers,confidence_score,status,decision_due_at)
             VALUES (?,?,?,?,?, 'pending', DATE_ADD(NOW(), INTERVAL 7 DAY))"
        )->execute([$item, $claimantId, 'My wallet with my student card inside', '["student card and bus pass"]', 88]);

        return ['claim' => (int)$pdo->lastInsertId(), 'item' => $item, 'claimant' => $claimantId];
    }

    private function createUser(string $email): int
    {
        $pdo = TestDb::pdo();
        $pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
            ->execute([$email, $email, password_hash('TestPass@123', PASSWORD_DEFAULT), 'student']);
        return (int)$pdo->lastInsertId();
    }

    public function testAdminApprovesClaimOverHttpAndEverythingIsWrittenAtomically(): void
    {
        $finder   = $this->createUser('finder_' . bin2hex(random_bytes(3)) . '@aru.ac.tz');
        $claimant = $this->createUser('claimant_' . bin2hex(random_bytes(3)) . '@aru.ac.tz');
        $ids      = $this->seedPendingClaim($claimant, $finder);
        $admin    = new WebClient();
        $this->assertTrue($admin->login('admin@aru.ac.tz', 'TestPass@123'));

        $dash = $admin->get('/admin/dashboard.php');
        $this->assertSame(200, $dash['code']);
        $tok = $admin->csrf($dash['body']);
        $this->assertNotSame('', $tok);

        $r = $admin->post('/admin/dashboard.php', ['csrf_token' => $tok, 'action' => 'approve', 'claim_id' => $ids['claim']]);
        $this->assertSame(302, $r['code']);

        $pdo  = TestDb::pdo();
        $stmt = $pdo->prepare('SELECT * FROM claims WHERE id=?');
        $stmt->execute([$ids['claim']]);
        $claim = $stmt->fetch();
        $this->assertSame('approved', $claim['status']);
        $this->assertNotEmpty($claim['reference_code']);

        $item = $pdo->prepare('SELECT status FROM items WHERE id=?');
        $item->execute([$ids['item']]);
        $this->assertSame('claimed', $item->fetchColumn());

        $audit = $pdo->prepare("SELECT COUNT(*) FROM audit_log WHERE entity_type='claim' AND entity_id=? AND action='approve'");
        $audit->execute([$ids['claim']]);
        $this->assertSame(1, (int)$audit->fetchColumn(), 'approval must be written to the audit log');
    }

    public function testClaimCannotBeApprovedTwice(): void
    {
        $finder   = $this->createUser('finder_' . bin2hex(random_bytes(3)) . '@aru.ac.tz');
        $claimant = $this->createUser('claimant_' . bin2hex(random_bytes(3)) . '@aru.ac.tz');
        $ids      = $this->seedPendingClaim($claimant, $finder);
        $admin    = new WebClient();
        $this->assertTrue($admin->login('admin@aru.ac.tz', 'TestPass@123'));

        // Fetch the token once while the claim is still pending (the dashboard
        // only renders a form while there is something to review) and reuse it —
        // the CSRF token is session-scoped and stays valid until logout.
        $tok = $admin->csrf($admin->get('/admin/dashboard.php')['body']);
        $this->assertNotSame('', $tok);
        $admin->post('/admin/dashboard.php', ['csrf_token' => $tok, 'action' => 'approve', 'claim_id' => $ids['claim']]);

        $again = $admin->post('/admin/dashboard.php', ['csrf_token' => $tok, 'action' => 'approve', 'claim_id' => $ids['claim']]);
        $this->assertSame(302, $again['code']);

        $pdo  = TestDb::pdo();
        $stmt = $pdo->prepare('SELECT status, reference_code FROM claims WHERE id=?');
        $stmt->execute([$ids['claim']]);
        $claim = $stmt->fetch();
        $this->assertSame('approved', $claim['status']);
        $this->assertNotEmpty($claim['reference_code']);

        $item = $pdo->prepare('SELECT status FROM items WHERE id=?');
        $item->execute([$ids['item']]);
        $this->assertSame('claimed', $item->fetchColumn(), 'item state must not be disturbed by the second attempt');
    }

    public function testReviewerWhoIsTheClaimantIsBlockedServerSide(): void
    {
        $adminRow = TestDb::pdo()->query("SELECT id FROM users WHERE email='admin@aru.ac.tz'")->fetch();
        $finder   = $this->createUser('finder_' . bin2hex(random_bytes(3)) . '@aru.ac.tz');
        $ids      = $this->seedPendingClaim((int)$adminRow['id'], $finder); // admin is the claimant

        $admin = new WebClient();
        $this->assertTrue($admin->login('admin@aru.ac.tz', 'TestPass@123'));
        $tok = $admin->csrf($admin->get('/admin/dashboard.php')['body']);

        $r = $admin->post('/admin/dashboard.php', ['csrf_token' => $tok, 'action' => 'approve', 'claim_id' => $ids['claim']]);
        $this->assertSame(302, $r['code']);

        $pdo = TestDb::pdo();
        $claim = $pdo->prepare('SELECT status FROM claims WHERE id=?');
        $claim->execute([$ids['claim']]);
        $this->assertSame('pending', $claim->fetchColumn(), 'self-approval must leave the claim pending');

        $item = $pdo->prepare('SELECT status FROM items WHERE id=?');
        $item->execute([$ids['item']]);
        $this->assertSame('open', $item->fetchColumn(), 'self-approval must leave the item open');
    }
}