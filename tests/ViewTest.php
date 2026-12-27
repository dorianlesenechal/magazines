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
        $newestIssue = [
            'status' => 'unread',
            'cover_url' => null,
            'publication_name' => 'Monthly Review',
            'title' => 'Cities issue',
            'issue_number' => '43',
            // Fresh cover keeps the "New issue" hero label deterministic.
            'issue_date' => date('Y-m-d', time() - 86400),
            'date_label' => '15 Dec 2026',
            'detail_url' => '/viewer.php?id=43',
        ];
        $olderIssue = [
            'status' => 'unread',
            'cover_url' => null,
            'publication_name' => 'Monthly Review',
            'title' => 'Archive issue',
            'issue_number' => '44',
            'issue_date' => '2026-11-01',
            'date_label' => '11/2026',
            'detail_url' => '/viewer.php?id=44',
        ];

        $output = View::render('home', [
            'issues' => [$newestIssue, $olderIssue],
            'continueIssues' => [$continueIssue],
        ], false);

        // The hero card features the newest issue.
        self::assertStringContainsString('New issue', $output);
        self::assertStringContainsString('href="/viewer.php?id=43"', $output);
        // Continue reading keeps the in-progress issue.
        self::assertStringContainsString('Continue reading', $output);
        self::assertStringContainsString('href="/viewer.php?id=42"', $output);
        self::assertStringContainsString('12/2026', $output);
        // Remaining issues are listed as story rows.
        self::assertStringContainsString('Recent issues', $output);
        self::assertStringContainsString('href="/viewer.php?id=44"', $output);
        self::assertStringNotContainsString('Top picks', $output);
        self::assertStringNotContainsString('Want to read', $output);
    }

    public function testLibraryPublicationNameLinksToPublicationDetails(): void
    {
        $output = View::render('library', [
            'issues' => [[
                'detail_url' => '/viewer.php?id=12',
                'publication_url' => '/publication?id=7',
                'publication_name' => 'Monthly Review',
                'publication_id' => 7,
                'cover_url' => null,
                'title' => 'Winter issue',
                'issue_number' => '42',
                'date_label' => '12/2026',
                'status' => 'unread',
                'status_label' => 'Unread',
            ]],
            'publications' => [],
            'statuses' => [],
            'view' => 'grid',
            'filters' => [
                'publication' => null,
                'status' => '',
                'subscriber' => null,
                'out_of_print' => null,
            ],
        ], false);

        self::assertStringContainsString('href="/publication?id=7"', $output);
        self::assertStringContainsString('Monthly Review', $output);
    }

    public function testPublicationPageShowsMetadataAndItsAvailableIssues(): void
    {
        $output = View::render('publication', [
            'publication' => [
                'name' => 'Monthly Review',
                'description' => 'A monthly publication.',
                'periodicity' => 'monthly',
                'is_subscriber' => 1,
                'is_out_of_print' => 0,
                'website' => null,
            ],
            'logo' => null,
            'issues' => [[
                'detail_url' => '/viewer.php?id=12',
                'cover_url' => null,
                'title' => 'Winter issue',
                'issue_number' => '42',
                'date_label' => '12/2026',
                'status' => 'unread',
                'status_label' => 'Unread',
            ]],
        ], false);

        self::assertStringContainsString('A monthly publication.', $output);
        self::assertStringContainsString('Subscriber', $output);
        self::assertStringContainsString('Available issues', $output);
        self::assertStringContainsString('href="/viewer.php?id=12"', $output);
        self::assertStringContainsString('Winter issue', $output);
    }
}
