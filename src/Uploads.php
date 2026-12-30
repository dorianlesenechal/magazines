<?php
declare(strict_types=1);

/**
 * Validates and stores uploaded PDFs in storage/pdfs (outside public/).
 * Pending uploads are tracked in the session until the review form is saved.
 */
final class Uploads
{
    public const MAX_FILES = 5;

    private const SESSION_KEY = 'pending_uploads';
    private const PDF_MAGIC = '%PDF-';

    public static function storageDir(): string
    {
        return dirname(__DIR__) . '/storage/pdfs';
    }

    public static function maxBytes(): int
    {
        $mb = (int) (getenv('UPLOAD_MAX_MB') ?: 100);
        return max(1, $mb) * 1024 * 1024;
    }

    /**
     * Validates and stores up to MAX_FILES PDFs. Returns one temp id per stored file.
     *
     * No metadata is collected with the files any more: the review form is
     * filled in by hand (see the Upload tab in settings.php). The one
     * exception is the cover thumbnail: upload.js renders each PDF's first
     * page client-side and posts it as a JPEG data URL, validated here and
     * kept with the pending entry until the review is saved.
     *
     * @param array{name?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $files $_FILES['pdfs']
     * @param string $coverDataUrl Cover data URL posted with the request ('' when absent)
     * @return array{items: list<array{index:int,temp_id:string,name:string}>, errors: list<string>}
     */
    public static function store(array $files, string $coverDataUrl = ''): array
    {
        $names = is_array($files['name'] ?? null) ? $files['name'] : [];

        $indexes = [];
        foreach ($names as $i => $name) {
            if ($name !== '') {
                $indexes[] = (int) $i;
            }
        }

        if ($indexes === []) {
            return ['items' => [], 'errors' => ['Select at least one PDF.']];
        }
        if (count($indexes) > self::MAX_FILES) {
            return ['items' => [], 'errors' => ['You can upload at most ' . self::MAX_FILES . ' files at once.']];
        }

        // A cover belongs to one specific PDF, and upload.js sends one file
        // per request — a cover posted alongside several files cannot be
        // matched to any of them, so it is dropped.
        $cover = count($indexes) === 1 ? self::decodeCover($coverDataUrl) : null;

        $dir = self::storageDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return ['items' => [], 'errors' => ['Storage directory is not writable.']];
        }

        $limit = self::maxBytes();
        $items = [];
        $errors = [];

        foreach ($indexes as $i) {
            $name = basename((string) $names[$i]);
            $error = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            $tmp = (string) ($files['tmp_name'][$i] ?? '');
            $size = (int) ($files['size'][$i] ?? 0);

            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = "{$name}: upload failed (error code {$error}).";
                continue;
            }
            if (!is_uploaded_file($tmp)) {
                $errors[] = "{$name}: not a valid upload.";
                continue;
            }
            $validationError = self::validatePdfFile($tmp);
            if ($validationError !== null) {
                $errors[] = match ($validationError) {
                    'size' => sprintf('%s: file must be between 1 byte and %d MB.', $name, intdiv($limit, 1048576)),
                    'mime' => "{$name}: not a PDF (MIME type check failed).",
                    'signature' => "{$name}: not a PDF (signature check failed).",
                    default => "{$name}: could not be read.",
                };
                continue;
            }

            $stored = bin2hex(random_bytes(16)) . '.pdf';
            $dest = $dir . DIRECTORY_SEPARATOR . $stored;
            if (!move_uploaded_file($tmp, $dest)) {
                $errors[] = "{$name}: could not be saved.";
                continue;
            }

            $tempId = bin2hex(random_bytes(16));
            $_SESSION[self::SESSION_KEY][$tempId] = [
                'file' => $stored,
                'name' => $name,
                'size' => $size,
                // Best-effort page count for the review form's prefilled
                // field; null leaves it blank for manual entry.
                'page_count' => self::pdfPageCount($dest),
                // Validated JPEG bytes of the client-rendered cover, or
                // null; saveReviewed re-encodes them into the stored blob.
                'cover' => $cover,
                'created_at' => time(),
            ];

