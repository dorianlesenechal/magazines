<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testViewDirectoryTemplatesAreResolved(): void
    {
        $output = View::render('home', ['issues' => []], false);

        self::assertStringContainsString('No issues yet.', $output);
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
        // Fresh covers keep the "New issues" label deterministic; ten fill the
        // card carousel and the eleventh drops to the "Recent issues" rows.
        $fresh = date('Y-m-d', time() - 86400);
        $issues = [
            $makeIssue(43, 'Cities issue', $fresh, '15 Dec 2026'),
            $makeIssue(44, 'Science issue', $fresh, '14 Dec 2026'),
            $makeIssue(45, 'Art issue', $fresh, '13 Dec 2026'),
            $makeIssue(46, 'Photography issue', $fresh, '12 Dec 2026'),
            $makeIssue(47, 'Design issue', $fresh, '11 Dec 2026'),
            $makeIssue(48, 'Travel issue', $fresh, '10 Dec 2026'),
            $makeIssue(49, 'Food issue', $fresh, '9 Dec 2026'),
            $makeIssue(50, 'Music issue', $fresh, '8 Dec 2026'),
            $makeIssue(51, 'Film issue', $fresh, '7 Dec 2026'),
            $makeIssue(52, 'Tech issue', $fresh, '6 Dec 2026'),
            $makeIssue(53, 'Archive issue', '2026-11-01', '11/2026'),
        ];

        // One carousel card carries a cover so the inline cover-url custom
        // property is exercised; the rest fall back to placeholders.
        $issues[0]['cover_url'] = '/cover.php?issue=43';

        $output = View::render('home', [
            'issues' => $issues,
            'continueIssues' => [$continueIssue],
        ], false);

        // The label follows the newest issue's freshness and pluralises with
        // the number of issues in the row.
        self::assertStringContainsString('New issues', $output);
        // The ten newest issues render as compact cards in the carousel;
        // the Continue reading card below uses the same card style.
        self::assertStringContainsString('new-issue__grid', $output);
        self::assertSame(11, substr_count($output, 'class="new-issue__card"'));
        foreach ([43, 44, 45, 46, 53] as $id) {
            self::assertStringContainsString('href="/viewer.php?id=' . $id . '"', $output);
        }
        // Only the card with a cover gets the inline cover-url style.
        self::assertStringContainsString('--cover-url: url(/cover.php?issue=43)', $output);
        self::assertSame(1, substr_count($output, '--cover-url: url('));
        // Continue reading keeps the in-progress issue, in the same
        // carousel style as the new issues (its own head and track).
        self::assertStringContainsString('Continue reading', $output);
        self::assertSame(2, substr_count($output, 'data-carousel-track'));
        self::assertStringContainsString('href="/viewer.php?id=42"', $output);
        self::assertStringContainsString('12/2026', $output);
        // Issues beyond the carousel are listed as story rows.
        self::assertStringContainsString('Recent issues', $output);
        self::assertStringNotContainsString('Top picks', $output);
        self::assertStringNotContainsString('Want to read', $output);
    }

    public function testLibraryPublicationNameIsPlainText(): void
    {
        $output = View::render('library', [
            'issues' => [[
                'detail_url' => '/viewer.php?id=12',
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

        // The publication name is plain text on the card: the link to the
        // publication lives on the issue detail view, not here.
        self::assertStringContainsString(
            '<span class="library-book__publication">Monthly Review</span>',
            $output
        );
        self::assertStringNotContainsString('/publication?id=7', $output);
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
                'publication_name' => 'Monthly Review',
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
        // Issue cards show the cover, publication name and date — the same
        // three facts as every other issue card — not the issue title.
        self::assertStringContainsString('<span class="library-book__publication">Monthly Review</span>', $output);
        self::assertStringContainsString('12/2026', $output);
        self::assertStringNotContainsString('Winter issue', $output);
    }
}
