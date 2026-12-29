<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ImagesTest extends TestCase
{
    private const VALID_SVG = '<?xml version="1.0"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 40" width="100" height="40">'
        . '<rect width="100" height="40" fill="#1c1c1e"/>'
        . '<text x="50" y="25" fill="#fff" text-anchor="middle">ACME</text>'
        . '</svg>';

    /** Runs process() with SVG allowed and returns the RuntimeException, or null on success. */
    private function svgError(string $svg): ?RuntimeException
    {
        try {
            Images::process($svg, true);
        } catch (RuntimeException $e) {
            return $e;
        }
        return null;
    }

    public function testDetectMimeRecognisesSvg(): void
    {
        self::assertSame('image/svg+xml', Images::detectMime(self::VALID_SVG));
        self::assertSame('image/svg+xml', Images::detectMime('<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>'));
        // BOM, self-closing root and a DOCTYPE preamble are all accepted.
        self::assertSame('image/svg+xml', Images::detectMime("\xEF\xBB\xBF<svg xmlns=\"http://www.w3.org/2000/svg\"/>"));
        self::assertSame(
            'image/svg+xml',
            Images::detectMime('<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>')
        );
    }

    public function testDetectMimeStillRejectsNonImages(): void
    {
        self::assertNull(Images::detectMime('GIF89a'));
        self::assertNull(Images::detectMime('%PDF-1.4'));
        self::assertNull(Images::detectMime('<html><body>not an svg</body></html>'));
    }

    public function testProcessStoresSvgVerbatim(): void
    {
        $result = Images::process(self::VALID_SVG, true);

        self::assertSame(['data' => self::VALID_SVG, 'mime' => 'image/svg+xml'], $result);
    }

    public function testProcessRejectsSvgWhenNotAllowed(): void
    {
        // Issue covers stay raster-only: the GD colour sampling needs pixels.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only JPEG, PNG or WebP images are accepted.');

        Images::process(self::VALID_SVG);
    }

    public function testProcessRejectsSvgWithExecutableContent(): void
    {
        $vectors = [
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect/></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><body onload="x"/></foreignObject></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect/></a></svg>',
            '<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg"/>',
            '<svg xmlns="http://www.w3.org/2000/svg"><handler type="text/ecmascript">alert(1)</handler></svg>',
        ];

        foreach ($vectors as $svg) {
            $error = $this->svgError($svg);
            self::assertNotNull($error, 'Expected rejection for: ' . $svg);
            self::assertStringContainsString('may not contain scripts', $error->getMessage());
        }
    }

    public function testProcessRejectsNonSvgRoot(): void
    {
        $error = $this->svgError('<html><body><svg xmlns="http://www.w3.org/2000/svg"/></body></html>');

        self::assertNotNull($error, 'Expected rejection for an HTML-wrapped SVG.');
        self::assertStringContainsString('corrupt or unsupported', $error->getMessage());
    }

    public function testProcessRejectsOversizedSvg(): void
    {
        $oversized = '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat('a', Images::MAX_SVG_BYTES + 1) . '</svg>';
        $error = $this->svgError($oversized);

        self::assertNotNull($error, 'Expected rejection for an oversized SVG.');
        self::assertStringContainsString('256 KB', $error->getMessage());
    }

    public function testProcessStillHandlesRasterImages(): void
    {
        if (!extension_loaded('gd')) {
            self::markTestSkipped('The GD extension is unavailable.');
        }

        // 1x1 transparent PNG.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        self::assertIsString($png);
        $result = Images::process($png);

        self::assertContains($result['mime'], ['image/webp', 'image/jpeg']);
        self::assertSame($result['mime'], Images::detectMime($result['data']));
        self::assertNotSame('', $result['data']);
    }
}