<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Security;

use MarkdownSupport\Format\StoredHtml;
use MarkdownSupport\Tests\Support\FakeAttachments;
use PHPUnit\Framework\TestCase;

/**
 * osTicket decodes the entities of an HTML entry once each time it filters it: when it
 * saves the entry and, since 1.18.5, when it shows it
 *
 * @group security
 */
final class StoredHtmlTest extends TestCase
{
    private const KEY = 'abcdefghijklmnopqrstuvwxyz012345';

    protected function setUp(): void
    {
        FakeAttachments::reset();
    }

    /**
     * @dataProvider markdownProvider
     */
    public function testContentSurvivesRepeatedFiltering(string $markdown, string $visibleText): void
    {
        $html = StoredHtml::fromMarkdown($markdown);

        $filtered = $html;
        for ($i = 0; $i < 5; $i++) {
            $filtered = \Format::sanitize($filtered);
        }

        self::assertSame($visibleText, trim(self::parse($filtered)->textContent));
        self::assertSame($visibleText, trim(self::parse($html)->textContent));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function markdownProvider(): array
    {
        return [
            'tag in inline code' => ['Use `<b>` here', 'Use <b> here'],
            'script in a code block' => ["```\n<script>alert(1)</script>\n```", '<script>alert(1)</script>'],
            'comment and PHP tag' => ["```\n<!-- a --><?php b ?>\n```", '<!-- a --><?php b ?>'],
            'closing tag' => ['`</div>`', '</div>'],
            'escaped tag in code' => ['`&lt;b&gt;`', '&lt;b&gt;'],
            'entities escaped several times' => ['`&amp;amp;lt; &#60; &#x3c;`', '&amp;amp;lt; &#60; &#x3c;'],
            'numeric entity as text' => ['&#60;img src=x&#62;', '<img src=x>'],
            'raw HTML' => ['a <script>alert(1)</script>', 'a <script>alert(1)</script>'],
            'comparison' => ['a < b && c > d', 'a < b && c > d'],
            'plain ampersand' => ['AT&T & more', 'AT&T & more'],
        ];
    }

    public function testOrdinaryTextIsNotChanged(): void
    {
        self::assertSame('<p>AT&amp;T, a &lt; 5, <strong>b</strong></p>', StoredHtml::fromMarkdown('AT&T, a < 5, **b**'));
    }

    /**
     * @dataProvider attributeProvider
     */
    public function testAttributesCannotBreakOut(string $markdown): void
    {
        $html = StoredHtml::fromMarkdown($markdown);
        for ($i = 0; $i < 6; $i++) {
            foreach (self::parse($html)->getElementsByTagName('*') as $element) {
                self::assertContains($element->nodeName, ['html', 'body', 'div', 'p', 'a', 'img', 'span']);
                foreach ($element->attributes as $attribute) {
                    self::assertContains($attribute->nodeName, ['src', 'href', 'alt', 'title']);
                }
            }
            // Without osTicket's filter, only its decoding
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $html = (string) preg_replace('~&(?!\w+;)~', '&amp;', $html);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function attributeProvider(): array
    {
        return [
            'quote' => ['![x" onerror="alert(1)](https://example.org/a.png)'],
            'escaped quote' => ['![&quot; onerror=&quot;alert(1)](https://example.org/a.png)'],
            'quote escaped twice' => ['![&amp;quot; onerror=&amp;quot;alert(1)](https://example.org/a.png)'],
            'title' => ['[a](https://example.org/ "&quot; onmouseover=&quot;alert(1)")'],
            'tag in the alternative text' => ['![<b> &lt;svg/onload=alert(1)&gt;](https://example.org/a.png)'],
            'link target' => ['[a](https://example.org/?a=&quot;onmouseover=&quot;alert(1))'],
        ];
    }

    public function testParametersOfLinksStayTheSame(): void
    {
        $url = 'https://example.org/?a=1&b=2&lt=3&copy;=4';
        $html = StoredHtml::fromMarkdown('[a](' . $url . ')');

        $href = self::parse($html)->getElementsByTagName('a')->item(0)->getAttribute('href');
        self::assertSame($url, rawurldecode($href));
        self::assertSame($html, \Format::sanitize($html));
    }

    public function testUploadedImagesStayReferences(): void
    {
        $html = StoredHtml::fromMarkdown('![a](/file.php?key=' . self::KEY . '&expires=1&signature=2)');

        self::assertStringContainsString('src="cid:' . self::KEY . '"', $html);
    }

    /**
     * osTicket 1.18.0-1.18.4 shows any file whose key is in the HTML
     */
    public function testOnlyFilesOfTheEntryStayInItsHtml(): void
    {
        $other = strrev(self::KEY);
        FakeAttachments::add(5, 7, '', self::KEY);
        FakeAttachments::add(6, 8, '', $other);

        $html = StoredHtml::forEntry(7, '![a](/file.php?key=' . self::KEY . ') ![b](/file.php?key=' . $other . ')');

        self::assertStringContainsString('src="cid:' . self::KEY . '"', $html);
        self::assertStringNotContainsString($other, $html);
        self::assertStringContainsString('alt="b"', $html);
    }

    public function testEntriesWithoutImagesNeedNoQuery(): void
    {
        StoredHtml::forEntry(7, '**a** ![b](https://example.org/a.png)');

        self::assertSame([], FakeAttachments::$queries);
    }

    /**
     * osTicket cuts longer texts off, in the middle of a tag if necessary
     *
     * @testWith [65535, true]
     *           [65536, false]
     */
    public function testLengthIsLimitedToTheColumn(int $bytes, bool $fits): void
    {
        self::assertSame($fits, StoredHtml::fits(str_repeat('a', $bytes)));
    }

    private static function parse(string $html): \DOMDocument
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * Otherwise, saving an entry without a change would create a new version: its source
     * does not contain the emoji any more
     */
    public function testEmojiChangeNothingElse(): void
    {
        self::assertSame(StoredHtml::fromMarkdown('a  b'), StoredHtml::fromMarkdown("a \u{1F600} b"));
    }
}
