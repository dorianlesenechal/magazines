<?php
declare(strict_types=1);

/**
 * Validates, resizes and re-encodes uploaded images (publication logos, issue covers).
 * Output is WebP when available, otherwise JPEG. Images wider than 400 px are scaled
 * down; narrower images are never upscaled.
 */
final class Images
{
    public const MAX_WIDTH = 400;
    public const MAX_OUTPUT_BYTES = 153600;      // 150 KB
    public const MAX_INPUT_BYTES = 5242880;      // 5 MB
    public const MAX_DIMENSION = 6000;           // Guards against decompression bombs
    private const QUALITIES = [82, 72, 62, 52];

    /**
     * Handles one entry of $_FILES. Returns null when no file was selected.
     *
     * @param array<string,mixed>|null $file
     * @return array{data:string,mime:string}|null
     * @throws RuntimeException
     */
    public static function fromUpload(?array $file): ?array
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
        return self::process($bytes);
    }

    /**
     * @return array{data:string,mime:string}
     * @throws RuntimeException
     */
    public static function process(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw new RuntimeException('Image must be 5 MB or smaller.');
        }
        if (!extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required for image processing.');
        }
        if (self::detectMime($bytes) === null) {
            throw new RuntimeException('Only JPEG, PNG or WebP images are accepted.');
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
     * Detects JPEG, PNG or WebP from magic bytes. Returns null for anything else.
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
        return null;
    }
}
