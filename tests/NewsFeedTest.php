<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NewsFeedTest extends TestCase
{
    public function testParsesRssItemsNewestFirstWithEnclosureImage(): void
    {
        $xml = <<<XML
        <?xml version="1.0"?>
        <rss version="2.0"><channel>
          <item>
            <title><![CDATA[First & foremost]]></title>
            <link>https://example.org/first</link>
            <description>&lt;p&gt;The &lt;b&gt;abstract&lt;/b&gt; text.&lt;/p&gt;</description>
            <enclosure url="https://example.org/cover.jpg" type="image/jpeg"/>
            <pubDate>Mon, 05 Jan 2026 10:00:00 +0000</pubDate>
          </item>
          <item>
            <title>Second item</title>
            <link>https://example.org/second</link>
            <pubDate>Tue, 06 Jan 2026 10:00:00 +0000</pubDate>
          </item>
        </channel></rss>
        XML;

        $entries = NewsFeed::parseFeed($xml);

        self::assertCount(2, $entries);
        // Newest first, despite the document order.
        self::assertSame('Second item', $entries[0]['title']);
        self::assertSame('https://example.org/second', $entries[0]['link']);
        self::assertSame('example.org', $entries[0]['site']);
        self::assertSame('', $entries[0]['image']);
        self::assertSame('First & foremost', $entries[1]['title']);
        self::assertSame('The abstract text.', $entries[1]['abstract']);
        self::assertSame('https://example.org/cover.jpg', $entries[1]['image']);
    }

    public function testParsesAtomEntriesPreferingAlternateLinks(): void
    {
        $xml = <<<XML
        <?xml version="1.0"?>
        <feed xmlns="http://www.w3.org/2005/Atom">
          <entry>
            <title>Atom article</title>
            <link rel="self" href="https://example.org/self"/>
            <link rel="alternate" href="https://example.org/article"/>
            <summary>Short summary.</summary>
            <published>2026-01-05T10:00:00Z</published>
          </entry>
        </feed>
        XML;

        $entries = NewsFeed::parseFeed($xml);

        self::assertCount(1, $entries);
        self::assertSame('https://example.org/article', $entries[0]['link']);
        self::assertSame('Short summary.', $entries[0]['abstract']);
        self::assertSame('example.org', $entries[0]['site']);
        self::assertSame('', $entries[0]['image']);
    }

    public function testExtractsImageFromMediaNamespaceAndDescriptionImg(): void
    {
        $media = <<<XML
        <?xml version="1.0"?>
        <rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel>
          <item>
            <title>Media item</title>
            <link>https://example.org/m</link>
            <media:content url="https://example.org/media.jpg" medium="image"/>
          </item>
        </channel></rss>
        XML;
        $img = <<<XML
        <?xml version="1.0"?>
        <rss version="2.0"><channel>
          <item>
            <title>Img item</title>
            <link>https://example.org/i</link>
            <description>Look: &lt;img src="//cdn.example.org/pic.png" width="100"&gt; nice.</description>
          </item>
        </channel></rss>
        XML;

        self::assertSame('https://example.org/media.jpg', NewsFeed::parseFeed($media)[0]['image']);
        // Protocol-relative URLs become https.
        self::assertSame('https://cdn.example.org/pic.png', NewsFeed::parseFeed($img)[0]['image']);
    }

    public function testRejectsEntriesWithoutUsableLinkOrTitle(): void
    {
        $xml = <<<XML
        <?xml version="1.0"?>
        <rss version="2.0"><channel>
          <item><title>No link</title><description>x</description></item>
          <item><title></title><link>https://example.org/blank</link></item>
          <item><title>javascript item</title><link>javascript:alert(1)</link></item>
          <item><title>Good</title><link>https://example.org/good</link></item>
        </channel></rss>
        XML;

        $entries = NewsFeed::parseFeed($xml);

        self::assertCount(1, $entries);
        self::assertSame('Good', $entries[0]['title']);
    }

    public function testCapsEntriesAtTwenty(): void
    {
        $items = '';
        for ($i = 1; $i <= 25; $i++) {
            $items .= '<item><title>Item ' . $i . '</title><link>https://example.org/' . $i . '</link></item>';
        }
        $xml = '<?xml version="1.0"?><rss version="2.0"><channel>' . $items . '</channel></rss>';

        self::assertCount(NewsFeed::MAX_ENTRIES, NewsFeed::parseFeed($xml));
    }

    public function testParseFeedReturnsEmptyOnMalformedXml(): void
    {
        self::assertSame([], NewsFeed::parseFeed('this is not xml at all'));
    }
}