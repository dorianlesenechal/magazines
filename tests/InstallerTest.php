<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class InstallerTest extends TestCase
{
    public function testSetupAndSuggestedBaseUrlsExcludePublicDirectory(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['SCRIPT_NAME'] = '/public/setup.php';
            $_SERVER['HTTP_HOST'] = 'reader.example.test';
            $_SERVER['HTTPS'] = 'on';
            $_SERVER['SERVER_PORT'] = '443';

            self::assertSame('/setup.php', Installer::setupUrl());
            self::assertSame('https://reader.example.test', Installer::suggestedBaseUrl());
            self::assertSame('/login.php', Installer::loginUrl('https://reader.example.test/public'));

            $_SERVER['SCRIPT_NAME'] = '/reader/public/setup.php';
            self::assertSame('/reader/setup.php', Installer::setupUrl());
            self::assertSame('https://reader.example.test/reader', Installer::suggestedBaseUrl());
        } finally {
            $_SERVER = $server;
        }
    }

    public function testInstallationRejectsAnInvalidOneTimeTokenBeforeDatabaseAccess(): void
    {
        $this->expectException(RuntimeException::class);

        Installer::install(['install_token' => str_repeat('0', 64)]);
    }
}
