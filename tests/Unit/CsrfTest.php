<?php
// ============================================================
// tests/Unit/CsrfTest.php — csrf_token / csrf_field / verify_csrf
//
// Session-based CSRF token issuance and verification. The review
// explicitly called out that the old suite never touched CSRF.
// ============================================================

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST    = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_POST    = [];
    }

    public function testTokenIsGeneratedAndStableWithinSession(): void
    {
        $first  = \csrf_token();
        $second = \csrf_token();
        $this->assertNotEmpty($first);
        $this->assertSame($first, $second);
    }

    public function testTokenIsLongAndRandom(): void
    {
        $token = \csrf_token();
        $this->assertGreaterThanOrEqual(64, strlen($token));

        $_SESSION = [];
        $again = \csrf_token();
        $this->assertNotSame($token, $again);
    }

    public function testFieldRendersHiddenInputWithToken(): void
    {
        $token = \csrf_token();
        $field = \csrf_field();
        $this->assertStringContainsString('name="csrf_token"', $field);
        $this->assertStringContainsString('value="' . $token . '"', $field);
    }

    public function testVerifyAcceptsMatchingToken(): void
    {
        $_POST['csrf_token'] = \csrf_token();
        $this->assertTrue(\verify_csrf());
    }

    public function testVerifyRejectsMissingToken(): void
    {
        \csrf_token();
        $this->assertFalse(\verify_csrf());
    }

    public function testVerifyRejectsWrongToken(): void
    {
        \csrf_token();
        $_POST['csrf_token'] = 'deadbeef';
        $this->assertFalse(\verify_csrf());
    }

    public function testVerifyRejectsNonStringToken(): void
    {
        $token = \csrf_token();
        $_POST['csrf_token'] = [$token];
        $this->assertFalse(\verify_csrf());
    }
}