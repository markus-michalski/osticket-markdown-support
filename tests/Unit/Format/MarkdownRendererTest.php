<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Format;

use MarkdownSupport\Format\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    /**
     * @dataProvider markdownProvider
     */
    public function testMarkdownIsRendered(string $markdown, string $expected): void
    {
        self::assertSame($expected, MarkdownRenderer::render($markdown));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function markdownProvider(): array
    {
        return [
            'heading' => ["# a\n\nb", "<h1>a</h1>\n<p>b</p>"],
            'HTML is escaped' => ['<b>a</b>', '<p>&lt;b&gt;a&lt;/b&gt;</p>'],
            'code' => ['a `b` c', '<p>a <code>b</code> c</p>'],
            'code with backticks' => ['`` a ` b ``', '<p><code>a ` b</code></p>'],
            'code across lines' => ["`a  \nb`", '<p><code>a b</code></p>'],
            'code with spaces only' => ['a ` ` b', '<p>a <code> </code> b</p>'],
            'tabs' => ["- a\n\n\tä\tb", "<ul>\n<li>\n<p>a</p>\n<p>ä   b</p>\n</li>\n</ul>"],
            'code block' => ["~~~ php\na\n~~~", '<pre><code class="language-php">a</code></pre>'],
            'link reference' => ["[a]\n\n[a]: http://x", '<p><a href="http://x">a</a></p>'],
            'code is escaped' => ['`<b>`', '<p><code>&lt;b&gt;</code></p>'],
            'open backticks stay text' => ['a ``b` c', '<p>a ``b` c</p>'],
            'empty code stays text' => ['a `` b', '<p>a `` b</p>'],
            'nested quotes' => ["> a\n>> b", "<blockquote>\n<p>a</p>\n<blockquote>\n<p>b</p>\n</blockquote>\n</blockquote>"],
        ];
    }

    /**
     * @dataProvider largeInputProvider
     */
    public function testLargeInputIsRenderedQuickly(string $markdown): void
    {
        $start = microtime(true);

        $html = MarkdownRenderer::render($markdown);

        self::assertLessThan(1.5, microtime(true) - $start);
        self::assertNotSame('', $html);
        self::assertLessThan(2 * 1024 * 1024, strlen($html));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function largeInputProvider(): array
    {
        $runs = '';
        for ($i = 1; $i < 200; $i++) {
            $runs .= str_repeat('`', $i) . ' ';
        }

        return [
            'code markers' => [$runs],
            'quotes' => [str_repeat('>', 12000)],
            'emphasis' => [str_repeat('*', 60000)],
            'brackets' => [str_repeat('[', 30000) . 'a' . str_repeat(']', 30000)],
            'strikethrough' => [str_repeat('~~a ', 16000)],
            'lines with pipes' => ["a\n" . str_repeat("|\n", 32000)],
            'table rows' => ["a|b\n-|-\n" . str_repeat("|a\n", 21000)],
            'quoted lines' => [str_repeat(">\n", 32000)],
            'list items' => [str_repeat("- a\n", 16000)],
            'tabs' => ['ab' . str_repeat("\t", 65000)],
            'code fences' => [str_repeat('~~~' . str_repeat(' ', 996) . "`\n", 65)],
        ];
    }

    public function testContentThatIsTooDeeplyNestedIsShownAsText(): void
    {
        self::assertSame(
            '<pre>' . str_repeat('&gt;', 200) . ' &lt;b&gt;</pre>',
            MarkdownRenderer::render(str_repeat('>', 200) . ' <b>')
        );
    }

    public function testContentThatIsTooLongIsShownAsText(): void
    {
        self::assertStringStartsWith('<pre># a', MarkdownRenderer::render('# a' . str_repeat("\n- b", 100000)));
    }

    public function testLongLinksThatAreRepeatedOftenAreShownAsText(): void
    {
        $markdown = '[a]: ' . str_repeat('u', 16000) . "\n\n" . str_repeat('[a]', 5000);

        self::assertStringStartsWith('<pre>', MarkdownRenderer::render($markdown));
    }

    public function testManyNestedLinesAreShownAsText(): void
    {
        $markdown = str_repeat('- ', 40) . "a\n" . str_repeat(" b\n", 21000);

        self::assertStringStartsWith('<pre>', MarkdownRenderer::render($markdown));
    }

    public function testSlowEntriesShareATimeBudget(): void
    {
        $start = microtime(true);
        for ($i = 0; $i < 12; $i++) {
            MarkdownRenderer::render(str_repeat('*', 60000));
        }

        self::assertLessThan(6.0, microtime(true) - $start);
        self::assertSame('<p><em>a</em></p>', MarkdownRenderer::render('*a*'));
    }
}
