<?php
declare(strict_types=1);

final class Layout
{
    public static function head(string $title, string $bodyAttributes = ''): void
    {
        $pageTitle = $title === '' ? 'LS.eu Newsstand' : $title . ' · LS.eu Newsstand';
        echo '<!doctype html><html lang="en"><head>'
            . '<meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
            . '<title>' . htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>';
        require APP_ROOT . '/templates/theme-head.php';
        echo '</head><body' . ($bodyAttributes === '' ? '' : ' ' . $bodyAttributes) . '>';
        require APP_ROOT . '/templates/site-header.php';
        echo '<main class="app-main">';
    }

    public static function foot(): void
    {
        echo '</main></body></html>';
    }
}
