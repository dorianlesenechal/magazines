<?php
declare(strict_types=1);

final class GitHubUpdater
{
    private const API_URL = 'https://api.github.com/repos/dorianlesenechal/magazines/releases/latest';
    private const API_ARCHIVE_PREFIX = '/repos/dorianlesenechal/magazines/zipball/';
    private const MAX_ARCHIVE_BYTES = 100 * 1024 * 1024;
    private const MAX_EXPANDED_BYTES = 250 * 1024 * 1024;
    private const MAX_FILE_BYTES = 25 * 1024 * 1024;
    private const MANAGED_DIRECTORIES = ['database', 'public', 'src', 'templates', 'views'];
    private const MANAGED_FILES = ['.htaccess', 'README.md'];

    /**
     * @return array{tag:string,name:string,url:string,published_at:string,archive_url:string}
     */
    public static function latestRelease(): array
    {
        [$status, $body] = self::request(self::API_URL, null, 1024 * 1024);
        if ($status === 404) {
            throw new RuntimeException('No published GitHub release is available yet.');
        }
        if ($status !== 200) {
            throw new RuntimeException('GitHub could not provide the latest release. Try again later.');
        }

        try {
            $release = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('GitHub returned invalid release information.', 0, $e);
        }

        if (!is_array($release)
            || !is_string($release['tag_name'] ?? null)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/D', $release['tag_name']) !== 1
            || !is_string($release['zipball_url'] ?? null)
            || !is_string($release['html_url'] ?? null)
            || !is_string($release['published_at'] ?? null)) {
            throw new RuntimeException('GitHub returned an incomplete or unsupported release.');
        }

        $archive = parse_url($release['zipball_url']);
        $releasePage = parse_url($release['html_url']);
        if (!is_array($archive)
            || ($archive['scheme'] ?? '') !== 'https'
            || ($archive['host'] ?? '') !== 'api.github.com'
            || !str_starts_with((string) ($archive['path'] ?? ''), self::API_ARCHIVE_PREFIX)
            || isset($archive['user']) || isset($archive['pass']) || isset($archive['query']) || isset($archive['fragment'])
            || !is_array($releasePage)
            || ($releasePage['scheme'] ?? '') !== 'https'
            || ($releasePage['host'] ?? '') !== 'github.com'
            || !str_starts_with((string) ($releasePage['path'] ?? ''), '/dorianlesenechal/magazines/releases/tag/')
            || isset($releasePage['user']) || isset($releasePage['pass'])
            || isset($releasePage['query']) || isset($releasePage['fragment'])) {
            throw new RuntimeException('GitHub returned an unexpected release URL.');
        }

        return [
            'tag' => $release['tag_name'],
            'name' => is_string($release['name'] ?? null) && $release['name'] !== ''
                ? $release['name']
                : $release['tag_name'],
            'url' => $release['html_url'],
            'published_at' => $release['published_at'],
            'archive_url' => $release['zipball_url'],
        ];
    }

