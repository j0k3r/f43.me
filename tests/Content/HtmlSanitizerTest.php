<?php

namespace App\Tests\Content;

use App\Content\HtmlSanitizer;
use App\Entity\Feed;
use App\Entity\Item;
use App\Xml\Formatter\RssFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public static function dataUnsafeHtml(): array
    {
        return [
            ['<p>Article</p><script>alert(1)</script>', '<script'],
            ['<img src="image.jpg" onerror="alert(1)">', 'onerror'],
            ['<a href="javascript:alert(1)">Link</a>', 'href="javascript:'],
            ['<a href="jav&#x61;script:alert(1)">Link</a>', 'href="javascript:'],
            ['<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>', 'srcdoc'],
            ['<iframe src="javascript:alert(1)"></iframe>', 'src="javascript:'],
            ['<svg onload="alert(1)"></svg>', 'onload'],
        ];
    }

    #[DataProvider('dataUnsafeHtml')]
    public function testActiveContentIsRemoved(string $html, string $unsafe): void
    {
        $this->assertStringNotContainsString($unsafe, strtolower(HtmlSanitizer::sanitize($html)));
    }

    public function testArticleMarkupAndVideoEmbedsArePreserved(): void
    {
        $html = '<p>Article <strong>text</strong></p><img src="https://example.test/image.jpg" alt="image" /><iframe src="https://www.youtube.com/embed/video"></iframe>';

        $this->assertSame($html, HtmlSanitizer::sanitize($html));
    }

    public function testLegacyCachedContentIsSanitizedInPreviewsAndFeeds(): void
    {
        $feed = new Feed();
        $feed->setName('Example');
        $feed->setHost('example.test');
        $feed->setSortBy('published_at');
        $item = new Item($feed);
        $item->setTitle('Article');
        $item->setLink('https://example.test/article');
        $item->setPublishedAt(new \DateTime());
        // Simulate content hydrated from a cache created before the sanitizer existed.
        (new \ReflectionProperty(Item::class, 'content'))->setValue($item, '<p onmouseover="alert(1)">Article</p>');

        $this->assertSame('<p>Article</p>', $item->getContent());
        $xml = (new RssFormatter($feed, [$item], 'https://example.test/feed.xml'))->render();
        $this->assertStringContainsString('<p>Article</p>', $xml);
        $this->assertStringNotContainsString('<script', $xml);
        $this->assertStringNotContainsString('onmouseover', $xml);
    }

    public function testNullContentRemainsNull(): void
    {
        $this->assertNull((new Item(new Feed()))->getContent());
    }
}
