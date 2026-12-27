<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testEncryptDecryptRoundTrip(): void
    {
        $plaintext = 'smtp-password-with-utf8-ë';

        self::assertSame($plaintext, Crypto::decrypt(Crypto::encrypt($plaintext)));
    }

    public function testTamperedCiphertextThrows(): void
    {
        $encoded = Crypto::encrypt('private value');
        $raw = base64_decode($encoded, true);
        self::assertNotFalse($raw);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);

        $this->expectException(RuntimeException::class);
        Crypto::decrypt(base64_encode($raw));
    }
}
