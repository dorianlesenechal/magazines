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
}
