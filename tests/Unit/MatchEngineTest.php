<?php
// ============================================================
// tests/Unit/MatchEngineTest.php — the match worker's scoring
//
// The review called out that the smoke suite "never touches ...
// the match worker's scoring". These tests cover the two pure
// scoring functions the worker relies on: match_keywords() and
// match_score().
// ============================================================

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MatchEngineTest extends TestCase
{
    public function testKeywordsAreLowercased(): void
    {
        $this->assertSame(['phone'], \match_keywords('PHONE'));
    }

    public function testKeywordsDropWordsShorterThanFourCharacters(): void
    {
        $this->assertSame([], \match_keywords('a an the in at to'));
    }

    public function testKeywordsAreDeduplicated(): void
    {
        $this->assertSame(['phone', 'black'], \match_keywords('phone black phone black'));
    }

    public function testKeywordsSplitOnNonAlphanumericSeparators(): void
    {
        $this->assertSame(['black', 'iphone', 'blue', 'case'], \match_keywords('Black iPhone 14 in a blue case'));
    }

    public function testEmptyAndNonWordTextProduceNoKeywords(): void
    {
        $this->assertSame([], \match_keywords(''));
        $this->assertSame([], \match_keywords('!!! ... ###'));
    }

    public function testTitleToTitleMatchCarriesHighestWeight(): void
    {
        // A single shared title keyword scores the threshold (3) alone.
        $this->assertSame(3, \match_score(['phone'], [], ['phone'], []));
    }

    public function testDescriptionToDescriptionMatchCarriesLowestWeight(): void
    {
        $this->assertSame(1, \match_score([], ['cracked'], [], ['cracked']));
    }

    public function testTitleAgainstOtherDescriptionScoresTwo(): void
    {
        $this->assertSame(2, \match_score(['wallet'], [], [], ['wallet']));
    }

    public function testCombinedOverlapAccumulates(): void
    {
        // title∩title (3) + desc∩desc (1) = 4.
        $this->assertSame(
            4,
            \match_score(['phone', 'black'], ['cracked', 'screen'], ['phone', 'apple'], ['screen', 'charger'])
        );
    }

    public function testDisjointReportsScoreZero(): void
    {
        $this->assertSame(0, \match_score(['laptop'], ['keys'], ['backpack'], ['charger']));
    }

    public function testEmptyReportsScoreZero(): void
    {
        $this->assertSame(0, \match_score([], [], [], []));
    }
}