            $items[] = ['index' => $i, 'temp_id' => $tempId, 'name' => $name];
        }

        return ['items' => $items, 'errors' => $errors];
    }

    /**
     * Returns null for a valid PDF or a validation category for an invalid file.
     */
    public static function validatePdfFile(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return 'unreadable';
        }

        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > self::maxBytes()) {
            return 'size';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        if ($finfo->file($path) !== 'application/pdf') {
            return 'mime';
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return 'unreadable';
        }
        $magic = fread($fh, 5);
        fclose($fh);

        return $magic === self::PDF_MAGIC ? null : 'signature';
    }

    /** Longest cover data URL accepted from the client (base64 inflates ~4:3). */
    private const COVER_MAX_DATA_URL = 300 * 1024;

    /** Longest decoded cover kept in the session; Images::process re-encodes it later. */
    private const COVER_MAX_BYTES = 220 * 1024;

    /**
     * Validates the cover data URL posted by upload.js and returns its
     * decoded JPEG bytes, or null when the payload is absent, malformed,
     * oversized, or not a JPEG. The URL comes from canvas.toDataURL
     * ('image/jpeg'); anything else is treated as absent rather than trusted.
     */
    private static function decodeCover(string $dataUrl): ?string
    {
        $prefix = 'data:image/jpeg;base64,';
        if ($dataUrl === '' || !str_starts_with($dataUrl, $prefix)) {
            return null;
        }
        if (strlen($dataUrl) > self::COVER_MAX_DATA_URL) {
            return null;
        }
        $bytes = base64_decode(substr($dataUrl, strlen($prefix)), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::COVER_MAX_BYTES) {
            return null;
        }
        // JPEG start-of-image marker; the canvas encoder always emits it.
        return str_starts_with($bytes, "\xFF\xD8\xFF") ? $bytes : null;
    }

    /** Read chunk for pdfPageCount's streaming scan. */
    private const PAGE_COUNT_CHUNK = 1048576; // 1 MB

    /**
     * Best-effort page count of a stored PDF, used to prefill the review
     * form's page-count field.
     *
     * The file is scanned in chunks — uploads can reach the size limit and a
     * whole-file read is not reliable at PHP's memory ceiling. The scan
     * looks for the page tree's /Count entries: the root Pages node carries
     * the document total and every intermediate node's /Count is smaller, so
     * the largest /Count found is the total. (That also makes the chunk
     * overlap harmless: re-seeing a /Count cannot change a maximum.) Files
     * that keep the page tree inside compressed object streams (PDF 1.5+)
     * are covered by inflating each /Type /ObjStm stream located during the
     * scan; predictor-encoded or corrupt streams fail to inflate into
     * anything searchable and are skipped.
     *
     * Returns null when nothing conclusive is found — the review field then
     * stays blank and the admin types the count by hand, as before.
     */
    public static function pdfPageCount(string $path): ?int
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            return null;
        }

        $maxCount = 0;
        $objStmOffsets = []; // offset => true; deduped, chunk overlaps can re-see a match
        $carry = '';         // tail of the previous chunk so boundary matches survive
        $position = 0;       // absolute offset where the next read lands

        while (!feof($fp)) {
            $chunk = fread($fp, self::PAGE_COUNT_CHUNK);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buffer = $carry . $chunk;
            $bufferBase = $position - strlen($carry); // absolute offset of $buffer[0]

            if (preg_match_all('/\/Count\s+(\d{1,9})/', $buffer, $matches)) {
                foreach ($matches[1] as $digits) {
                    $count = (int) $digits;
                    if ($count > $maxCount) {
                        $maxCount = $count;
                    }
                }
            }

            // Remember object streams for the inflation pass below. The
            // literal check first keeps the regex off files without them.
            if (str_contains($buffer, '/ObjStm')) {
                foreach (self::matchOffsets($buffer, '/\/Type\s*\/ObjStm\b/', $bufferBase) as $offset) {
                    $objStmOffsets[$offset] = true;
                }
            }

            $position += strlen($chunk);
            $carry = (string) substr($buffer, -4096);
        }

        // Inflate every object stream found (bounded: real files carry a
        // handful; the cap only guards against pathological documents) and
        // apply the same /Count rule to each body.
        foreach (array_slice(array_keys($objStmOffsets), 0, 64) as $offset) {
            $body = self::objStmBody($fp, (int) $offset);
            if ($body === '') {
                continue;
            }
            if (preg_match_all('/\/Count\s+(\d{1,9})/', $body, $matches)) {
                foreach ($matches[1] as $digits) {
                    $count = (int) $digits;
                    if ($count > $maxCount) {
                        $maxCount = $count;
                    }
                }
            }
        }

        fclose($fp);

        return $maxCount > 0 ? $maxCount : null;
    }

    /**
     * Absolute file offsets of every regex match inside a chunk buffer.
     *
     * @return list<int>
     */
    private static function matchOffsets(string $buffer, string $pattern, int $bufferBase): array
    {
        if (preg_match_all($pattern, $buffer, $matches, PREG_OFFSET_CAPTURE)) {
            return array_map(
                static fn(array $match): int => $bufferBase + $match[1],
                $matches[0]
            );
        }

        return [];
    }

    /**
     * Read one object stream's body from an open handle, inflating it when
     * possible. The dictionary at $dictOffset runs to the `stream' keyword;
     * /Length (when present, and sane) gives the exact body size, otherwise
     * the body ends at `endstream'. Returns '' when the stream cannot be
     * located or inflated.
     *
     * @param resource $fp
     */
    private static function objStmBody($fp, int $dictOffset): string
    {
        if (fseek($fp, $dictOffset) !== 0) {
            return '';
        }
        $window = (string) fread($fp, 8192);
        $streamAt = strpos($window, 'stream');
        if ($streamAt === false) {
            return '';
        }

        // Only the dictionary precedes the keyword; a /Length inside the
        // (binary) body must not be mistaken for the real one.
        $dictionary = substr($window, 0, $streamAt);
        $bodyStart = $streamAt + strlen('stream');
        if (($window[$bodyStart] ?? '') === "\r") {
            $bodyStart += 1;
        }
        if (($window[$bodyStart] ?? '') === "\n") {
            $bodyStart += 1;
        }

        $absoluteStart = $dictOffset + $bodyStart;
        if (preg_match('/\/Length\s+(\d{1,9})/', $dictionary, $lengthMatch)) {
            $length = (int) $lengthMatch[1];
            if ($length <= 0 || $length > 16777216) {
                return ''; // nonsense or absurd: do not trust it
            }
            if (fseek($fp, $absoluteStart) !== 0) {
                return '';
            }
            $body = (string) fread($fp, $length);
        } else {
            $body = '';
            if (fseek($fp, $absoluteStart) !== 0) {
                return '';
            }
            while (!feof($fp) && strlen($body) <= 16777216) {
                $piece = fread($fp, 65536);
                if ($piece === false || $piece === '') {
                    break;
                }
                $body .= $piece;
                $end = strpos($body, 'endstream');
                if ($end !== false) {
                    $body = substr($body, 0, $end);
                    break;
                }
            }
        }

        // FlateDecode is a zlib stream; predictor-encoded or corrupt bodies
        // simply fail to inflate and are skipped.
        $inflated = @gzuncompress($body);

        return $inflated === false ? '' : $inflated;
    }

    /**
     * Pending uploads whose files still exist, keyed by temp id.
     *
     * @return array<string, array<string,mixed>>
     */
    public static function pending(): array
    {
        $out = [];
        foreach (($_SESSION[self::SESSION_KEY] ?? []) as $tempId => $entry) {
            if (is_file(self::storageDir() . DIRECTORY_SEPARATOR . $entry['file'])) {
                $out[(string) $tempId] = $entry;
            }
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function peek(string $tempId): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $tempId)) {
            return null;
        }
        return self::pending()[$tempId] ?? null;
    }

    public static function forget(string $tempId): void
    {
        unset($_SESSION[self::SESSION_KEY][$tempId]);
    }
}
