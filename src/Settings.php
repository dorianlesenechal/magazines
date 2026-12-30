<?php

declare(strict_types=1);

/**
 * Key/value application settings stored in the `settings` table.
 */
final class Settings
{
    /**
     * Builds the settings key of a per-user preference. User-scoped rows
     * ("user:<id>:<name>") never collide with the global keys read by the
     * mailer, auth and the updater, so both can live in one table.
     */
    public static function userKey(int $userId, string $name): string
    {
        return 'user:' . $userId . ':' . $name;
    }

    /**
     * Returns the value for a key, or the default when absent.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $stmt = Db::pdo()->prepare('SELECT `value` FROM `settings` WHERE `key` = :key LIMIT 1');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    /**
     * Inserts or updates a setting.
     */
    public static function set(string $key, string $value): void
    {
        $stmt = Db::pdo()->prepare(
            'INSERT INTO `settings` (`key`, `value`) VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
        );
        $stmt->execute([':key' => $key, ':value' => $value]);
    }

    /**
     * Returns all settings as an associative array.
     *
     * @return array<string, string>
     */
    public static function getAll(): array
    {
        $rows = Db::pdo()->query('SELECT `key`, `value` FROM `settings`')->fetchAll();

        $settings = [];
        foreach ($rows as $row) {
            $settings[(string) $row['key']] = (string) $row['value'];
        }

        return $settings;
    }
}
