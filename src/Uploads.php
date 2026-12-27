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
     * Decodes the JSON metadata sent by upload.js (one object per file, same order as the input).
     *
     * @return list<array<string,mixed>>
     */
    public static function parseMeta(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }

        $out = [];
        foreach (array_values($data) as $item) {
            $out[] = is_array($item) ? $item : [];
        }
        return $out;
    }

    /**
     * Validates and stores up to MAX_FILES PDFs. Returns one temp id per stored file.
     *
     * @param array{name?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $files $_FILES['pdfs']
     * @param list<array<string,mixed>> $meta  Prefill data keyed by input index
     * @return array{items: list<array{index:int,temp_id:string,name:string}>, errors: list<string>}
     */
    public static function store(array $files, array $meta = []): array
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
                'created_at' => time(),
                'meta' => self::cleanMeta($meta[$i] ?? []),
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

    /** @return array{title:string,author:string,issue_date:string,page_count:int,cover:string} */
    private static function cleanMeta(array $m): array
    {
        $str = static fn(mixed $v): string => is_string($v) ? mb_substr(trim($v), 0, 200) : '';

        $date = $str($m['issue_date'] ?? null);
        if ($date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                $date = '';
            }
        }

        $pages = filter_var($m['page_count'] ?? 0, FILTER_VALIDATE_INT);
        $cover = $m['cover'] ?? '';
        if (!is_string($cover)
            || strlen($cover) > 1024 * 1024
            || preg_match('/^data:image\/jpeg;base64,[A-Za-z0-9+\/=]+$/D', $cover) !== 1) {
            $cover = '';
        }

        return [
            'title' => $str($m['title'] ?? null),
            'author' => $str($m['author'] ?? null),
            'issue_date' => $date,
            'page_count' => is_int($pages) && $pages >= 0 ? $pages : 0,
            'cover' => $cover,
        ];
    }
}
