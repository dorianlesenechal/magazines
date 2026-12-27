<?php

declare(strict_types=1);

final class UploadTest extends PHPUnit\Framework\TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        $this->fixture = __DIR__ . '/fixtures/valid.pdf';
    }

    public function testRejectsNonPdf(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'not-pdf-');
        self::assertNotFalse($path);
        file_put_contents($path, 'plain text, not a PDF');

        try {
            self::assertSame('mime', Uploads::validatePdfFile($path));
        } finally {
            unlink($path);
        }
    }

    public function testRejectsFileOverConfiguredLimit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'large-pdf-');
        self::assertNotFalse($path);
        $handle = fopen($path, 'wb');
        self::assertNotFalse($handle);
        ftruncate($handle, Uploads::maxBytes() + 1);
        fclose($handle);

        try {
            self::assertSame('size', Uploads::validatePdfFile($path));
        } finally {
            unlink($path);
        }
    }

    public function testAcceptsValidPdfFixture(): void
    {
        self::assertNull(Uploads::validatePdfFile($this->fixture));
    }
}
