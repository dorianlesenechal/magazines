<?php
declare(strict_types=1);

final class IssueException extends RuntimeException
{
}

final class Issues
{
    private const UNIQUE_MESSAGE = 'An issue with this number already exists for this publication.';

    /**
     * List issues (no cover blobs), newest issue_date first.
     * Pass a publication id to filter, or null for all publications.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(?int $publicationId = null): array
    {
        $sql = 'SELECT i.id, i.publication_id, p.name AS publication_name, p.periodicity, i.issue_number,
                       i.issue_date, i.is_special, i.title, i.pdf_path, i.cover_mime, i.page_count
                FROM issues i
                JOIN publications p ON p.id = i.publication_id';
        $params = [];

        if ($publicationId !== null) {
            $sql .= ' WHERE i.publication_id = :publication_id';
            $params['publication_id'] = $publicationId;
        }

        $sql .= ' ORDER BY i.issue_date DESC, i.id DESC';

        $stmt = Db::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = Db::pdo()->prepare(
            'SELECT id, publication_id, issue_number, issue_date, is_special, title,
                    pdf_path, cover_mime, page_count
             FROM issues WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @param array{publication_id:int|string, issue_number:string, issue_date:string, is_special:bool, title:string} $data
     *        An empty title falls back to the default from defaultTitle().
     * @param string $pdfPath Random stored PDF name from the upload flow
     * @param array{blob:string, mime:string}|null $cover
     */
    public static function create(array $data, string $pdfPath, ?array $cover): int
    {
        $storage = realpath(self::storageDir());
        $file = realpath(self::storageDir() . DIRECTORY_SEPARATOR . $pdfPath);
        if (preg_match('/^[a-f0-9]{32}\.pdf$/', $pdfPath) !== 1
            || $storage === false
            || $file === false
            || !str_starts_with($file, $storage . DIRECTORY_SEPARATOR)) {
            throw new IssueException('Upload a PDF before creating an issue.');
        }
        $v = self::normalise($data);

        $sql = 'INSERT INTO issues
                    (publication_id, issue_number, issue_date, is_special, title, pdf_path, cover, cover_mime)
                VALUES
                    (:publication_id, :issue_number, :issue_date, :is_special, :title, :pdf_path, :cover, :cover_mime)';

        try {
            $stmt = Db::pdo()->prepare($sql);
            self::bindFields($stmt, $v);
            $stmt->bindValue(':pdf_path', $pdfPath, PDO::PARAM_STR);
            self::bindCover($stmt, $cover);
            $stmt->execute();
        } catch (PDOException $e) {
            throw self::translate($e);
        }

        return (int) Db::pdo()->lastInsertId();
    }

    /**
     * @param array{publication_id:int|string, issue_number:string, issue_date:string, is_special:bool, title:string, page_count?:int|string} $data
     *        An empty title falls back to the default from defaultTitle().
     *        page_count is optional; when supplied it must be a whole number
     *        of at least 0 (an empty string counts as 0, matching the upload
     *        review flow). Absent leaves the stored value untouched.
     * @param array{blob:string, mime:string}|null $cover  null keeps the existing cover
     */
    public static function update(int $id, array $data, ?array $cover): void
    {
        $v = self::normalise($data);

        // normalise() leaves page_count out, so only touch the column when
        // the caller supplied the field (the edit form does); other callers
        // keep whatever is stored.
        $hasPageCount = array_key_exists('page_count', $data);
        $pageCount = 0;
        if ($hasPageCount) {
            $postedPageCount = $data['page_count'];
            $pageCount = ($postedPageCount === '' || $postedPageCount === null)
                ? 0
                : filter_var($postedPageCount, FILTER_VALIDATE_INT);
            if (!is_int($pageCount) || $pageCount < 0) {
                throw new IssueException('Page count must be a whole number.');
            }
        }

        $sets = [
            'publication_id = :publication_id',
            'issue_number = :issue_number',
            'issue_date = :issue_date',
            'is_special = :is_special',
            'title = :title',
        ];

        if ($hasPageCount) {
            $sets[] = 'page_count = :page_count';
        }

        if ($cover !== null) {
            $sets[] = 'cover = :cover';
            $sets[] = 'cover_mime = :cover_mime';
        }

        $sql = 'UPDATE issues SET ' . implode(', ', $sets) . ' WHERE id = :id';

        try {
            $stmt = Db::pdo()->prepare($sql);
            self::bindFields($stmt, $v);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            if ($hasPageCount) {
                $stmt->bindValue(':page_count', $pageCount, PDO::PARAM_INT);
            }
            if ($cover !== null) {
                self::bindCover($stmt, $cover);
            }
            $stmt->execute();
        } catch (PDOException $e) {
            throw self::translate($e);
        }
    }

