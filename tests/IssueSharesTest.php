<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class IssueSharesTest extends TestCase
{
    public function testShareCreationRejectsUnknownDuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        IssueShares::create(1, 1, 'one_week');
    }

    public function testShareLookupRejectsMalformedBearerTokenWithoutDatabaseAccess(): void
    {
        self::assertNull(IssueShares::findActiveByToken('not-a-token'));
    }

    public function testShareExtensionRejectsUnknownDuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        IssueShares::extendForUser(1, 1, 'one_week');
    }
}
