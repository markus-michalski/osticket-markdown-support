<?php

namespace MarkdownSupport\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Test suite for Markdown syntax detection
 *
 * Tests the ability to auto-detect Markdown formatting in plain text,
 * which is critical for automatic format selection during ticket creation.
 */
class MarkdownDetectorTest extends TestCase
{
    private $detector;

    protected function setUp(): void
    {
        parent::setUp();
        // Load MarkdownDetector class
        require_once __DIR__ . '/../../MarkdownDetector.php';
        $this->detector = new \MarkdownDetector();
    }

    /**
     * @test
     * Detect Markdown headers (# Heading)
     */
    public function it_detects_markdown_headers()
    {
        $text = "# Main Heading\n## Sub Heading";

        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Detect bold syntax (**text**)
     */
    public function it_detects_bold_syntax()
    {
        $text = "This is **bold text** in a sentence.";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Italic text alone is not enough, because asterisks are common in plain text
     */
    public function it_needs_more_than_italic_syntax()
    {
        $text = "This is *italic text* in a sentence.";

        $this->assertGreaterThan(0, $this->detector->getConfidenceScore($text));
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
        $this->assertTrue($this->detector->hasMarkdownSyntax($text . " And `code`."));
    }

    /**
     * @test
     * Detect code blocks (```code```)
     */
    public function it_detects_code_blocks()
    {
        $text = "Example:\n```php\necho 'Hello';\n```";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Inline code alone is not enough, because backticks are used as apostrophes
     */
    public function it_needs_more_than_inline_code()
    {
        $text = "Use the `printf()` function.";

        $this->assertGreaterThan(0, $this->detector->getConfidenceScore($text));
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Detect unordered lists (- item)
     */
    public function it_detects_unordered_lists()
    {
        $text = "- Item 1\n- Item 2\n- Item 3";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Detect ordered lists (1. item)
     */
    public function it_detects_ordered_lists()
    {
        $text = "1. First\n2. Second\n3. Third";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Detect links ([text](url))
     */
    public function it_detects_markdown_links()
    {
        $text = "Check [this link](https://example.com) for more info.";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Quotes alone are not enough, because plain text emails use them, too
     */
    public function it_needs_more_than_blockquotes()
    {
        $text = "> This is a quote\n> from someone";

        $this->assertGreaterThan(0, $this->detector->getConfidenceScore($text));
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
        $this->assertTrue($this->detector->hasMarkdownSyntax($text . "\n\n**Yes**"));
    }

    /**
     * @test
     * Plain text should NOT be detected as Markdown
     */
    public function it_does_not_detect_plain_text_as_markdown()
    {
        $text = "This is just plain text without any special formatting.";

        
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * False positives: Email addresses should NOT trigger detection
     */
    public function it_ignores_email_addresses()
    {
        $text = "Contact me at user@example.com for details.";

        
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * False positives: Math expressions should NOT trigger detection
     */
    public function it_ignores_math_expressions()
    {
        $text = "The cost is 5*3 = 15 dollars.";

        
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Edge case: Empty string
     */
    public function it_handles_empty_string()
    {
        $text = "";

        
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Edge case: Only whitespace
     */
    public function it_handles_whitespace_only()
    {
        $text = "   \n\t  ";

        
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Mixed content: Markdown + plain text
     */
    public function it_detects_markdown_in_mixed_content()
    {
        $text = "Hello,\n\nHere are the **important** steps:\n\n1. First step\n2. Second step\n\nThanks!";

        
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    /**
     * @test
     * Get confidence score (0-100)
     */
    public function it_calculates_confidence_score()
    {
        $textWithManyMarkdownFeatures = "# Heading\n\n**Bold** and *italic*\n\n- List\n- Items\n\n```code```";
        $textWithFewMarkdownFeatures = "This is **bold** only.";
        $plainText = "No markdown here.";


        $this->assertGreaterThanOrEqual(50, $this->detector->getConfidenceScore($textWithManyMarkdownFeatures));
        $this->assertLessThan(50, $this->detector->getConfidenceScore($textWithFewMarkdownFeatures));
        $this->assertEquals(0, $this->detector->getConfidenceScore($plainText));
    }

    /**
     * @test
     * @dataProvider ordinaryTextProvider
     */
    public function it_ignores_ordinary_text(string $text)
    {
        $this->assertFalse($this->detector->hasMarkdownSyntax($text));
    }

    public static function ordinaryTextProvider(): array
    {
        return [
            'German date' => ['1. Januar 2025 war es'],
            'dates in several lines' => ["Termine:\n1. Januar 2025\n24. Dezember 2025"],
            'numbers that do not count up' => ["1. Januar\n1. Februar"],
            'single ordered item' => ["1. FC Nürnberg hat gewonnen.\nGruß"],
            'numbers without text' => ["1.\n2.\n3."],
            'single dash' => ["Danke!\n- Markus"],
            'dashes in different paragraphs' => ["- Hallo\nText\n\nText\n- Markus"],
            'signature and quote' => ["Ja, geht.\n\n> Klappt das?\n\n---\nMax Muster"],
            'apostrophes and separator' => ["Wie geht`s? Ich hab`s.\n---\nMax"],
            'multiplication' => ['5*3 = 15 und 4*2 = 8, 5 * 3 * 2 = 30'],
            'powers' => ['2**3 und 4**5'],
            'gender asterisk' => ["Kund*innen und Mitarbeiter*innen\n---\nMax"],
            'spaced asterisks' => ['** Achtung ** bitte lesen'],
            'masked number' => ['Karte **** **** **** 1234, IBAN DE** **** 12'],
            'path patterns' => ['src/**/a.php und lib/**/b.php'],
            'brackets' => ['Siehe [Anhang](Seite 3) und [Rechnung](vgl. Mail) oder [ja](nein).'],
            'abbreviation in brackets' => ['[Test](z.B.) und [Version](1.10)'],
            'number sign' => ['Bestellung #4711 ist da. #4712 fehlt.'],
            'quote and apostrophes' => ["> Klappt das?\n\nWie geht`s? Ich hab`s."],
            'different list markers' => ["- a\n* b"],
            'asterisks after a word' => ['abc**def** x'],
            'asterisks before a word' => ['x **a**b'],
            'bold over a blank line' => ["**a\n\nb**"],
            'comment in a shell script' => ["#!/bin/sh\n# start server\nfoo"],
            'comment in a shell script with CRLF' => ["#!/bin/sh\r\n# start server\r\nfoo"],
            'comments in a configuration file' => ["# first line\n# second line\nport = 1"],
            'include directive' => ["# include <stdio.h>\nint x;"],
            'indented text without second list item' => ["- a\n  more\n  - b\nText"],
            'list items with two blank lines' => ["- a\n\n\n- b"],
            'numbers with unindented text' => ["1. Januar\nText\n2. Februar"],
            '51 lines between two list items' => ["- a\n" . str_repeat("  more\n", 51) . '- b'],
            'English sentence' => ["Hi,\n\nI can't log in since May 1. It says \"error\" (code 5).\n\nThanks - John"],
        ];
    }

    /**
     * @test
     * @dataProvider markdownProvider
     */
    public function it_detects_markdown(string $text)
    {
        $this->assertTrue($this->detector->hasMarkdownSyntax($text));
    }

    public static function markdownProvider(): array
    {
        return [
            'list with CRLF' => ["Liste:\r\n- a\r\n- b\r\n"],
            'list with blank line' => ["* a\n\n* b"],
            'ordered list with CRLF and blank line' => ["1. a\r\n\r\n2. b"],
            'bold next to punctuation' => ['(**wichtig**): bitte'],
            'bold over two lines' => ["**sehr\nwichtig**"],
            'relative link' => ['[Doku](docs/readme.md)'],
            'absolute path' => ['[Doku](/docs)'],
            'mail link' => ['[Mail](mailto:a@example.com)'],
            'link with title' => ['[Doku](https://example.com/a "Titel")'],
            'heading that starts with a number' => ['# 4711 Bestellung'],
            'link in angle brackets' => ['[a](<https://example.com>)'],
            'heading before a blank line' => ["# Title\n\nText"],
            'heading before a blank line with CRLF' => ["# Title\r\n\r\nText"],
            'heading before a line with spaces' => ["# Title\n  \nText"],
            'heading at the end' => ["Text\n\n# Title\r\n"],
            'second-level heading before text' => ["## Title\nText"],
            'nested list' => ["- a\n  - b\n- c"],
            'nested list with CRLF' => ["- a\r\n\t- b\r\n- c"],
            'list item with continuation line' => ["- a\n  more\n- b"],
            'ordered list with continuation line' => ["1. eins\n   mehr\n2. zwei"],
            'list items with paragraphs' => ["1. a\n\n   more\n\n2. b"],
            '50 lines between two list items' => ["- a\n" . str_repeat("  more\n", 50) . '- b'],
            'long bold text' => ["**Error** in the log\n\n**Log:\n" . str_repeat("some log line\n", 1000)],
        ];
    }

    /**
     * @test
     * A horizontal rule alone stays below the threshold, also with CRLF
     */
    public function it_scores_a_horizontal_rule_with_crlf()
    {
        $this->assertSame(4, $this->detector->getConfidenceScore("---\r\n"));
    }

    /**
     * @test
     * @dataProvider longTextProvider
     *
     * preg_last_error() only knows the last pattern, so each one runs on its own
     */
    public function it_analyzes_long_text_quickly(string $text)
    {
        $start = microtime(true);

        foreach ($this->patternsProperty()->getValue($this->detector) as $name => $config) {
            $this->assertNotFalse(preg_match_all($config['pattern'], $text), $name . ': ' . preg_last_error());
        }

        $this->assertLessThan(1.0, microtime(true) - $start);
    }

    public static function longTextProvider(): array
    {
        $texts = [
            'long bold line' => ['**' . str_repeat('a', 65000) . '**'],
            'long bold paragraph' => ['**' . str_repeat("line\n", 13000) . '**'],
            'long italic line' => ['*' . str_repeat('a', 65000) . '*'],
            'long inline code' => ['`' . str_repeat("a\n", 32000) . '`'],
            'long code block' => ["```\n" . str_repeat("a `b\n", 13000) . '```'],
            'long heading' => ['# ' . str_repeat('a', 65000)],
            'heading before spaces' => ["# a\n" . str_repeat(' ', 65000) . 'b'],
            'long list item' => ['- ' . str_repeat('a', 65000) . "\n- b"],
            'long continuation line' => ["- a\n  " . str_repeat('a ', 32000) . "\n- b"],
            'many continuation lines' => ["- a\n" . str_repeat("  a\n", 16000) . '- b'],
            'many ordered continuation lines' => ["1. a\n" . str_repeat("  a\n\n", 13000) . '2. b'],
            'list before spaces' => ["- a\n" . str_repeat(' ', 65000)],
            'long link' => ['[' . str_repeat('a', 30000) . '](' . str_repeat('a.b/', 8000) . ')'],
        ];
        $parts = ['[', '**a ', "- a\n\n\n", "- a\n  b\n", "1. a\n", "1. a\n  b\n", '`', "\n", '*a', '[a](b', '```', "# a\n", ' '];
        foreach ($parts as $part) {
            $texts['repeated ' . json_encode($part)] = [str_repeat($part, (int) (65535 / strlen($part)))];
        }

        return $texts;
    }

    /**
     * @test
     */
    public function it_logs_a_pattern_that_cannot_be_evaluated()
    {
        $this->patternsProperty()->setValue($this->detector, [
            'broken' => ['pattern' => '/^(?:a+)+$/', 'weight' => 50],
            'bold' => ['pattern' => '/\*\*b\*\*/', 'weight' => 10],
        ]);
        $text = str_repeat('a', 64) . ' **b**';
        $log = tempnam(sys_get_temp_dir(), 'log');
        $originalLog = ini_set('error_log', $log);
        $originalLimit = ini_set('pcre.backtrack_limit', '100');

        try {
            $score = $this->detector->getConfidenceScore($text);
            $features = $this->detector->analyzeFeatures($text);
            $messages = file_get_contents($log);
        } finally {
            ini_set('pcre.backtrack_limit', (string) $originalLimit);
            ini_set('error_log', (string) $originalLog);
            unlink($log);
        }

        $this->assertSame(10, $score);
        $this->assertSame(['bold'], array_keys($features));
        $this->assertStringContainsString('[Markdown-Support] Markdown pattern "broken" failed', $messages);
        $this->assertStringNotContainsString('aaa', $messages);
    }

    private function patternsProperty(): \ReflectionProperty
    {
        $property = new \ReflectionProperty(\MarkdownDetector::class, 'patterns');
        $property->setAccessible(true);

        return $property;
    }
}
