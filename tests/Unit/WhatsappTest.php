<?php
// ============================================================
// tests/Unit/WhatsappTest.php — wa_format_phone()
//
// Normalisation used before building CallMeBot URLs: local
// numbers starting with 0 become +255 (Tanzania), international
// numbers are left intact, non-digit separators are stripped.
// ============================================================

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class WhatsappTest extends TestCase
{
    public function testEmptyStringStaysEmpty(): void
    {
        $this->assertSame('', \wa_format_phone(''));
    }

    public function testLocalNumberGetsTanzaniaPrefix(): void
    {
        $this->assertSame('+255712345678', \wa_format_phone('0712345678'));
    }

    public function testInternationalNumberIsLeftIntact(): void
    {
        $this->assertSame('+255712345678', \wa_format_phone('+255712345678'));
    }

    public function testSeparatorsAndSpacesAreStripped(): void
    {
        $this->assertSame('+255712345678', \wa_format_phone('0712 345 678'));
        $this->assertSame('+255712345678', \wa_format_phone('0712-345-678'));
    }

    public function testBareDigitsAreAccepted(): void
    {
        $this->assertSame('+712345678', \wa_format_phone('712345678'));
    }

    public function testWhitespaceIsTrimmed(): void
    {
        $this->assertSame('+255712345678', \wa_format_phone('  0712345678  '));
    }
}
