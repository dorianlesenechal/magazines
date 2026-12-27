<?php
declare(strict_types=1);

/**
 * Streams PDF files from storage/pdfs with single-range support.
 */
final class PdfStream
{
    private const CHUNK_SIZE = 262144; // 256 KB

    /** Absolute path of the PDF storage directory. */
    public static function storageDir(): string
    {
        return dirname(__DIR__) . '/storage/pdfs';
    }

    /**
     * Resolve a stored relative path to a real file inside storage/pdfs.
     * Returns null when the path is empty, missing, unreadable, or escapes the directory.
     */
    public static function resolve(string $relativePath): ?string
    {
        if ($relativePath === '' || str_contains($relativePath, "\0")) {
            return null;
        }

        $base = realpath(self::storageDir());
        if ($base === false) {
            return null;
        }

        $candidate = realpath($base . DIRECTORY_SEPARATOR . $relativePath);
        if ($candidate === false || !is_file($candidate) || !is_readable($candidate)) {
            return null;
        }

        // Traversal guard: the resolved file must sit inside storage/pdfs.
        if (!str_starts_with($candidate, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
    }

    /**
     * Build a safe ASCII filename ending in .pdf.
     */
    public static function safeFilename(string $name): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? '';
        $ascii = trim($ascii, '._-');
        if ($ascii === '') {
            $ascii = 'document';
        }

        return substr($ascii, 0, 120) . '.pdf';
    }

    /**
     * Send the file, honouring a single Range header.
     * Terminates the request on error (416 or 500).
     */
    public static function send(string $absPath, string $downloadName, ?string $rangeHeader): void
    {
        $size = filesize($absPath);
        if ($size === false) {
            http_response_code(500);
            exit;
        }

        $start = 0;
        $end = $size - 1;
        $status = 200;

        if ($rangeHeader !== null && trim($rangeHeader) !== '') {
            $range = self::parseRange($rangeHeader, $size);

            if ($range === false) {
                header('Accept-Ranges: bytes');
                header('Content-Range: bytes */' . $size);
                http_response_code(416);
                exit;
            }

            if ($range !== null) {
                [$start, $end] = $range;
                $status = 206;
            }
        }

        $length = $end - $start + 1;

        $fp = fopen($absPath, 'rb');
        if ($fp === false) {
            http_response_code(500);
            exit;
        }

        http_response_code($status);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . $length);
        header('Accept-Ranges: bytes');
        header('Content-Disposition: inline; filename="' . self::safeFilename($downloadName) . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        if ($status === 206) {
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        fseek($fp, $start);
        $remaining = $length;

        while ($remaining > 0 && !feof($fp) && connection_status() === CONNECTION_NORMAL) {
            $chunk = fread($fp, min(self::CHUNK_SIZE, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }

        fclose($fp);
    }

    /**
     * Parse a single "bytes=" range.
     * Returns [start, end] for a valid single range,
     * null to ignore the header (unknown unit or multiple ranges, serve full file),
     * or false when the range is unsatisfiable or malformed.
     *
     * @return array{0:int,1:int}|false|null
     */
    private static function parseRange(string $header, int $size): array|false|null
    {
        $header = trim($header);
        if (!str_starts_with($header, 'bytes=')) {
            return null;
        }

        $spec = trim(substr($header, 6));
        if (str_contains($spec, ',')) {
            return null; // multiple ranges are not supported; serve the full file
        }

        if ($size === 0 || !preg_match('/^(\d*)-(\d*)$/', $spec, $m)) {
            return false;
        }

        [, $a, $b] = $m;

        if ($a === '' && $b === '') {
            return false;
        }

        if ($a === '') {
            // Suffix range: last N bytes.
            $n = (int) $b;
            if ($n <= 0) {
                return false;
            }
            return [max(0, $size - $n), $size - 1];
        }

        $start = (int) $a;
        $end = $b === '' ? $size - 1 : min((int) $b, $size - 1);

        if ($start >= $size || $start > $end) {
            return false;
        }

        return [$start, $end];
    }
}
