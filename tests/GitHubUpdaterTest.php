<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/GitHubUpdater.php';

use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase
{
    public function testInstallRejectsInvalidReleaseTagBeforeNetworkAccess(): void
    {
        $this->expectException(RuntimeException::class);
        GitHubUpdater::installLatest('../main');
    }
}
