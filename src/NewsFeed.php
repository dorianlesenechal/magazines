<?php

declare(strict_types=1);

/**
 * "Latest news" feed for the home page.
 *
 * Fetches the RSS/Atom URL configured in the Administration tab of the
 * settings (news_feed_url), caches the latest entries in
 * storage/news-feed.json and exposes them to the home view. Refreshes are
 * triggered at sign-in (public/login.php) and never happen more than once
 * an hour; the home page only bootstraps a cache that does not exist yet,
 * so ordinary page views never hit the network.
 */
final class NewsFeed
{
    /** A refresh may not happen more often than this (seconds). */
    public const REFRESH_INTERVAL = 3600;

    /** Entries kept per refresh — the home row shows all of them. */
    public const MAX_ENTRIES = 20;

    private const CACHE_FILE = 'news-feed.json';

    /** Hard cap on the downloaded feed document (bytes). */
    private const MAX_BODY_BYTES = 5242880;

    private const CONNECT_TIMEOUT = 5;
    private const TOTAL_TIMEOUT = 12;

    /** Yahoo media RSS namespace (<media:content>, <media:thumbnail>). */
    private const MEDIA_NS = 'http://search.yahoo.com/mrss/';

    /** The configured feed URL ('' when unset). */
    public static function feedUrl(): string
    {
        return trim((string) Settings::get('news_feed_url', ''));
    }

    /** Cached entries, newest first — [] when nothing has been fetched. */
    public static function entries(): array
    {
        return self::readCache()['entries'];
    }

    /**
     * Refreshes the cache when due: no cache yet, the cache is older than
     * REFRESH_INTERVAL, or the configured URL changed since the last fetch.
     * Called at sign-in; never throws and is capped by short timeouts and
     * a size limit so it cannot stall the request for long.
     */
    public static function refreshIfDue(): bool
    {
        $url = self::feedUrl();
        if ($url === '') {
            return false;
        }

        $cache = self::readCache();
        $fetchedAt = (int) $cache['fetched_at'];
        $stale = $fetchedAt <= 0
            || (time() - $fetchedAt) >= self::REFRESH_INTERVAL
            || $cache['feed_url'] !== $url;

        return $stale ? self::refresh($url, $cache) : false;
    }

    /**
     * Home-page bootstrap: fetches only when there is no cache file at all
     * (fresh install, or the URL just changed and invalidate() dropped it).
     * An existing cache — even an empty one — is left alone, so ordinary
     * page views never trigger a network call; periodic refreshes belong
     * to refreshIfDue(), which runs at sign-in.
     */
    public static function ensureCache(): void
    {
        if (self::feedUrl() === '' || is_file(self::cachePath())) {
            return;
        }
        self::refreshIfDue();
    }

    /** Drops the cache (called when the configured URL changes). */
    public static function invalidate(): void
    {
        $path = self::cachePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** Absolute path of the JSON cache file (under storage/, not served). */
    public static function cachePath(): string
    {
        if (defined('APP_STORAGE')) {
            return APP_STORAGE . '/' . self::CACHE_FILE;
        }
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);

        return $root . '/storage/' . self::CACHE_FILE;
    }
    /**
     * Fetches, parses and caches one feed. A failed or empty parse keeps
     * the previous entries — but only when the URL did not change — yet
     * still stamps fetched_at, so an outage is not retried before the hour
     * is up and the home page never retries on every view.
     *
     * @param array{fetched_at: int, feed_url: string, entries: list<array<string, string>>} $cache
     */
    private static function refresh(string $url, array $cache): bool
    {
        $body = self::fetch($url);
        $entries = $body === null ? [] : self::parseFeed($body);

        if ($entries === []) {
            error_log('[news] feed refresh yielded no entries for ' . $url
                . ($body === null ? ' (fetch error)' : ' (no parsable entries)'));
        }

        $keep = $cache['feed_url'] === $url ? $cache['entries'] : [];

        self::writeCache([
            'fetched_at' => time(),
            'feed_url'   => $url,
            'entries'    => $entries !== [] ? $entries : $keep,
        ]);

        return $entries !== [];
    }

