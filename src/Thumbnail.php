<?php

declare(strict_types=1);

namespace App;

/**
 * Generates a JPEG thumbnail of the first page of a PDF via Ghostscript.
 * Every failure returns null; nothing is thrown to the caller.
 */
final class Thumbnail
{
    private const TIMEOUT_SECONDS = 20;
    private const RESOLUTION_DPI = 72;
    private const JPEG_QUALITY = 80;
    private const THUMB_WIDTH = 400;

    /**
     * Renders page 1 of the PDF and resizes it into $outDir.
     * Returns the absolute path of the thumbnail, or null on any failure.
     */
    public static function generate(string $pdfPath, string $outDir): ?string
    {
        $tmp = null;
        $final = null;

        try {
            if (!self::isEnabled()) {
                return null;
            }

            if (!is_file($pdfPath) || !is_readable($pdfPath)) {
                return null;
            }

            if (!is_dir($outDir) || !is_writable($outDir)) {
                return null;
            }

            $name = bin2hex(random_bytes(16));
            $tmp = $outDir . DIRECTORY_SEPARATOR . $name . '.tmp.jpg';
            $final = $outDir . DIRECTORY_SEPARATOR . $name . '.jpg';

            // "exec" makes the shell replace itself with gs, so a timeout kill reaches gs directly.
            $command = 'exec ' . escapeshellarg(Env::get('GS_BINARY', 'gs'))
                . ' -dSAFER -dBATCH -dNOPAUSE -dQUIET'
                . ' -sDEVICE=jpeg'
                . ' -dFirstPage=1 -dLastPage=1'
                . ' -r' . self::RESOLUTION_DPI
                . ' -dJPEGQ=' . self::JPEG_QUALITY
                . ' -sOutputFile=' . escapeshellarg($tmp)
                . ' ' . escapeshellarg($pdfPath);

            if (!self::runWithTimeout($command, self::TIMEOUT_SECONDS)) {
                self::remove($tmp);
                return null;
            }

            if (!is_file($tmp) || filesize($tmp) === 0) {
                self::remove($tmp);
                return null;
            }

            $ok = Images::resize($tmp, $final, self::THUMB_WIDTH);
            self::remove($tmp);

            if (!$ok || !is_file($final)) {
                self::remove($final);
                return null;
            }

            return $final;
        } catch (\Throwable) {
            if ($tmp !== null) {
                self::remove($tmp);
            }
            if ($final !== null) {
                self::remove($final);
            }
            return null;
        }
    }

    /**
     * Checks that the Ghostscript binary runs and reports a version (gs -v).
     */
    public static function gsAvailable(): bool
    {
        try {
            $command = escapeshellarg(Env::get('GS_BINARY', 'gs')) . ' -v';
            $output = [];
            $exitCode = 1;

            exec($command . ' 2>&1', $output, $exitCode);

            return $exitCode === 0 && trim(implode("\n", $output)) !== '';
        } catch (\Throwable) {
            return false;
        }
    }

    private static function isEnabled(): bool
    {
        return filter_var(Env::get('GS_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Runs a shell command with proc_open and kills it after $seconds.
     * Returns true only on exit code 0 within the time limit.
     */
    private static function runWithTimeout(string $command, int $seconds): bool
    {
        $spec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = [];
        $process = proc_open($command, $spec, $pipes);

        if (!is_resource($process)) {
            return false;
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $deadline = microtime(true) + $seconds;
        $exitCode = -1;

        while (true) {
            // Drain output so the child never blocks on a full pipe.
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);

            $status = proc_get_status($process);

            if (!$status['running']) {
                $exitCode = $status['exitcode'];
                break;
            }

            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                return false;
            }

            usleep(50000);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return $exitCode === 0;
    }

    private static function remove(?string $path): void
    {
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }
}
