<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class IssueTest extends TestCase
{
    public function testIssueCreationRequiresAStoredRandomPdfFile(): void
    {
        $this->expectException(IssueException::class);

        Issues::create([
            'publication_id' => 1,
            'issue_number' => '1',
            'issue_date' => '2026-12-27',
            'is_special' => false,
            'title' => 'Test issue',
        ], 'not-a-stored-pdf.pdf', null);
    }

    public function testMonthlyIssueDateUsesOnlyTheMonthAndYear(): void
    {
        self::assertSame('2026-03-01', Issues::normaliseDate('2026-03', 'monthly'));
    }

    public function testNonMonthlyIssueDateKeepsItsSpecificDay(): void
    {
        self::assertSame('2026-03-17', Issues::normaliseDate('2026-03-17', 'weekly'));
    }

    public function testMonthlyIssueDateRejectsSpecificDays(): void
    {
        $this->expectException(IssueException::class);
        Issues::normaliseDate('2026-03-17', 'monthly');
    }

    public function testDefaultTitleCombinesPublicationNameAndMonthForMonthlyIssues(): void
    {
        self::assertSame('Monthly Review - 12/2026', Issues::defaultTitle('Monthly Review', '2026-12-01', 'monthly'));
    }

    public function testDefaultTitleUsesTheFullDateForIrregularIssues(): void
    {
        self::assertSame('Weekly Mag - 17 Mar 2026', Issues::defaultTitle('Weekly Mag', '2026-03-17', 'weekly'));
    }
}
