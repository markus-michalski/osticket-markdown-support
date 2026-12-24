<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Security;

use MarkdownSupport\Format\MarkdownRenderer;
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

        self::assertSame($html, $filtered);
        self::assertSame($visibleText, trim(self::parse($html)->textContent));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function markdownProvider(): array
    {
        return [
            'tag in inline code' => ['Use `<b>` here', 'Use <b> here'],
            'tags in capital letters' => ['Use `<B>` and `<SCRIPT>`', 'Use <B> and <SCRIPT>'],
            'script in a code block' => ["```\n<script>alert(1)</script>\n```", '<script>alert(1)</script>'],
            'comment and PHP tag' => ["```\n<!-- a --><?php b ?>\n```", '<!-- a --><?php b ?>'],
            'closing tag' => ['`</div>`', '</div>'],
            'escaped tag in code' => ['`&lt;b&gt;`', '&lt;b&gt;'],
            'entities escaped several times' => ['`&amp;amp;lt; &#60; &#x3c;`', '&amp;amp;lt; &#60; &#x3c;'],
            'numeric entity as text' => ['&#60;img src=x&#62;', '<img src=x>'],
            'numeric entities without a semicolon' => [
                'a `&#60b` `&#x3Ci` `&#38lt;` &#60;u',
                'a &#60b &#x3Ci &#38lt; <u',
            ],
            // Older versions of libxml leave the "&#" out, which would create a tag
            'incomplete numeric entity' => ['`<&#b>` &lt;&#x &##', '<&#b> <&#x &##'],
            'names that need a semicolon' => ['`&alpha; &hellip;`', '&alpha; &hellip;'],
            // Decoded by HTML5 parsers, like the one of libxml 2.15
            'named entities without a semicolon' => [
                '`&ltscript&gt` &amp;ltb &copy2026 `&notit; &AMPlt;`',
                '&ltscript&gt &ltb &copy2026 &notit; &AMPlt;',
            ],
            'raw HTML' => ['a <script>alert(1)</script>', 'a <script>alert(1)</script>'],
            'comparison' => ['a < b && c > d', 'a < b && c > d'],
            'plain ampersand' => ['AT&T & more', 'AT&T & more'],
        ];
    }

    public function testAllNamesWithoutASemicolonStayTheSame(): void
    {
        $names = ['AMP', 'LT', 'GT', 'QUOT', 'COPY', 'REG'];
        foreach (get_html_translation_table(HTML_ENTITIES, ENT_COMPAT | ENT_HTML401, 'UTF-8') as $character => $entity) {
            if (strlen($character) === 1 || mb_ord($character, 'UTF-8') <= 0xFF) {
                $names[] = trim($entity, '&;');
            }
        }
        self::assertCount(106, $names); // As in the HTML standard

        $text = '&' . implode(' &', $names);
        $this->testContentSurvivesRepeatedFiltering('`' . $text . '`', $text);
    }

    /**
     * osTicket creates links for addresses in the text, but only up to the next element
     *
     * @dataProvider addressInTextProvider
     */
    public function testAddressesInTheTextAreComplete(string $markdown, string $address, string $visibleText): void
    {
        $html = StoredHtml::fromMarkdown($markdown);
        $links = self::parse($html)->getElementsByTagName('a');

        self::assertSame(1, $links->length);
        self::assertSame($address, rawurldecode($links->item(0)->getAttribute('href')));
        $this->testContentSurvivesRepeatedFiltering($markdown, $visibleText);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function addressInTextProvider(): array
    {
        $url = 'https://e.org/api?a=1&currency=EUR&timestamp=5';

        return [
            'code block' => ["```\ncurl $url -v\n```", $url, "curl $url -v"],
            'inline code' => ["`GET $url.`", $url, "GET $url."],
            'without a scheme' => ['see www.e.org/x?a=1&param=2 ok', 'http://www.e.org/x?a=1&param=2', 'see www.e.org/x?a=1&param=2 ok'],
            'in angle brackets' => ["`<$url>`", $url, "<$url>"],
            'entity at the end' => ['`https://e.org/?a&alpha;`', 'https://e.org/?a&alpha', 'https://e.org/?a&alpha;'],
            'separator at the end' => ["`$url&`", "$url&", "$url&"],
            'separator before other text' => ["`$url& x`", "$url&", "$url& x"],
            'other punctuation at the end' => ["`$url-?`", $url, "$url-?"],
            'name that needs a semicolon' => [
                '`https://e.org/?a=1&alpha;=2&b=3`',
                'https://e.org/?a=1&alpha;=2&b=3',
                'https://e.org/?a=1&alpha;=2&b=3',
            ],
            'file server' => ['`ftp://e.org/?a=1&reg=2`', 'ftp://e.org/?a=1&reg=2', 'ftp://e.org/?a=1&reg=2'],
            'in a link' => ["[`$url`](https://e.org/b)", 'https://e.org/b', $url],
        ];
    }

    /**
     * osTicket links the first one completely. The others are no addresses of their own, so the plugin adds no link.
     *
     * @testWith ["`https://e.org/?a=1&b=2`"]
     *           ["`a@www.e.org/?a=1&reg=2`"]
     *           ["`xwww.e.org/?a=1&reg=2`"]
     *           ["`x.www.e.org/?a=1&reg=2`"]
     *           ["`dev-www.e.org/?a=1&reg=2`"]
     *           ["`ssh://www.e.org/?a=1&reg=2`"]
     *           ["`HTTPS://e.org/?a=1&reg=2`"]
     */
    public function testOtherAddressesGetNoLink(string $markdown): void
    {
        self::assertStringNotContainsString('<a', StoredHtml::fromMarkdown($markdown));
    }

    public function testOrdinaryLinksAreNotChanged(): void
    {
        self::assertSame(
            '<p><a href="https://www.e.org/a">https://www.e.org/a</a></p>',
            StoredHtml::fromMarkdown('https://www.e.org/a')
        );
    }

    public function testAddressAfterALinkIsComplete(): void
    {
        $html = StoredHtml::fromMarkdown('[x](https://e.org/b) `https://e.org/?a=1&reg=2`');

        self::assertStringContainsString('href="https://e.org/?a=1&amp;reg=2"', $html);
    }

    /**
     * osTicket's database connection does not support them and would cut the text off
     *
     * @testWith ["a&#128512; **b**"]
     *           ["a&#x1F914; **b**"]
     *           ["a&Ascr; **b**"]
     */
    public function testEntitiesOfUnsupportedCharactersAreRemoved(string $markdown): void
    {
        self::assertSame('<p>a <strong>b</strong></p>', StoredHtml::fromMarkdown($markdown));
    }

    public function testRemovedCharactersDoNotCreateAnEntity(): void
    {
        $this->testContentSurvivesRepeatedFiltering('a &&#128512;copy; b', 'a &copy; b');
        // osTicket removes elements that are empty
        $this->testContentSurvivesRepeatedFiltering('a &**&#128512;**copy; <**&#128512;**!b>', 'a &copy; <!b>');
    }

    /**
     * PHP keeps compiled patterns, so only a new process runs them without JIT
     *
     * @testWith ["[a](https://e.org/?", "&", ")"]
     *           ["`www.", "-", "`"]
     *           ["`https://e.org/?&reg", "-", "x`"]
     *           ["`https://e.org/?&reg", ";", "`"]
     *           ["`", "www.", "`"]
     */
    public function testLongTextIsFast(string $start, string $repeated, string $end): void
    {
        $code = <<<'PHP'
            [, $bootstrap, $start, $repeated, $end] = $argv;
            ob_start();
            require $bootstrap;
            ob_end_clean();
            $markdown = $start . str_repeat($repeated, intdiv(60000, strlen($repeated))) . $end;
            // Time of the processor, so other processes do not matter
            $seconds = static function (): float {
                $usage = getrusage();
                return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']
                    + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
            };
            $start = $seconds();
            $html = \MarkdownSupport\Format\StoredHtml::fromMarkdown($markdown);
            echo $html === '' ? 'empty' : 'seconds: ' . ($seconds() - $start);
            PHP;
        $bootstrap = \PHPUnit\TextUI\Configuration\Registry::get()->bootstrap();
        $command = [PHP_BINARY, '-d', 'pcre.jit=0', '-r', $code, '--', $bootstrap, $start, $repeated, $end];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        $output = (string) stream_get_contents($pipes[1]);
        proc_close($process);

        self::assertMatchesRegularExpression('/^seconds: [\d.E-]+$/', $output);
        self::assertLessThan(0.3, (float) substr($output, 9));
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
            $html = (string) preg_replace('~&#(x[0-9a-f]+|\d+)(?![0-9a-f;])~i', '&#$1;', $html);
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
            'numeric entities without a semicolon' => [
                '![a &#34 onerror=alert(1) style=&#34color:red &#x22 b](https://example.org/a.png)',
            ],
            'named entities without a semicolon' => ['![a &quot onerror=alert(1) b](https://example.org/a.png)'],
            'named entities without a semicolon in the title' => [
                '[a](https://example.org/ "b &quot onmouseover=alert(1) c")',
            ],
            'named entities without a semicolon in a link target' => [
                '[a](https://example.org/?a=1&quot-onmouseover=&quot/alert(1))',
            ],
            'numeric entity in a link target' => ['[a](https://example.org/?a=&#34onmouseover=&#x22alert(1))'],
            'link target' => ['[a](https://example.org/?a=&quot;onmouseover=&quot;alert(1))'],
        ];
    }

    /**
     * @testWith ["https://example.org/?a=1&b=2&lt=3&copy;=4"]
     *           ["https://example.org/?a=1&alpha;=2"]
     *           ["https://example.org/?a=1&COPY"]
     *           ["https://example.org/?a=1&copy&reg_x=2&not-b=3&region=4&amp"]
     */
    public function testParametersOfLinksStayTheSame(string $url): void
    {
        $html = StoredHtml::fromMarkdown('[a](' . $url . ')');

        $href = self::parse($html)->getElementsByTagName('a')->item(0)->getAttribute('href');
        self::assertSame($url, rawurldecode($href));
        self::assertSame($html, \Format::sanitize($html));
    }

    /**
     * @dataProvider protectedAttributeProvider
     */
    public function testCharactersInAttributesAreReplaced(string $markdown, string $attribute): void
    {
        self::assertStringContainsString($attribute, StoredHtml::fromMarkdown($markdown));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedAttributeProvider(): array
    {
        return [
            'alternative text' => ['![a "b" <c>](https://e.org/a.png)', ' alt="a \'\'b\'\' ‹c›"'],
            'title' => ['[a](https://e.org/ \'x "b" <c>\')', ' title="x \'\'b\'\' ‹c›"'],
            'entity in the alternative text' => [
                '![&quot; &#34](https://e.org/a.png)',
                " alt=\"&amp;\u{2060}quot; &amp;\u{2060}#34\"",
            ],
            'image address' => ['![a](https://e.org/?a="<b>)', ' src="https://e.org/?a=%22%3Cb%3E"'],
            'link address' => ['[a](https://e.org/?a="<b>&lt;)', ' href="https://e.org/?a=%22%3Cb%3E&amp;%6ct;"'],
            'parameters with the name of an entity' => [
                '[a](https://e.org/?a=1&lt=2&region=3)',
                ' href="https://e.org/?a=1&amp;lt=2&amp;region=3"',
            ],
            'named entity without a semicolon' => [
                '![&quot b](https://e.org/a.png)',
                " alt=\"&amp;\u{2060}quot b\"",
            ],
            'name that needs a semicolon' => ['![&alpha;b](https://e.org/a.png)', " alt=\"&amp;\u{2060}alpha;b\""],
            'upper case name' => ['![&LT b](https://e.org/a.png)', " alt=\"&amp;\u{2060}LT b\""],
            'numeric entity in an address' => ['[a](https://e.org/?a=1&#34b)', ' href="https://e.org/?a=1#34b"'],
            'fragment after an empty parameter' => ['[a](https://e.org/?a=1&#top)', ' href="https://e.org/?a=1#top"'],
        ];
    }

    /**
     * The second layer after Parsedown, which allows this address
     */
    public function testHtmlIsFilteredByOsTicket(): void
    {
        self::assertStringContainsString('href="data:', MarkdownRenderer::render('[x](data:image/png;base64,AAAA)'));
        self::assertDoesNotMatchRegularExpression(
            '~href="data:~',
            StoredHtml::fromMarkdown('[x](data:image/png;base64,AAAA)')
        );
    }

    /**
     * osTicket 1.18.0-1.18.4 replaces a reference in quotes anywhere in the HTML
     *
     * @dataProvider referenceProvider
     */
    public function testReferencesInTheTextAreNoFiles(string $markdown): void
    {
        $html = StoredHtml::fromMarkdown(str_replace('KEY', self::KEY, $markdown));
        for ($i = 0; $i < 5; $i++) {
            self::assertDoesNotMatchRegularExpression('/("|&quot;)cid:[\w.-]{32}("|&quot;)/', $html);
            $html = \Format::sanitize($html);
        }
    }

    /**
     * @return array<int, array{string}>
     */
    public static function referenceProvider(): array
    {
        return [
            ['see "cid:KEY" here'],
            ['`"cid:KEY"`'],
            ['see &quot;cid:KEY&quot; here'],
            ['![cid:KEY](https://example.org/a.png)'],
            ['[a](https://example.org/ "cid:KEY")'],
            ['[a](cid:KEY)'],
            ['![a](cid:KEY)'],
            ['`src="/file.php?key=KEY"`'],
            ['src=&quot;/file.php?key=KEY&quot;'],
            ['src="/a*b*/file.php?key=KEY"'],
        ];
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
     * The entry stays as it was written then
     *
     * @testWith ["-"]
     *           ["*"]
     *           ["1."]
     *           ["[a]: https://example.org"]
     */
    public function testMarkdownWithoutVisibleContentHasNoHtml(string $markdown): void
    {
        self::assertSame('', StoredHtml::fromMarkdown($markdown));
    }

    /**
     * @testWith ["---"]
     *           ["![](https://example.org/a.png)"]
     *           ["0"]
     */
    public function testContentWithoutTextIsVisible(string $markdown): void
    {
        self::assertNotSame('', StoredHtml::fromMarkdown($markdown));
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
