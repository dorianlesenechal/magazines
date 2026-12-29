<?php
declare(strict_types=1);

/**
 * Validates, resizes and re-encodes uploaded images (publication logos, issue covers).
 * Raster output is WebP when available, otherwise JPEG. Images wider than 400 px are
 * scaled down; narrower images are never upscaled. SVG files bypass rasterisation and
 * are stored verbatim after content checks; only publication logos may be SVG (pass
 * $allowSvg) — issue covers stay raster because the GD colour sampling needs pixels.
 */
final class Images
{
    public const MAX_WIDTH = 400;
    public const MAX_OUTPUT_BYTES = 153600;      // 150 KB
    public const MAX_INPUT_BYTES = 5242880;      // 5 MB
    public const MAX_DIMENSION = 6000;           // Guards against decompression bombs
    public const MAX_SVG_BYTES = 262144;         // 256 KB cap for verbatim SVG logos
    private const QUALITIES = [82, 72, 62, 52];

    /**
     * Handles one entry of $_FILES. Returns null when no file was selected.
     *
     * @param array<string,mixed>|null $file
     * @param bool $allowSvg Accept SVG images (publication logos only)
     * @return array{data:string,mime:string}|null
     * @throws RuntimeException
     */
    public static function fromUpload(?array $file, bool $allowSvg = false): ?array
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('The image upload failed. Please try again.');
        }
        $tmp = $file['tmp_name'] ?? '';
        if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Invalid upload.');
        }
        if (($file['size'] ?? 0) > self::MAX_INPUT_BYTES) {
            throw new RuntimeException('Image must be 5 MB or smaller.');
        }
        $bytes = file_get_contents($tmp);
        if ($bytes === false) {
            throw new RuntimeException('Could not read the uploaded image.');
        }
        return self::process($bytes, $allowSvg);
    }

    /**
     * @param bool $allowSvg Accept SVG images (publication logos only)
     * @return array{data:string,mime:string}
     * @throws RuntimeException
     */
    public static function process(string $bytes, bool $allowSvg = false): array
    {
        if (strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw new RuntimeException('Image must be 5 MB or smaller.');
        }
        $mime = self::detectMime($bytes);
        if ($mime === null) {
            throw new RuntimeException('Only JPEG, PNG, WebP or SVG images are accepted.');
        }
        if ($mime === 'image/svg+xml') {
            if (!$allowSvg) {
                // Issue covers stay raster-only: GD colour sampling needs pixels.
                throw new RuntimeException('Only JPEG, PNG or WebP images are accepted.');
            }
            return self::processSvg($bytes);
        }
        if (!extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required for image processing.');
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new RuntimeException('The image is corrupt or unsupported.');
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW < 1 || $srcH < 1 || $srcW > self::MAX_DIMENSION || $srcH > self::MAX_DIMENSION) {
            throw new RuntimeException('Image dimensions are too large.');
        }

        // Scale down only.
        $dstW = min($srcW, self::MAX_WIDTH);
        $dstH = max(1, (int) round($srcH * $dstW / $srcW));
        $useWebp = function_exists('imagewebp');

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if ($useWebp) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $fill = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        } else {
            $fill = imagecolorallocate($canvas, 255, 255, 255); // Flatten transparency for JPEG
        }
        imagefill($canvas, 0, 0, $fill);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        foreach (self::QUALITIES as $quality) {
            ob_start();
            if ($useWebp) {
                imagewebp($canvas, null, $quality);
            } else {
                imagejpeg($canvas, null, $quality);
            }
            $out = (string) ob_get_clean();
            if ($out !== '' && strlen($out) <= self::MAX_OUTPUT_BYTES) {
                return ['data' => $out, 'mime' => $useWebp ? 'image/webp' : 'image/jpeg'];
            }
        }

        throw new RuntimeException('The image is still larger than 150 KB after compression. Please use a simpler image.');
    }

    /**
     * Validates an SVG logo and returns it verbatim — the browser renders the
     * vector natively from the stored data URI. Fails closed: the root element
     * must be <svg>, and nothing that could execute or embed (scripts, event
     * handlers, foreign content, javascript: URIs, entity declarations) is
     * tolerated.
     *
     * @return array{data:string,mime:string}
     * @throws RuntimeException
     */
    private static function processSvg(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_SVG_BYTES) {
            throw new RuntimeException('SVG images must be 256 KB or smaller.');
        }

        if (preg_match('/<script|<foreignobject|<iframe|<embed|<object|<handler|javascript\s*:/i', $bytes) === 1
            || preg_match('/\son[a-z0-9_]+\s*=/i', $bytes) === 1
            || stripos($bytes, '<!ENTITY') !== false
        ) {
            throw new RuntimeException('SVG files may not contain scripts, event handlers or embedded content.');
        }

        // Allow a leading BOM, whitespace, XML declaration, comments and a
        // DOCTYPE before the root <svg> element.
        $head = (string) preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        $head = (string) preg_replace('/^\s+/', '', $head);
        $head = (string) preg_replace('/^<\?xml.*?\?>/is', '', $head);
        $head = (string) preg_replace('/^\s+/', '', $head);
        $head = (string) preg_replace('/^(?:<!--.*?-->\s*)*+/is', '', $head);
        $head = (string) preg_replace('/^<!DOCTYPE.*?>/is', '', $head);
        if (preg_match('/^<svg[\s>\/]/i', $head) !== 1) {
            throw new RuntimeException('The SVG file is corrupt or unsupported.');
        }

        return ['data' => $bytes, 'mime' => 'image/svg+xml'];
    }

    /**
     * Detects JPEG, PNG, WebP or SVG from magic bytes / leading markup.
     * Returns null for anything else.
     */
    public static function detectMime(string $bytes): ?string
    {
        if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
            return 'image/jpeg';
        }
        if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) {
            return 'image/png';
        }
        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        // SVG is text: a "<svg" tag in the first kilobyte. The strict root-element
        // and content checks live in processSvg(); this only routes the upload.
        if (stripos(substr($bytes, 0, 1024), '<svg') !== false) {
            return 'image/svg+xml';
        }
        return null;
    }

    /**
     * Returns the average RGB colour of the top and bottom halves of an image
     * as [[r1, g1, b1], [r2, g2, b2]] (0-255 each), or null when the bytes
     * cannot be decoded. When one half is fully transparent the other half's
     * colour is repeated so the pair stays usable. Used to tint cards with a
     * gradient derived from the cover itself.
     *
     * @return array{0:array{0:int,1:int,2:int},1:array{0:int,1:int,2:int}}|null
     */
    public static function averageColorPair(string $bytes): ?array
    {
        if (!extension_loaded('gd') || $bytes === '') {
            return null;
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $steps = 12;
        $halves = [
            ['r' => 0, 'g' => 0, 'b' => 0, 'count' => 0],
            ['r' => 0, 'g' => 0, 'b' => 0, 'count' => 0],
        ];

        for ($i = 1; $i <= $steps; $i++) {
            for ($j = 1; $j <= $steps; $j++) {
                $x = (int) floor(($i - 0.5) * $width / $steps);
                $y = (int) floor(($j - 0.5) * $height / $steps);
                $pixel = @imagecolorat($src, $x, $y);
                if (!is_int($pixel)) {
                    continue;
                }
                if ((($pixel >> 24) & 0x7F) === 127) {
                    continue; // Fully transparent pixel.
                }
                $half = $y < $height / 2 ? 0 : 1;
                $halves[$half]['r'] += ($pixel >> 16) & 0xFF;
                $halves[$half]['g'] += ($pixel >> 8) & 0xFF;
                $halves[$half]['b'] += $pixel & 0xFF;
                $halves[$half]['count']++;
            }
        }
        imagedestroy($src);

        $colors = [];
        foreach ($halves as $half) {
            if ($half['count'] === 0) {
                $colors[] = null;
                continue;
            }
            $colors[] = [
                (int) round($half['r'] / $half['count']),
                (int) round($half['g'] / $half['count']),
                (int) round($half['b'] / $half['count']),
            ];
        }

        if ($colors[0] === null && $colors[1] === null) {
            return null;
        }

        return [$colors[0] ?? $colors[1], $colors[1] ?? $colors[0]];
    }

    /**
     * Returns the average RGB colour of an image as [r, g, b] (0-255 each),
     * or null when the bytes cannot be decoded. Samples a coarse grid so the
     * cost stays small even for large covers. Used to tint cards with the
     * dominant tone of a cover.
     *
     * @return array{0:int,1:int,2:int}|null
     */
    public static function averageColor(string $bytes): ?array
    {
        if (!extension_loaded('gd') || $bytes === '') {
            return null;
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $steps = 12;
        $rSum = 0;
        $gSum = 0;
        $bSum = 0;
        $count = 0;

        for ($i = 1; $i <= $steps; $i++) {
            for ($j = 1; $j <= $steps; $j++) {
                $x = (int) floor(($i - 0.5) * $width / $steps);
                $y = (int) floor(($j - 0.5) * $height / $steps);
                $pixel = @imagecolorat($src, $x, $y);
                if (!is_int($pixel)) {
                    continue;
                }
                if ((($pixel >> 24) & 0x7F) === 127) {
                    continue; // Fully transparent pixel.
                }
                $rSum += ($pixel >> 16) & 0xFF;
                $gSum += ($pixel >> 8) & 0xFF;
                $bSum += $pixel & 0xFF;
                $count++;
            }
        }
        imagedestroy($src);

        if ($count === 0) {
            return null;
        }

        return [
            (int) round($rSum / $count),
            (int) round($gSum / $count),
            (int) round($bSum / $count),
        ];
    }
}
