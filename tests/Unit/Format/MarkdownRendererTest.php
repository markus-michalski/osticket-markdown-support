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
            'tilde in code fence' => ["~~~ a`b\n~~~", "<p>~~~ a`b</p>\n<pre><code></code></pre>"],
            'heading with underline' => ["a\n=\n\nb\n---\n\n---", "<h1>a</h1>\n<h2>b</h2>\n<hr />"],
            'nested list' => ["- a\n- b\n  1. c", "<ul>\n<li>a</li>\n<li>b<ol>\n<li>c</li>\n</ol>\n</li>\n</ul>"],
            'list with start number' => ["3. a\n4. b", "<ol start=\"3\">\n<li>a</li>\n<li>b</li>\n</ol>"],
            'list with parentheses' => ["1) a\n2) b", "<ol>\n<li>a</li>\n<li>b</li>\n</ol>"],
            'number in text' => ["a\n5. b", "<p>a\n5. b</p>"],
            'zero as list item' => ["- 0\n- 0", "<ul>\n<li>0</li>\n<li>0</li>\n</ul>"],
            'empty list item' => ["-\n- a", "<ul>\n<li>\n</li>\n<li>a</li>\n</ul>"],
            'separate quotes' => ["> a\n\n> b", "<blockquote>\n<p>a</p>\n</blockquote>\n<blockquote>\n<p>b</p>\n</blockquote>"],
            'fence in longer fence' => ["````\n```\n````", '<pre><code>```</code></pre>'],
            'indented code' => ["a\n\n    b\n\n    c", "<p>a</p>\n<pre><code>b\n\nc</code></pre>"],
            'table' => [
                "a | b\n--|:-:\n`1|2` | **3**",
                "<table>\n<thead>\n<tr>\n<th>a</th>\n<th style=\"text-align: center;\">b</th>\n</tr>\n</thead>\n"
                    . "<tbody>\n<tr>\n<td><code>1|2</code></td>\n<td style=\"text-align: center;\"><strong>3</strong></td>\n"
                    . "</tr>\n</tbody>\n</table>",
            ],
            'link with title' => ['[*a*](http://x "t")', '<p><a href="http://x" title="t"><em>a</em></a></p>'],
            'image' => ['![a](http://x/i.png)', '<p><img src="http://x/i.png" alt="a" /></p>'],
            'URL' => ['(http://x.de/a_b?c=1&d=2).', '<p>(<a href="http://x.de/a_b?c=1&amp;d=2">http://x.de/a_b?c=1&amp;d=2</a>).</p>'],
            'email address' => ['<a@b.de>', '<p><a href="mailto:a@b.de">a@b.de</a></p>'],
            'emphasis' => ['*a **b** c* __d__ ~~e~~ f_g_h', '<p><em>a <strong>b</strong> c</em> <strong>d</strong> <del>e</del> f_g_h</p>'],
            'escaped characters' => ['\*a\* \[b\] \`', '<p>*a* [b] `</p>'],
            'line breaks' => ["a  \nb\nc", "<p>a<br />\nb\nc</p>"],
            'entities' => ['&copy; &#169; &amp; & &x', '<p>&copy; &#169; &amp; &amp; &amp;x</p>'],
            'entity in code' => ['`&lt;`', '<p><code>&amp;lt;</code></p>'],
            'invalid UTF-8' => ["a \xff b", "<p>a \u{FFFD} b</p>"],
            'nested list below a number' => ["1. a\n   - b\n2. c", "<ol>\n<li>a<ul>\n<li>b</li>\n</ul>\n</li>\n<li>c</li>\n</ol>"],
            'list below a number, not indented enough' => [
                "1. a\n  - b\n2. c",
                "<ol>\n<li>a</li>\n</ol>\n<ul>\n<li>b</li>\n</ul>\n<ol start=\"2\">\n<li>c</li>\n</ol>",
            ],
            'numbers below a number, not indented enough' => ["1. a\n  1. b\n2. c", "<ol>\n<li>a</li>\n<li>b</li>\n<li>c</li>\n</ol>"],
            'list indented by one space' => ["- a\n - b", "<ul>\n<li>a</li>\n<li>b</li>\n</ul>"],
            'paragraph in a numbered item' => ["1. a\n\n   b", "<ol>\n<li>\n<p>a</p>\n<p>b</p>\n</li>\n</ol>"],
            'paragraph below a number, not indented enough' => ["1. a\n\n  b\n2. c", "<ol>\n<li>a</li>\n</ol>\n<p>b\n2. c</p>"],
            'paragraph below an item, not indented enough' => ["- a\n\n b", "<ul>\n<li>a</li>\n</ul>\n<p>b</p>"],
            'lists with different markers' => ["- a\n* b", "<ul>\n<li>a</li>\n</ul>\n<ul>\n<li>b</li>\n</ul>"],
            'numbers below a bullet list' => ["- a\n1. b", "<ul>\n<li>a</li>\n</ul>\n<ol>\n<li>b</li>\n</ol>"],
            'marker without text' => ['-', "<ul>\n<li>\n</li>\n</ul>"],
            'cells beyond the header' => [
                "a|b\n-|-\n1|2|3",
                "<table>\n<thead>\n<tr>\n<th>a</th>\n<th>b</th>\n</tr>\n</thead>\n"
                    . "<tbody>\n<tr>\n<td>1</td>\n<td>2</td>\n</tr>\n</tbody>\n</table>",
            ],
            'line below a table with one column' => [
                "|a|\n|-|\n|1|\nb",
                "<table>\n<thead>\n<tr>\n<th>a</th>\n</tr>\n</thead>\n"
                    . "<tbody>\n<tr>\n<td>1</td>\n</tr>\n<tr>\n<td>b</td>\n</tr>\n</tbody>\n</table>",
            ],
            'table below a text line' => ["x\na|b\n-|-\n1|2", "<p>x\na|b\n-|-\n1|2</p>"],
            'table with a different number of separators' => ["a|b|c\n-|-\n1|2", "<p>a|b|c\n-|-\n1|2</p>"],
            'URL in upper case' => ['HTTP://X.DE', '<p>HTTP://X.DE</p>'],
            'nested quotes' => ["> a\n>> b", "<blockquote>\n<p>a</p>\n<blockquote>\n<p>b</p>\n</blockquote>\n</blockquote>"],
        ];
    }

    /**
     * @dataProvider largeInputProvider
     */
    public function testLargeInputNeedsLittleTimeAndMemory(string $markdown): void
    {
        $memory = memory_get_usage();
        memory_reset_peak_usage();
        $start = microtime(true);

        $html = MarkdownRenderer::render($markdown);

        self::assertLessThan(1.5, microtime(true) - $start);
        self::assertLessThan(45 * 1024 * 1024, memory_get_peak_usage() - $memory);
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
            'emphasis' => ['a' . str_repeat('_', 60000)],
            'escaped code markers' => [str_repeat('\\`', 32000)],
            'backslashes' => [str_repeat('\\', 65000)],
            'ampersands' => [str_repeat('&', 65000)],
            'colons' => [str_repeat(':', 65000)],
            'less-than signs' => [str_repeat('<', 65000)],
            'brackets' => [str_repeat('[', 30000) . 'a' . str_repeat(']', 30000)],
            'strikethrough' => [str_repeat('~~a ', 16000)],
            'lines with pipes' => ["a\n" . str_repeat("|\n", 32000)],
            'table rows' => ["a|b\n-|-\n" . str_repeat("|a\n", 21000)],
            'quoted lines' => [str_repeat(">\n", 32000)],
            'list items' => [str_repeat("- a\n", 16000)],
            'tabs' => ['ab' . str_repeat("\t", 65000)],
            'line breaks' => [str_repeat("a  \n", 16000)],
            'short tables' => [str_repeat("a\n:\n", 16000)],
            'lists with one item' => [str_repeat("-\n+\n", 16000)],
            'table with one column' => ["|a|\n|-|\n" . str_repeat("a\n", 32000)],
            'escaped line breaks' => [str_repeat("a\\\n", 21000)],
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

    /**
     * @dataProvider nestedContentProvider
     */
    public function testNestedContentIsRenderedUpToTheLimit(string $marker, string $tag): void
    {
        $html = MarkdownRenderer::render(str_repeat($marker, 90) . 'a');

        self::assertSame(90, substr_count($html, $tag));
        self::assertStringStartsWith('<pre>', MarkdownRenderer::render(str_repeat($marker, 110) . 'a'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function nestedContentProvider(): array
    {
        return [
            'quotes' => ['> ', '<blockquote>'],
            'lists' => ['- ', '<ul>'],
        ];
    }

    public function testContentThatIsTooLongIsShownAsText(): void
    {
        self::assertStringStartsWith('<pre># a', MarkdownRenderer::render('# a' . str_repeat("\n- b", 100000)));
    }

    public function testContentWithTooManyInlineElementsIsShownAsText(): void
    {
        self::assertStringStartsWith('<p>&amp;', MarkdownRenderer::render(str_repeat('&', 19000)));
        self::assertStringStartsWith('<pre>', MarkdownRenderer::render(str_repeat('&', 21000)));
    }

    /**
     * osTicket replaces some functions of the mbstring extension if it is missing, but not this one
     */
    public function testRenderingWorksWithoutMbScrub(): void
    {
        $code = 'require ' . var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true) . ';'
            . 'echo ' . MarkdownRenderer::class . '::render("*a*");';
        exec(sprintf(
            '%s -d display_errors=1 -d disable_functions=mb_scrub -r %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($code)
        ), $output);

        self::assertSame(['<p><em>a</em></p>'], $output);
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
        // Stays below all other limits, but takes much longer than an entry that does not count as slow
        $slow = str_repeat('_a', 19000) . str_repeat('a', 27000);
        $spent = new \ReflectionProperty(MarkdownRenderer::class, 'slowSeconds');
        $spent->setValue(null, 2.5);
        $start = microtime(true);
        for ($i = 0; $i < 12; $i++) {
            $html = MarkdownRenderer::render($slow);
        }

        self::assertLessThan(6.0, microtime(true) - $start);
        self::assertStringStartsWith('<pre>', $html);
        self::assertSame('<p><em>a</em></p>', MarkdownRenderer::render('*a*'));
        $spent->setValue(null, 0.0);
    }

    /**
     * osTicket's filter needs these characters encoded, and "&quot;" is not enough for each version of libxml
     */
    public function testAddressesContainNoMarkup(): void
    {
        self::assertSame(
            '<p><a href="https://e.org/?a=%22%3Cb%3E&amp;x=1">a</a> <img src="https://e.org/%3Cb%3E" alt="&lt;b&gt;" /></p>',
            MarkdownRenderer::render('[a](https://e.org/?a="<b>&x=1) ![<b>](https://e.org/<b>)')
        );
    }

    /**
     * Older versions of libxml only know the names of HTML 4
     *
     * @testWith ["a&colon; &check;", "a: \u2713"]
     *           ["&GT;&LT;b", "&gt;&lt;b"]
     *           ["&copy; &quot;", "&copy; &quot;"]
     *           ["&unknown;", "&unknown;"]
     */
    public function testNamesOfHtml5AreDecoded(string $markdown, string $html): void
    {
        self::assertSame('<p>' . $html . '</p>', MarkdownRenderer::render($markdown));
    }
}
