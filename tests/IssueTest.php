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

    public function testMonthlyUploadDateAcceptsMonthAndYearText(): void
    {
        // The review form's text field submits MM/YYYY (monthly) or
        // DD/MM/YYYY (day-level); both must reach normaliseDate intact.
        self::assertSame('2026-12-01', Issues::toIsoDate('12/2026'));
        self::assertSame('2026-09-01', Issues::toIsoDate('9/2026'));
        self::assertSame('2026-12-01', Issues::normaliseDate('12/2026', 'monthly'));
        self::assertSame('2026-12-17', Issues::normaliseDate('17/12/2026', 'weekly'));
    }

    public function testToIsoDateRejectsAmbiguousOrMalformedInput(): void
    {
        self::assertNull(Issues::toIsoDate(''));
        self::assertNull(Issues::toIsoDate('2026-13'));
        self::assertNull(Issues::toIsoDate('13/2026'));
        self::assertNull(Issues::toIsoDate('12/2026/2026'));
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

    public function testDefaultTitleUsesDayLevelDatesForWeeklyIssues(): void
    {
        self::assertSame('Weekly Mag - 17/03/2026', Issues::defaultTitle('Weekly Mag', '2026-03-17', 'weekly'));
    }

    public function testDateLabelMatchesPeriodicityGranularity(): void
    {
        self::assertSame('17/03/2026', Issues::dateLabel('2026-03-17', 'daily'));
        self::assertSame('17/03/2026', Issues::dateLabel('2026-03-17', 'weekly'));
        self::assertSame('03/2026', Issues::dateLabel('2026-03-01', 'monthly'));
        self::assertSame('03/2026', Issues::dateLabel('2026-03-01', 'quarterly'));
        self::assertSame('2026', Issues::dateLabel('2026-03-17', 'yearly'));
        self::assertSame('17/03/2026', Issues::dateLabel('2026-03-17', 'irregular'));
    }
}