    /**
     * Installs the still-latest release, preserving a private copy of managed files.
     * Composer and schema changes are rejected because this updater does not run
     * dependency installation or database migrations.
     */
    public static function installLatest(string $expectedTag): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/D', $expectedTag) !== 1) {
            throw new RuntimeException('The selected release tag is invalid.');
        }

        self::requireExtensions();
        $release = self::latestRelease();
        if (!hash_equals($release['tag'], $expectedTag)) {
            throw new RuntimeException('A newer release is available. Check for updates again before installing.');
        }
        if (Settings::get('github_installed_version', '') === $expectedTag) {
            throw new RuntimeException('This release is already installed.');
        }

        $root = APP_ROOT;
        $storage = $root . '/storage';
        if (!is_writable($root) || !is_dir($storage) || !is_writable($storage)) {
            throw new RuntimeException('The application and storage directories must be writable by PHP to install updates.');
        }

        $lockPath = $storage . '/update.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Another update is already running.');
        }
        @chmod($lockPath, 0600);

        $stage = $root . '/.update-stage-' . bin2hex(random_bytes(12));
        $backup = $storage . '/updates/' . gmdate('Ymd-His') . '-' . $expectedTag . '-' . bin2hex(random_bytes(4));
        $backupCreated = false;
        $installed = false;
        $preserveBackup = false;

        try {
            self::makeDirectory($stage, 0700);
            $archivePath = $stage . '/release.zip';
            [$status] = self::request($release['archive_url'], $archivePath, self::MAX_ARCHIVE_BYTES);
            if ($status !== 200) {
                throw new RuntimeException('GitHub could not download the release archive.');
            }

            $package = $stage . '/package';
            self::makeDirectory($package, 0700);
            self::unpack($archivePath, $package);

            self::makeDirectory(dirname($backup), 0700);
            self::makeDirectory($backup, 0700);
            $backupCreated = true;
            foreach ([...self::MANAGED_DIRECTORIES, ...self::MANAGED_FILES] as $entry) {
                $current = $root . '/' . $entry;
                if (!file_exists($current) || !self::copyTree($current, $backup . '/' . $entry)) {
                    throw new RuntimeException('Could not create a complete private backup. No files were updated.');
                }
            }

            try {
                self::replaceFiles($package, $stage, $release['tag']);
            } catch (UpdateRollbackException $e) {
                $preserveBackup = true;
                throw $e;
            }
            $installed = true;
            return 'storage/updates/' . basename($backup);
        } finally {
            if (!self::removeTree($stage)) {
                error_log('GitHub updater could not fully remove its temporary staging directory.');
            }
            flock($lock, LOCK_UN);
            fclose($lock);
            if (!$installed && $backupCreated && !$preserveBackup) {
                if (!self::removeTree($backup)) {
                    error_log('GitHub updater could not remove a partial backup after a failed update.');
                }
            }
        }
    }

    private static function requireExtensions(): void
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('The PHP cURL extension is required for GitHub updates.');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP Zip extension is required for GitHub updates.');
        }
    }

    /**
     * @return array{0:int,1:string}
     */
    private static function request(string $url, ?string $destination, int $maxBytes): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for GitHub updates.');
        }
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize the GitHub connection.');
        }

        $output = '';
        $written = 0;
        $file = $destination === null ? null : @fopen($destination, 'xb');
        if ($destination !== null && $file === false) {
            curl_close($handle);
            throw new RuntimeException('Could not create a temporary release archive.');
        }

        $options = [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'LS.eu-Newsstand-Updater',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$output, &$written, $file, $maxBytes): int {
                $length = strlen($chunk);
                if ($written + $length > $maxBytes) {
                    return 0;
                }
                if (is_resource($file)) {
                    $count = fwrite($file, $chunk);
                    if ($count !== $length) {
                        return 0;
                    }
                } else {
                    $output .= $chunk;
                }
                $written += $length;
                return $length;
            },
        ];
        // Merged with the + operator, never with ... spread: + keeps the
        // option constants' integer keys as-is on every PHP version, so the
        // protocol options can never land under wrong option ids.
        $options += self::httpsProtocolOptions();
        $optionsSet = curl_setopt_array($handle, $options);
        if (!$optionsSet) {
            curl_close($handle);
            if (is_resource($file)) {
                fclose($file);
                @unlink((string) $destination);
            }
            throw new RuntimeException('Could not configure a secure GitHub connection.');
        }

        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $effectiveUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        curl_close($handle);
        if (is_resource($file)) {
            fclose($file);
        }
        if ($ok === false) {
            if ($destination !== null && is_file($destination)) {
                @unlink($destination);
            }
            throw new RuntimeException('The GitHub request failed or exceeded its size limit.');
        }
        $effectiveHost = parse_url($effectiveUrl, PHP_URL_HOST);
        $allowedHosts = $destination === null
            ? ['api.github.com']
            : ['codeload.github.com', 'github.com'];
        if (!in_array($effectiveHost, $allowedHosts, true)) {
            if ($destination !== null && is_file($destination)) {
                @unlink($destination);
            }
            throw new RuntimeException('GitHub redirected the request to an unexpected host.');
        }

        return [$status, $output];
    }

    /**
     * Builds the protocol-restriction options for a request.
     *
     * curl >= 7.85 / PHP >= 8.3 expose the string-based options, which name
     * https directly. Older builds fall back to the integer masks (available
     * since curl 7.19.4). Every constant is checked with defined() first:
     * reading an undefined constant is a fatal Error in PHP 8+, which would
     * escape the RuntimeException handling and surface as a 500. On a build
     * missing any of these the mask is skipped; requests stay pinned to
     * https:// URLs, the post-redirect host allow-list and full SSL
     * verification still apply.
     *
     * @return array<int, int|string>
     */
    private static function httpsProtocolOptions(): array
    {
        if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            return [
                constant('CURLOPT_PROTOCOLS_STR') => 'https',
                constant('CURLOPT_REDIR_PROTOCOLS_STR') => 'https',
            ];
        }

        if (!defined('CURLOPT_PROTOCOLS')
            || !defined('CURLOPT_REDIR_PROTOCOLS')
            || !defined('CURLPROTO_HTTPS')) {
            return [];
        }

        return [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ];
    }

    private static function unpack(string $archivePath, string $package): void
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('The GitHub release archive is invalid.');
        }

        $rootPrefix = null;
        $seen = [];
        $expandedBytes = 0;
        $found = ['.htaccess' => false, 'README.md' => false, 'composer.json' => false, 'database/schema.sql' => false];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $stat = $zip->statIndex($i);
                if (!is_string($name) || !is_array($stat) || $name === ''
                    || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')) {
                    throw new RuntimeException('The release archive contains an unsafe path.');
                }

                $isDirectory = str_ends_with($name, '/');
                $path = $isDirectory ? substr($name, 0, -1) : $name;
                $parts = explode('/', $path);
                if (in_array('', $parts, true) || in_array('.', $parts, true) || in_array('..', $parts, true)) {
                    throw new RuntimeException('The release archive contains an unsafe path.');
                }

                $attributes = 0;
                $system = 0;
                if ($zip->getExternalAttributesIndex($i, $system, $attributes)
                    && $system === ZipArchive::OPSYS_UNIX
                    && (($attributes >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException('The release archive contains a symbolic link.');
                }

                $prefix = array_shift($parts);
                if (!is_string($prefix) || preg_match('/^[A-Za-z0-9_.-]+$/D', $prefix) !== 1) {
                    throw new RuntimeException('The release archive has an invalid root directory.');
                }
                if ($rootPrefix === null) {
                    $rootPrefix = $prefix;
                } elseif (!hash_equals($rootPrefix, $prefix)) {
                    throw new RuntimeException('The release archive contains multiple project roots.');
                }
                if ($parts === [] || $isDirectory) {
                    continue;
                }

                $relative = implode('/', $parts);
                if (isset($seen[$relative])) {
                    throw new RuntimeException('The release archive contains duplicate paths.');
                }
                $seen[$relative] = true;
                $size = (int) ($stat['size'] ?? -1);
                if ($size < 0 || $size > self::MAX_FILE_BYTES) {
                    throw new RuntimeException('The release archive contains a file that is too large.');
                }

                if ($relative === 'composer.json' || $relative === 'composer.lock') {
                    $contents = self::readEntry($zip, $name, $size);
                    $local = APP_ROOT . '/' . $relative;
                    $localHash = is_file($local) ? hash_file('sha256', $local) : false;
                    if (!is_string($localHash) || !hash_equals($localHash, hash('sha256', $contents))) {
                        throw new RuntimeException('This release changes Composer dependencies. Update with Composer manually instead.');
                    }
                    if ($relative === 'composer.json') {
                        $found['composer.json'] = true;
                    }
                    continue;
                }

                if ($relative === 'database/schema.sql') {
                    $contents = self::readEntry($zip, $name, $size);
                    $local = APP_ROOT . '/database/schema.sql';
                    $localHash = is_file($local) ? hash_file('sha256', $local) : false;
                    if (!is_string($localHash) || !hash_equals($localHash, hash('sha256', $contents))) {
                        throw new RuntimeException('This release changes the database schema. Apply its migration manually instead.');
                    }
                    $found['database/schema.sql'] = true;
                }

                if (!in_array($parts[0], self::MANAGED_DIRECTORIES, true)
                    && !in_array($relative, self::MANAGED_FILES, true)) {
                    continue;
                }

                $expandedBytes += $size;
                if ($expandedBytes > self::MAX_EXPANDED_BYTES) {
                    throw new RuntimeException('The expanded release archive is too large.');
                }

                $target = $package . '/' . $relative;
                self::makeDirectory(dirname($target), 0755);
                $input = $zip->getStream($name);
                $output = @fopen($target, 'xb');
                if ($input === false || $output === false) {
                    if (is_resource($input)) {
                        fclose($input);
                    }
                    if (is_resource($output)) {
                        fclose($output);
                    }
                    throw new RuntimeException('Could not stage a release file.');
                }
                $copied = stream_copy_to_stream($input, $output, $size + 1);
                fclose($input);
                fclose($output);
                if ($copied !== $size) {
                    throw new RuntimeException('The release archive contains a corrupt file.');
                }
                @chmod($target, 0644);

                if (isset($found[$relative])) {
                    $found[$relative] = true;
                }
            }
        } finally {
            $zip->close();
        }

        foreach (self::MANAGED_DIRECTORIES as $directory) {
            if (!is_dir($package . '/' . $directory)) {
                throw new RuntimeException('The release archive is missing required application files.');
            }
        }
        if (in_array(false, $found, true)) {
            throw new RuntimeException('The release archive is missing required project files.');
        }
    }

    private static function readEntry(ZipArchive $zip, string $name, int $size): string
    {
        $stream = $zip->getStream($name);
        if ($stream === false) {
            throw new RuntimeException('Could not read the release manifest.');
        }
        $contents = stream_get_contents($stream, $size + 1);
        fclose($stream);
        if (!is_string($contents) || strlen($contents) !== $size) {
            throw new RuntimeException('The release archive contains a corrupt manifest.');
        }
        return $contents;
    }

    /**
     * @param list<string> $paths
     */
    private static function replaceFiles(string $package, string $stage, string $tag): void
    {
        $targets = [...self::MANAGED_DIRECTORIES, ...self::MANAGED_FILES];
        $oldDirectory = $stage . '/old';
        self::makeDirectory($oldDirectory, 0700);
        self::makeDirectory($stage . '/failed', 0700);
        $changed = [];

        try {
            foreach ($targets as $relative) {
                $target = APP_ROOT . '/' . $relative;
                $old = $oldDirectory . '/' . $relative;
                self::makeDirectory(dirname($old), 0700);
                if (!@rename($target, $old)) {
                    throw new RuntimeException('Could not replace the application files. No further files were changed.');
                }
                $changed[] = ['target' => $target, 'old' => $old, 'new_installed' => false];

                if (!@rename($package . '/' . $relative, $target)) {
                    throw new RuntimeException('Could not install the staged release files.');
                }
                $changed[array_key_last($changed)]['new_installed'] = true;
            }

            Settings::set('github_installed_version', $tag);
        } catch (Throwable $failure) {
            $rollbackFailed = false;
            foreach (array_reverse($changed) as $entry) {
                if ($entry['new_installed'] && file_exists($entry['target'])) {
                    $failedPath = $stage . '/failed/' . basename($entry['target']);
                    if (!@rename($entry['target'], $failedPath)) {
                        $rollbackFailed = true;
                    }
                }
                if (file_exists($entry['old']) && !@rename($entry['old'], $entry['target'])) {
                    $rollbackFailed = true;
                }
            }

            if ($rollbackFailed) {
                throw new UpdateRollbackException('The update failed and automatic rollback was incomplete. A private backup remains in storage/updates.', 0, $failure);
            }

            throw new RuntimeException('The update failed. The previous application files were restored.', 0, $failure);
        }
    }

    private static function makeDirectory(string $path, int $mode): void
    {
        if (is_dir($path)) {
            return;
        }
        if (!@mkdir($path, $mode, true) && !is_dir($path)) {
            throw new RuntimeException('Could not create a required update directory.');
        }
    }

    private static function copyTree(string $source, string $destination): bool
    {
        if (is_link($source)) {
            return false;
        }
        if (is_dir($source)) {
            if (!@mkdir($destination, 0700, true) && !is_dir($destination)) {
                return false;
            }
            foreach (scandir($source) ?: [] as $child) {
                if ($child === '.' || $child === '..') {
                    continue;
                }
                if (!self::copyTree($source . '/' . $child, $destination . '/' . $child)) {
                    return false;
                }
            }
            return true;
        }

        if (!is_file($source) || !@copy($source, $destination)) {
            return false;
        }
        $mode = fileperms($source);
        if (is_int($mode)) {
            @chmod($destination, $mode & 0777);
        }
        return true;
    }

    private static function removeTree(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        $success = true;
        foreach (scandir($path) ?: [] as $child) {
            if ($child !== '.' && $child !== '..') {
                $success = self::removeTree($path . '/' . $child) && $success;
            }
        }

        return @rmdir($path) && $success;
    }
}

final class UpdateRollbackException extends RuntimeException
{
}