    /**
     * Deletes the row and its PDF file (only if it lies inside the storage directory).
     */
    public static function delete(int $id): bool
    {
        $stmt = Db::pdo()->prepare('SELECT pdf_path FROM issues WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $pdfPath = $stmt->fetchColumn();
        if (!is_string($pdfPath) || $pdfPath === '') {
            return false;
        }

        $del = Db::pdo()->prepare('DELETE FROM issues WHERE id = :id');
        $del->execute(['id' => $id]);
        if ($del->rowCount() === 0) {
            return false;
        }

        $storage = realpath(self::storageDir());
        $file = realpath(self::storageDir() . DIRECTORY_SEPARATOR . $pdfPath);
        if ($storage !== false && $file !== false && str_starts_with($file, $storage . DIRECTORY_SEPARATOR)) {
            if (!@unlink($file)) {
                error_log('Issue deleted from database but its PDF could not be removed: ' . $file);
            }
        }

        return true;
    }

    /**
     * Parses the date formats the issue forms can produce and returns it as
     * canonical ISO (Y-m-d), or null when it cannot be understood.
     *
     * The upload review form submits MM/YYYY for monthly publications (or
     * DD/MM/YYYY for day-level ones) from a plain text field; ISO values
     * (YYYY-MM-DD, YYYY-MM) still arrive from date inputs with browser
     * support, and D/M/YYYY from browsers that degrade them to text. All are
     * accepted rather than rejected, so a date the user did enter is not
     * lost to a format mismatch.
     */
    public static function toIsoDate(string $date): ?string
    {
        $date = trim($date);
        if ($date === '') {
            return null;
        }

        $formats = [
            ['!Y-m-d', 'Y-m-d'],
            ['!Y-m', 'Y-m'],
            ['!d/m/Y', 'd/m/Y'],
            ['!m/Y', 'm/Y'],
            ['!n/Y', 'n/Y'],
        ];
        foreach ($formats as [$parseFormat, $checkFormat]) {
            $parsed = DateTimeImmutable::createFromFormat($parseFormat, $date);
            if ($parsed !== false && $parsed->format($checkFormat) === $date) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }

    public static function normaliseDate(string $date, string $periodicity): string
    {
        $iso = self::toIsoDate($date);
        if ($iso === null) {
            throw new IssueException($periodicity === 'monthly'
                ? 'For monthly publications, enter the issue month and year.'
                : 'Please enter a valid issue date.');
        }

        return $periodicity === 'monthly' ? substr($iso, 0, 7) . '-01' : $iso;
    }

    /**
     * Date label for an issue, matched to the publication's periodicity:
     * day-level (29/12/2026) for daily, weekly and irregular issues,
     * month-level (12/2026) for monthly and quarterly, year-level (2026)
     * for yearly. Used for the issue cards' date labels and the default
     * titles, so the two never drift apart.
     */
    public static function dateLabel(string $issueDate, string $periodicity): string
    {
        $format = match ($periodicity) {
            'monthly', 'quarterly' => 'm/Y',
            'yearly' => 'Y',
            default => 'd/m/Y',
        };

        return (new DateTimeImmutable($issueDate))->format($format);
    }

    /**
     * Default title for issues without a custom one: "Publication - 12/2026"
     * for monthly issues, "Publication - 17/03/2026" otherwise — the same
     * date labels the reader shows everywhere.
     */
    public static function defaultTitle(string $publicationName, string $issueDate, string $periodicity): string
    {
        return $publicationName . ' - ' . self::dateLabel($issueDate, $periodicity);
    }

    private static function storageDir(): string
    {
        return dirname(__DIR__) . '/storage/pdfs';
    }

    /**
     * @param array<string, mixed> $data
     * @return array{publication_id:int, issue_number:string, issue_date:string, is_special:int, title:string}
     */
    private static function normalise(array $data): array
    {
        $publicationId = filter_var($data['publication_id'] ?? null, FILTER_VALIDATE_INT);
        if ($publicationId === false || $publicationId < 1) {
            throw new IssueException('Please choose a publication.');
        }

        $issueNumber = trim((string) ($data['issue_number'] ?? ''));
        if ($issueNumber === '' || mb_strlen($issueNumber) > 64) {
            throw new IssueException('Issue number is required (max 64 characters).');
        }

        $publicationStmt = Db::pdo()->prepare('SELECT name, periodicity FROM publications WHERE id = :id');
        $publicationStmt->execute(['id' => $publicationId]);
        $publication = $publicationStmt->fetch();
        if ($publication === false) {
            throw new IssueException('The selected publication does not exist.');
        }
        $periodicity = (string) $publication['periodicity'];
        $issueDate = self::normaliseDate(trim((string) ($data['issue_date'] ?? '')), $periodicity);

        // Title is optional: blank falls back to the "Publication - MM/YYYY" default.
        $title = trim((string) ($data['title'] ?? ''));
        if ($title !== '' && mb_strlen($title) > 255) {
            throw new IssueException('Title is too long (max 255 characters).');
        }
        if ($title === '') {
            $title = self::defaultTitle((string) $publication['name'], $issueDate, $periodicity);
        }

        return [
            'publication_id' => $publicationId,
            'issue_number' => $issueNumber,
            'issue_date' => $issueDate,
            'is_special' => !empty($data['is_special']) ? 1 : 0,
            'title' => $title,
        ];
    }

    /** @param array{publication_id:int, issue_number:string, issue_date:string, is_special:int, title:string} $v */
    private static function bindFields(PDOStatement $stmt, array $v): void
    {
        $stmt->bindValue(':publication_id', $v['publication_id'], PDO::PARAM_INT);
        $stmt->bindValue(':issue_number', $v['issue_number'], PDO::PARAM_STR);
        $stmt->bindValue(':issue_date', $v['issue_date'], PDO::PARAM_STR);
        $stmt->bindValue(':is_special', $v['is_special'], PDO::PARAM_INT);
        $stmt->bindValue(':title', $v['title'], PDO::PARAM_STR);
    }

    /** @param array{blob:string, mime:string}|null $cover */
    private static function bindCover(PDOStatement $stmt, ?array $cover): void
    {
        if ($cover === null) {
            return;
        }
        $stmt->bindValue(':cover', $cover['blob'], PDO::PARAM_LOB);
        $stmt->bindValue(':cover_mime', $cover['mime'], PDO::PARAM_STR);
    }

    private static function translate(PDOException $e): PDOException|IssueException
    {
        $code = $e->errorInfo[1] ?? null; // MariaDB driver error number
        if ($code === 1062) {
            return new IssueException(self::UNIQUE_MESSAGE);
        }
        if ($code === 1452) {
            return new IssueException('The selected publication does not exist.');
        }
        return $e;
    }
}
