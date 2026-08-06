<?php
// ============================================================
// tests/Unit/PaginationTest.php — paginate()
//
// Used by the admin users/claims pages and every listing that
// switches from unbounded fetchAll() to a bounded LIMIT/OFFSET.
// ============================================================

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PaginationTest extends TestCase
{
    public function testEmptyResultSetIsSinglePage(): void
    {
        $this->assertSame(['page' => 1, 'per_page' => 12, 'offset' => 0, 'total_pages' => 1], \paginate(0, 1, 12));
    }

    public function testFirstPageStartsAtOffsetZero(): void
    {
        $pg = \paginate(25, 1, 12);
        $this->assertSame(1, $pg['page']);
        $this->assertSame(0, $pg['offset']);
        $this->assertSame(3, $pg['total_pages']);
    }

    public function testSecondPageAdvancesOffset(): void
    {
        $pg = \paginate(25, 2, 12);
        $this->assertSame(2, $pg['page']);
        $this->assertSame(12, $pg['offset']);
        $this->assertSame(3, $pg['total_pages']);
    }

    public function testOutOfRangePageIsClampedToLast(): void
    {
        $pg = \paginate(25, 99, 12);
        $this->assertSame(3, $pg['page']);
        $this->assertSame(24, $pg['offset']);
    }

    public function testZeroPageIsClampedToFirst(): void
    {
        $this->assertSame(1, \paginate(25, 0, 12)['page']);
    }

    public function testZeroPerPageDefaultsToOne(): void
    {
        $pg = \paginate(25, 1, 0);
        $this->assertSame(1, $pg['per_page']);
        $this->assertSame(25, $pg['total_pages']);
    }

    public function testExactMultipleProducesNoEmptyTrailingPage(): void
    {
        $pg = \paginate(24, 2, 12);
        $this->assertSame(2, $pg['total_pages']);
        $this->assertSame(12, $pg['offset']);
    }
}