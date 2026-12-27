<?php

declare(strict_types=1);

/**
 * First-run installer for the database schema, application configuration,
 * and initial administrator account.
 */
final class Installer
{
    private const REQUIRED_TABLES = [
        'users',
        'publications',
        'issues',
        'user_issue_state',
        'settings',
        'password_resets',
        'reset_requests',
        'login_failures',
    ];

    private static ?bool $setupNeeded = null;

    private function __construct()
    {
    }

    public static function redirectIfNeeded(): void
    {
        if (self::needsSetup()) {
            header('Location: ' . self::setupUrl(), true, 302);
            exit;
        }
    }

    public static function needsSetup(): bool
    {
        if (self::$setupNeeded !== null) {
            return self::$setupNeeded;
        }

        $config = self::readConfig();
        if (!self::hasValidConfig($config)) {
            return self::$setupNeeded = true;
        }

        try {
            $pdo = self::connect($config);
            $placeholders = implode(',', array_fill(0, count(self::REQUIRED_TABLES), '?'));
            $tables = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name IN (' . $placeholders . ')'
            );
            $tables->execute(self::REQUIRED_TABLES);
            if ((int) $tables->fetchColumn() !== count(self::REQUIRED_TABLES)) {
                return self::$setupNeeded = true;
            }

            $admin = $pdo->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
            return self::$setupNeeded = ($admin === false);
        } catch (Throwable) {
            return self::$setupNeeded = true;
        }
    }

    /** @return array<string, string> */
    public static function readConfig(): array
    {
        $path = dirname(__DIR__) . '/.env';
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key === '') {
                continue;
            }

            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'")
                && $value[0] === $value[strlen($value) - 1]) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }

        return $values;
    }

    public static function setupUrl(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $directory = dirname($script);
        if (in_array(basename($directory), ['admin', 'api'], true)) {
            $directory = dirname($directory);
        }

        $prefix = $directory === '/' || $directory === '.' ? '' : '/' . trim($directory, '/');
        return $prefix . '/setup.php';
    }

    public static function loginUrl(?string $baseUrl = null): string
    {
        $path = $baseUrl === null ? '' : (string) (parse_url($baseUrl, PHP_URL_PATH) ?: '');
        return rtrim($path, '/') . '/login.php';
    }

    public static function suggestedBaseUrl(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $host) !== 1) {
            $host = 'localhost';
        }

        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/setup.php'));
        $path = dirname($script);
        if ($path === '.' || $path === '/') {
            $path = '';
        } else {
            $path = '/' . trim($path, '/');
        }

        return ($https ? 'https://' : 'http://') . $host . $path;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function install(array $input): void
    {
        $oldConfig = self::readConfig();
        $host = trim(self::input($input, 'db_host'));
        $portText = trim(self::input($input, 'db_port'));
        $database = trim(self::input($input, 'db_name'));
        $username = trim(self::input($input, 'db_user'));
        $password = self::input($input, 'db_password');
        $baseUrl = rtrim(trim(self::input($input, 'app_base_url')), '/');
        $adminName = trim(self::input($input, 'username'));
        $adminEmail = strtolower(trim(self::input($input, 'email')));
        $adminPassword = self::input($input, 'password');
        $passwordConfirm = self::input($input, 'password_confirm');

        if ($host === '' || preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
            throw new RuntimeException('Enter a valid database host name.');
        }
        $port = filter_var($portText, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            throw new RuntimeException('Enter a valid database port.');
        }
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $database) !== 1) {
            throw new RuntimeException('Enter a valid database name.');
        }
        if ($username === '' || str_contains($username, "\n") || str_contains($username, "\r")
            || str_contains($password, "\n") || str_contains($password, "\r")) {
            throw new RuntimeException('Enter valid database credentials.');
        }
        if (!self::isValidBaseUrl($baseUrl)) {
            throw new RuntimeException('Enter a complete site URL using http or https, without a query or fragment.');
        }
        if (preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $adminName) !== 1) {
            throw new RuntimeException('Username must be 3 to 32 letters, numbers, dots, underscores, or hyphens.');
        }
        if (strlen($adminEmail) > 254 || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Enter a valid administrator email address.');
        }
        if (strlen($adminPassword) < 12 || strlen($adminPassword) > 72) {
            throw new RuntimeException('Administrator password must be between 12 and 72 bytes.');
        }
        if (!hash_equals($adminPassword, $passwordConfirm)) {
            throw new RuntimeException('The administrator passwords do not match.');
        }

        $config = [
            'DB_HOST' => $host,
            'DB_PORT' => (string) $port,
            'DB_NAME' => $database,
            'DB_USER' => $username,
            'DB_PASSWORD' => $password,
        ];

        try {
            $pdo = self::connectWithDatabaseCreation($config);
        } catch (Throwable $e) {
            throw new RuntimeException('Could not connect to the database. Verify the host, credentials, and database permissions.', 0, $e);
        }

        try {
            self::installSchema($pdo);
        } catch (Throwable $e) {
            throw new RuntimeException('The database connection worked, but the schema could not be installed. Check that this database user can create tables.', 0, $e);
        }

        try {
            self::createFirstAdmin($pdo, $adminName, $adminEmail, $adminPassword);
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuntimeException('The schema is ready, but the initial administrator could not be created.', 0, $e);
        }

        $key = $oldConfig['APP_KEY'] ?? '';
        $decodedKey = base64_decode($key, true);
        if ($decodedKey === false || strlen($decodedKey) !== 32) {
            $key = base64_encode(random_bytes(32));
        }

        $appConfig = [
            'DB_HOST' => $host,
            'DB_PORT' => (string) $port,
            'DB_NAME' => $database,
            'DB_USER' => $username,
            'DB_PASSWORD' => $password,
            'APP_KEY' => $key,
            'APP_BASE_URL' => $baseUrl,
            'GS_ENABLED' => $oldConfig['GS_ENABLED'] ?? 'false',
            'GS_BINARY' => $oldConfig['GS_BINARY'] ?? 'gs',
            'UPLOAD_MAX_MB' => $oldConfig['UPLOAD_MAX_MB'] ?? '100',
        ];

        self::writeConfig($appConfig);
        self::$setupNeeded = false;
    }

    /**
     * @param array<string, string> $config
     */
    private static function hasValidConfig(array $config): bool
    {
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'APP_KEY', 'APP_BASE_URL'] as $key) {
            if (!isset($config[$key]) || trim($config[$key]) === '') {
                return false;
            }
        }

        if (preg_match('/^[A-Za-z0-9.-]+$/', $config['DB_HOST']) !== 1
            || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $config['DB_NAME']) !== 1
            || !self::isValidBaseUrl($config['APP_BASE_URL'])) {
            return false;
        }

        $key = base64_decode($config['APP_KEY'], true);
        return $key !== false && strlen($key) === 32;
    }

    private static function isValidBaseUrl(string $url): bool
    {
        try {
            $parts = parse_url($url);
        } catch (ValueError) {
            return false;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
    }

    /**
     * @param array<string, string> $config
     */
    private static function connect(array $config): PDO
    {
        $port = $config['DB_PORT'] ?? '3306';
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['DB_HOST'],
            $port,
            $config['DB_NAME']
        );

        return new PDO($dsn, $config['DB_USER'], $config['DB_PASSWORD'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /**
     * @param array<string, string> $config
     */
    private static function connectWithDatabaseCreation(array $config): PDO
    {
        $port = $config['DB_PORT'];
        $server = new PDO(
            sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $config['DB_HOST'], $port),
            $config['DB_USER'],
            $config['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        try {
            $server->exec(
                'CREATE DATABASE IF NOT EXISTS `' . $config['DB_NAME']
                . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
            );
        } catch (PDOException) {
            // Shared-hosting accounts may access an existing database but not create databases.
        }

        return self::connect($config);
    }

    private static function installSchema(PDO $pdo): void
    {
        $schemaPath = dirname(__DIR__) . '/database/schema.sql';
        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('Could not read the database schema.');
        }

        $schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
        foreach (explode(';', $schema) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            $statement = preg_replace(
                '/^CREATE\s+TABLE\s+/i',
                'CREATE TABLE IF NOT EXISTS ',
                $statement,
                1
            ) ?? $statement;
            $pdo->exec($statement);
        }
    }

    private static function createFirstAdmin(PDO $pdo, string $username, string $email, string $password): void
    {
        $lockName = 'magazine_reader_initial_setup';
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Setup is already running. Wait a moment and try again.');
        }

        try {
            $pdo->beginTransaction();

            $adminExists = $pdo->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() !== false;
            $userExists = $pdo->query('SELECT 1 FROM users LIMIT 1')->fetchColumn() !== false;

            if (!$adminExists && $userExists) {
                throw new RuntimeException('This database already contains users but no administrator. Setup stopped to avoid changing existing accounts.');
            }

            if (!$adminExists) {
                $insert = $pdo->prepare(
                    "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'admin')"
                );
                $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);

                $setting = $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)');
                $setting->execute(['site_admin_email', $email]);
            }

            $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)')
                ->execute(['registration_enabled', '0']);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    /**
     * @param array<string, string> $config
     */
    private static function writeConfig(array $config): void
    {
        foreach ($config as $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new RuntimeException('Configuration values cannot contain line breaks.');
            }
        }

        $contents = "# Generated by the first-run setup page. Keep this file outside the web root.\n";
        foreach ($config as $key => $value) {
            $contents .= $key . '=' . ($key === 'DB_PASSWORD' ? '"' . $value . '"' : $value) . "\n";
        }

        $root = dirname(__DIR__);
        $temporary = tempnam($root, '.env-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create the configuration file. Check project directory permissions.');
        }

        try {
            $written = file_put_contents($temporary, $contents, LOCK_EX);
            if ($written !== strlen($contents) || !chmod($temporary, 0600)
                || !rename($temporary, $root . '/.env')) {
                throw new RuntimeException('Could not save .env. Check project directory permissions.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** @param array<string, mixed> $input */
    private static function input(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }
}
