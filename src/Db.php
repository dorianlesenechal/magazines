<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * PDO singleton for MariaDB.
 */
final class Db
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    /**
     * Returns the shared PDO connection, creating it on first use.
     */
    public static function pdo(): PDO
    {
        if (self::$instance === null) {
            $host = (string) Env::get('DB_HOST', '127.0.0.1');
            $port = (string) Env::get('DB_PORT', '3306');
            $name = (string) Env::get('DB_NAME', '');
            $user = (string) Env::get('DB_USER', '');
            $pass = (string) Env::get('DB_PASS', '');

            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $host,
                $port,
                $name
            );

            self::$instance = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }

        return self::$instance;
    }
}
