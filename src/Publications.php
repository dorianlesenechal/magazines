<?php
declare(strict_types=1);

/**
 * Publication CRUD. All queries use PDO prepared statements.
 */
final class Publications
{
    public const PERIODICITIES = ['daily', 'weekly', 'monthly', 'quarterly', 'yearly', 'irregular'];

    private const COLUMNS = 'id, name, description, logo_mime, periodicity, is_out_of_print, website, is_subscriber';

    /**
     * @return list<array<string,mixed>>
     */
    public static function list(bool $withLogo = false): array
    {
        $cols = self::COLUMNS . ($withLogo ? ', logo' : '');
        $stmt = Db::pdo()->query("SELECT {$cols} FROM publications ORDER BY name ASC");
        return $stmt->fetchAll();
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function get(int $id): ?array
    {
        $stmt = Db::pdo()->prepare('SELECT ' . self::COLUMNS . ' FROM publications WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{data:string,mime:string}|null
     */
    public static function logo(int $id): ?array
    {
        $stmt = Db::pdo()->prepare('SELECT logo, logo_mime FROM publications WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        if ($row === false || $row['logo'] === null || $row['logo_mime'] === null) {
            return null;
        }
        return ['data' => (string) $row['logo'], 'mime' => (string) $row['logo_mime']];
    }

    /**
     * Validates raw form input. Returns [cleanData, errors].
     *
     * @param array<string,mixed> $in
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $errors = [];

        $clean = [
            'name'            => trim((string) ($in['name'] ?? '')),
            'description'     => trim((string) ($in['description'] ?? '')),
            'periodicity'     => (string) ($in['periodicity'] ?? ''),
            'website'         => trim((string) ($in['website'] ?? '')),
            'is_out_of_print' => !empty($in['is_out_of_print']) ? 1 : 0,
            'is_subscriber'   => !empty($in['is_subscriber']) ? 1 : 0,
        ];

        if ($clean['name'] === '') {
            $errors['name'] = 'Name is required.';
        } elseif (mb_strlen($clean['name']) > 150) {
            $errors['name'] = 'Name must be 150 characters or fewer.';
        }

        if (mb_strlen($clean['description']) > 5000) {
            $errors['description'] = 'Description must be 5000 characters or fewer.';
        }

        if (!in_array($clean['periodicity'], self::PERIODICITIES, true)) {
            $errors['periodicity'] = 'Choose a valid periodicity.';
        }

        if ($clean['website'] !== '') {
            $scheme = strtolower((string) parse_url($clean['website'], PHP_URL_SCHEME));
            if (
                strlen($clean['website']) > 255
                || filter_var($clean['website'], FILTER_VALIDATE_URL) === false
                || !in_array($scheme, ['http', 'https'], true)
            ) {
                $errors['website'] = 'Website must be a valid http or https URL.';
            }
        }

        // Empty optional text is stored as NULL.
        $clean['description'] = $clean['description'] === '' ? null : $clean['description'];
        $clean['website'] = $clean['website'] === '' ? null : $clean['website'];

        return [$clean, $errors];
    }

    /**
     * @param array<string,mixed> $data  Validated data from validate()
     * @param array{data:string,mime:string}|null $logo
     * @return int New publication id
     */
    public static function create(array $data, ?array $logo): int
    {
        $sql = 'INSERT INTO publications
                    (name, description, periodicity, is_out_of_print, website, is_subscriber, logo, logo_mime)
                VALUES
                    (:name, :description, :periodicity, :is_out_of_print, :website, :is_subscriber, :logo, :logo_mime)';
        $stmt = Db::pdo()->prepare($sql);
        $stmt->bindValue(':name', $data['name']);
        $stmt->bindValue(':description', $data['description'], $data['description'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':periodicity', $data['periodicity']);
        $stmt->bindValue(':is_out_of_print', $data['is_out_of_print'], PDO::PARAM_INT);
        $stmt->bindValue(':website', $data['website'], $data['website'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':is_subscriber', $data['is_subscriber'], PDO::PARAM_INT);
        self::bindLogo($stmt, $logo);
        $stmt->execute();

        return (int) Db::pdo()->lastInsertId();
    }

    /**
     * Updates metadata. The logo is replaced only when $logo is not null.
     *
     * @param array<string,mixed> $data
     * @param array{data:string,mime:string}|null $logo
     */
    public static function update(int $id, array $data, ?array $logo): bool
    {
        $set = 'name = :name, description = :description, periodicity = :periodicity,
                is_out_of_print = :is_out_of_print, website = :website, is_subscriber = :is_subscriber';
        if ($logo !== null) {
            $set .= ', logo = :logo, logo_mime = :logo_mime';
        }

        $stmt = Db::pdo()->prepare("UPDATE publications SET {$set} WHERE id = :id");
        $stmt->bindValue(':name', $data['name']);
        $stmt->bindValue(':description', $data['description'], $data['description'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':periodicity', $data['periodicity']);
        $stmt->bindValue(':is_out_of_print', $data['is_out_of_print'], PDO::PARAM_INT);
        $stmt->bindValue(':website', $data['website'], $data['website'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':is_subscriber', $data['is_subscriber'], PDO::PARAM_INT);
        if ($logo !== null) {
            self::bindLogo($stmt, $logo);
        }
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() >= 0;
    }

    /**
     * Deletes a publication. Refuses (RuntimeException) if it still has issues.
     */
    public static function delete(int $id): bool
    {
        $stmt = Db::pdo()->prepare('DELETE FROM publications WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        try {
            $stmt->execute();
        } catch (PDOException $e) {
            // SQLSTATE 23000: integrity constraint (foreign key from issues)
            if ($e->getCode() === '23000') {
                throw new RuntimeException('This publication has issues and cannot be deleted. Remove its issues first.', 0, $e);
            }
            throw $e;
        }
        return $stmt->rowCount() > 0;
    }

    /**
     * @param array{data:string,mime:string}|null $logo
     */
    private static function bindLogo(PDOStatement $stmt, ?array $logo): void
    {
        if ($logo === null) {
            $stmt->bindValue(':logo', null, PDO::PARAM_NULL);
            $stmt->bindValue(':logo_mime', null, PDO::PARAM_NULL);
            return;
        }
        $stmt->bindValue(':logo', $logo['data'], PDO::PARAM_LOB);
        $stmt->bindValue(':logo_mime', $logo['mime']);
    }
}
