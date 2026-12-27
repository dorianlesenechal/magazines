<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testViewDirectoryTemplatesAreResolved(): void
    {
        $output = View::render('home', ['issues' => []], false);

        self::assertStringContainsString('No issues yet.', $output);
        self::assertStringContainsString('Browse library', $output);
    }

    public function testHomeSeparatesActiveReadingFromNewIssues(): void
    {
        $continueIssue = [
            'status' => 'in_progress',
            'cover_url' => null,
            'publication_name' => 'Monthly Review',
            'title' => 'The long read',
            'issue_number' => '42',
            'issue_date' => '2026-12-01',
            'date_label' => '12/2026',
            'detail_url' => '/viewer.php?id=42',
        ];
        $unreadIssue = [
            'status' => 'unread',
            'cover_url' => null,
            'publication_name' => 'Monthly Review',
            'title' => 'New issue',
            'issue_number' => '43',
            'issue_date' => '2026-12-15',
            'date_label' => '15 Dec 2026',
            'detail_url' => '/viewer.php?id=43',
        ];

        $output = View::render('home', [
            'issues' => [$unreadIssue],
            'continueIssues' => [$continueIssue],
        ], false);

        self::assertStringContainsString('Continue reading', $output);
        self::assertStringContainsString('Top picks', $output);
        self::assertStringContainsString('Want to read', $output);
        self::assertStringContainsString('href="/viewer.php?id=42"', $output);
        self::assertStringContainsString('12/2026', $output);
    }
}
