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
        $makeIssue = static function (int $id, string $title, string $date, string $dateLabel): array {
            return [
                'status' => 'unread',
                'cover_url' => null,
                'publication_name' => 'Monthly Review',
                'title' => $title,
                'issue_number' => (string) $id,
                'issue_date' => $date,
                'date_label' => $dateLabel,
                'detail_url' => '/viewer.php?id=' . $id,
            ];
        };
        // Fresh covers keep the "New issue" label deterministic; four fill the
        // card row and the fifth drops to the "Recent issues" story rows.
        $fresh = date('Y-m-d', time() - 86400);
        $issues = [
            $makeIssue(43, 'Cities issue', $fresh, '15 Dec 2026'),
            $makeIssue(44, 'Science issue', $fresh, '14 Dec 2026'),
            $makeIssue(45, 'Art issue', $fresh, '13 Dec 2026'),
            $makeIssue(46, 'Photography issue', $fresh, '12 Dec 2026'),
            $makeIssue(47, 'Archive issue', '2026-11-01', '11/2026'),
        ];

        $output = View::render('home', [
            'issues' => $issues,
            'continueIssues' => [$continueIssue],
            'heroTints' => [['background' => '12, 34, 56', 'ink' => 'light'], null, null, null],
        ], false);

        // The label follows the newest issue's freshness.
        self::assertStringContainsString('New issue', $output);
        // The four newest issues render as compact cards in the new-issue row.
        self::assertStringContainsString('new-issue__grid', $output);
        self::assertSame(4, substr_count($output, 'class="new-issue__card"'));
        foreach ([43, 44, 45, 46] as $id) {
            self::assertStringContainsString('href="/viewer.php?id=' . $id . '"', $output);
        }
        // Only the first card borrows its sampled cover tint.
        self::assertStringContainsString('--hero-bg: rgb(12, 34, 56)', $output);
        self::assertStringContainsString('--hero-ink: #ffffff', $output);
        self::assertSame(1, substr_count($output, 'style="--hero-bg'));
        // Continue reading keeps the in-progress issue.
        self::assertStringContainsString('Continue reading', $output);
        self::assertStringContainsString('href="/viewer.php?id=42"', $output);
        self::assertStringContainsString('12/2026', $output);
        // Issues beyond the row are listed as story rows.
        self::assertStringContainsString('Recent issues', $output);
        self::assertStringContainsString('href="/viewer.php?id=47"', $output);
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
