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

    public function testCurlProtocolOptionsAvoidDeprecatedConstantsWhenAvailable(): void
    {
        if (!extension_loaded('curl')) {
            $this->markTestSkipped('The PHP cURL extension is not installed.');
        }

        $method = new ReflectionMethod(GitHubUpdater::class, 'httpsProtocolOptions');

        if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            $options = $method->invoke(null);
            self::assertSame('https', $options[constant('CURLOPT_PROTOCOLS_STR')]);
            self::assertSame('https', $options[constant('CURLOPT_REDIR_PROTOCOLS_STR')]);
            self::assertCount(2, $options);
            return;
        }

        if (PHP_VERSION_ID >= 80300) {
            $this->expectException(RuntimeException::class);
            $method->invoke(null);
            return;
        }

        $options = $method->invoke(null);
        self::assertSame(CURLPROTO_HTTPS, $options[CURLOPT_PROTOCOLS]);
        self::assertSame(CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
    }
}
