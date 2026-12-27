<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * AES-256-GCM encryption helper keyed by APP_KEY (base64-encoded 32 bytes).
 * Output format: base64(iv | tag | ciphertext), with a 12-byte IV and 16-byte tag.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;

    private function __construct()
    {
    }

    /**
     * Encrypts a plaintext string.
     */
    public static function encrypt(string $plaintext): string
    {
        $key = self::key();
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypts a value produced by encrypt(). Throws if the data is malformed or tampered with.
     */
    public static function decrypt(string $encoded): string
    {
        $key = self::key();

        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < self::IV_LENGTH + self::TAG_LENGTH) {
            throw new RuntimeException('Invalid encrypted payload.');
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed: data is tampered or key is wrong.');
        }

        return $plaintext;
    }

    /**
     * Loads and validates the 32-byte key from APP_KEY.
     */
    private static function key(): string
    {
        $encoded = (string) Env::get('APP_KEY', '');
        $key = base64_decode($encoded, true);

        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('APP_KEY must be base64-encoded 32 bytes.');
        }

        return $key;
    }
}