    /**
     * Downloads a feed body with cURL. Returns null on any failure: a
     * non-http(s) scheme, a network error, a non-2xx status or a body over
     * MAX_BODY_BYTES (the write callback aborts the transfer mid-stream).
     */
    private static function fetch(string $url): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $body = '';
        $received = 0;
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => self::TOTAL_TIMEOUT,
            CURLOPT_USERAGENT => 'LS.eu-Newsstand/1.0 (+feed reader)',
            CURLOPT_HTTPHEADER => [
                'Accept: application/rss+xml, application/atom+xml, application/xml, text/xml, */*;q=0.5',
            ],
            CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body, &$received) {
                $received += strlen($chunk);
                if ($received > self::MAX_BODY_BYTES) {
                    return false;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        // No curl_close(): a no-op since PHP 8.0 (the app requires >= 8.2)
        // and deprecated on PHP 8.5+; handles free themselves.

        if ($ok === false || $status < 200 || $status >= 300 || $body === '') {
            return null;
        }

        return $body;
    }
    /**
     * Parses an RSS 2.0 / RSS 1.0 / Atom document into cache entries. Pure
     * (no I/O, no settings) so the test suite can feed it fixtures. Entries
     * are sorted by their publication date (newest first) when the feed
     * provides one, then capped at MAX_ENTRIES.
     *
     * @return list<array{title: string, link: string, abstract: string, site: string, image: string}>
     */
    public static function parseFeed(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            return [];
        }

        // RSS 2.0 / RSS 1.0 use <item>, Atom uses <entry>; querying both
        // roots keeps the parser independent of the document shape. The
        // local-name() match matters for Atom: its default namespace makes
        // a plain //entry XPath — which is namespace-aware — match nothing.
        $nodes = $doc->xpath('//*[local-name()="item"]');
        if ($nodes === false || $nodes === []) {
            $nodes = $doc->xpath('//*[local-name()="entry"]');
        }
        if ($nodes === false) {
            return [];
        }

        $rows = [];
        foreach ($nodes as $index => $node) {
            if (!$node instanceof SimpleXMLElement) {
                continue;
            }
            $entry = self::parseEntry($node);
            if ($entry !== null) {
                $rows[] = ['ts' => self::entryTimestamp($node), 'index' => $index, 'entry' => $entry];
            }
        }

        // Feeds are usually newest-first already, but not always; entries
        // without a usable date (ts = 0) sink to the end, document order
        // breaks ties.
        usort($rows, static fn(array $a, array $b): int => ($b['ts'] <=> $a['ts']) ?: ($a['index'] <=> $b['index']));

        return array_map(
            static fn(array $row): array => $row['entry'],
            array_slice($rows, 0, self::MAX_ENTRIES)
        );
    }

    /** Best-effort publication timestamp of an <item>/<entry> (0 = none). */
    private static function entryTimestamp(SimpleXMLElement $node): int
    {
        foreach (['pubDate', 'published', 'updated', 'date'] as $field) {
            $raw = trim((string) ($node->{$field} ?? ''));
            if ($raw === '') {
                continue;
            }
            $ts = strtotime($raw);
            if ($ts !== false) {
                return $ts;
            }
        }

        return 0;
    }

    /**
     * One <item>/<entry> → cache entry, or null when it has no usable title
     * or link — a card needs somewhere to go and something to say.
     */
    private static function parseEntry(SimpleXMLElement $node): ?array
    {
        $title = mb_substr(self::oneLine(self::decodeEntities((string) $node->title)), 0, 300);
        $link = self::entryLink($node);
        if ($title === '' || $link === '') {
            return null;
        }

        // Abstract: RSS <description>, Atom <summary> then <content>. The
        // raw HTML is kept aside because the cover-image scan needs it.
        // Entity references are decoded first: CDATA-wrapped descriptions
        // (and twice-escaped ones) reach the parser as literal "&#233;"
        // text that would show on the card, and decoding lets strip_tags
        // remove markup the feed escaped.
        $rawAbstract = '';
        foreach (['description', 'summary', 'content'] as $field) {
            if (!isset($node->{$field})) {
                continue;
            }
            $raw = (string) $node->{$field};
            if (trim($raw) !== '') {
                $rawAbstract = self::decodeEntities($raw);
                break;
            }
        }

        $host = (string) parse_url($link, PHP_URL_HOST);

        return [
            'title'    => $title,
            'link'     => $link,
            'abstract' => mb_substr(self::oneLine(strip_tags($rawAbstract)), 0, 500),
            'site'     => (string) preg_replace('/^www\./i', '', $host),
            'image'    => self::entryImage($node, $rawAbstract),
        ];
    }
    /**
     * Entry link: RSS <link>https://…</link> carries the URL as element
     * text; Atom <link rel="…" href="…"> may carry several, of which
     * rel="alternate" (or the first rel-less one) is the article URL.
     */
    private static function entryLink(SimpleXMLElement $node): string
    {
        $text = '';
        $first = '';
        foreach ($node->link as $linkNode) {
            $rel = strtolower(trim((string) ($linkNode['rel'] ?? '')));
            $href = self::safeUrl(trim((string) ($linkNode['href'] ?? '')));
            if ($href !== '' && in_array($rel, ['', 'alternate'], true)) {
                if ($rel === 'alternate') {
                    return $href;
                }
                if ($first === '') {
                    $first = $href;
                }
            }
            if ($text === '' && !isset($linkNode['href'])) {
                $text = trim((string) $linkNode);
            }
        }

        return $text !== '' ? self::safeUrl($text) : $first;
    }

    /** Collapses whitespace — feed text arrives with newlines and indent. */
    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Decodes HTML entity references the XML parser leaves literal: CDATA
     * sections are character data, and a twice-escaped description hands
     * back "&lt;p&gt;"-style text. Decoding before strip_tags/oneLine keeps
     * the card showing the characters the feed meant, never the references.
     */
    private static function decodeEntities(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Cover image of an entry, in the order feeds commonly provide it:
     * <enclosure> (RSS), <media:content>/<media:thumbnail> (media RSS),
     * then the first <img> inside the description/content HTML. '' when
     * none — the card then falls back to its placeholder cover.
     */
    private static function entryImage(SimpleXMLElement $node, string $rawHtml): string
    {
        foreach ($node->enclosure as $enclosure) {
            $type = strtolower((string) ($enclosure['type'] ?? ''));
            if ($type !== '' && !str_starts_with($type, 'image/')) {
                continue; // an audio/video attachment, not a cover
            }
            $url = self::safeUrl(trim((string) ($enclosure['url'] ?? '')));
            if ($url !== '') {
                return $url;
            }
        }

        // <media:*> children only resolve when the feed declares the
        // namespace; feeds without it simply yield nothing here. Attribute
        // access goes through attributes(): direct $node['attr'] offsets do
        // not resolve on elements reached through the namespace container.
        $media = $node->children(self::MEDIA_NS);
        foreach (['content', 'thumbnail'] as $tag) {
            foreach ($media->{$tag} as $mediaNode) {
                $attributes = $mediaNode->attributes();
                $medium = strtolower((string) ($attributes['medium'] ?? ''));
                $url = self::safeUrl(trim((string) ($attributes['url'] ?? '')));
                if ($url !== '' && ($medium === '' || $medium === 'image')) {
                    return $url;
                }
            }
        }

        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $rawHtml, $match) === 1) {
            $url = self::safeUrl($match[1]);
            if ($url !== '') {
                return $url;
            }
        }

        return '';
    }

    /**
     * Normalises a feed URL: protocol-relative URLs become https, anything
     * that is not a plain absolute http(s) URL is rejected — so a crafted
     * feed cannot inject javascript: or data: into an href or src.
     */
    private static function safeUrl(string $url): string
    {
        $url = trim($url);
        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        }
        if (preg_match('#^https?://#i', $url) !== 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        return $url;
    }
    /**
     * Reads and sanitises the cache. A corrupt file is dropped so the next
     * refresh bootstraps again; entries with a missing title or an unsafe
     * link are filtered out even though the view escapes all output.
     *
     * @return array{fetched_at: int, feed_url: string, entries: list<array<string, string>>}
     */
    private static function readCache(): array
    {
        $path = self::cachePath();
        if (!is_file($path)) {
            return self::emptyCache();
        }

        $raw = @file_get_contents($path);
        $cache = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($cache)) {
            @unlink($path);

            return self::emptyCache();
        }

        $entries = [];
        foreach ((array) ($cache['entries'] ?? []) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $link = self::safeUrl((string) ($entry['link'] ?? ''));
            // Decoded here as well: caches written before the parser decoded
            // entities still hold literal "&#233;" text, and a read repairs
            // them without waiting for the next feed refresh.
            $title = self::oneLine(self::decodeEntities((string) ($entry['title'] ?? '')));
            if ($link === '' || $title === '') {
                continue;
            }
            $entries[] = [
                'title'    => mb_substr($title, 0, 300),
                'link'     => $link,
                'abstract' => mb_substr(self::oneLine(self::decodeEntities((string) ($entry['abstract'] ?? ''))), 0, 500),
                'site'     => self::oneLine((string) ($entry['site'] ?? '')),
                'image'    => self::safeUrl((string) ($entry['image'] ?? '')),
            ];
        }

        return [
            'fetched_at' => (int) ($cache['fetched_at'] ?? 0),
            'feed_url'   => (string) ($cache['feed_url'] ?? ''),
            'entries'    => array_slice($entries, 0, self::MAX_ENTRIES),
        ];
    }

    /** @return array{fetched_at: int, feed_url: string, entries: list<array<string, string>>} */
    private static function emptyCache(): array
    {
        return ['fetched_at' => 0, 'feed_url' => '', 'entries' => []];
    }

    /**
     * Atomically writes the cache (temp file + rename). Silently no-ops
     * when storage is not writable — the row then simply stays empty.
     *
     * @param array{fetched_at: int, feed_url: string, entries: list<array<string, string>>} $cache
     */
    private static function writeCache(array $cache): void
    {
        $path = self::cachePath();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }

        $json = json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return;
        }

        $tmp = $path . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) !== false && !@rename($tmp, $path)) {
            @unlink($tmp);
        }
    }
}