<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testViewHelpersShareTheCsrfClassSessionToken(): void
    {
        // The layout's csrf-token meta tag, the hidden form fields and the
        // JSON API endpoints must all carry and verify the one session
        // token: csrf_token()/csrf_verify() delegate to the Csrf class. If
        // the two token sources ever diverge again, every form POST fails
        // with "Invalid CSRF token" — the mark-as-read regression this
        // guards against.
        $token = csrf_token();

        self::assertSame($token, Csrf::token());
        self::assertSame($token, $_SESSION['csrf_token'] ?? null);
        self::assertArrayNotHasKey('_csrf', $_SESSION);
        self::assertTrue(csrf_verify($token));
        self::assertFalse(csrf_verify('not-the-token'));
    }

    public function testFieldEmbedsTheSameTokenAsTheMetaTag(): void
    {
        // Csrf::field() (site-header logout form, admin forms) embeds the
        // same token the layout exposes in <meta name="csrf-token">.
        self::assertStringContainsString('value="' . csrf_token() . '"', Csrf::field());
    }
}