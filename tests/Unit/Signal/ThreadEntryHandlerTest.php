<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Signal;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Tests\Support\FakeDatabase;
use MarkdownSupport\Tests\Support\FakeThreadEntry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

/**
 * @covers \MarkdownSupport\Signal\ThreadEntryHandler
 * @covers \MarkdownSupport\Http\MarkdownPostProcessor
 */
final class ThreadEntryHandlerTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $originalPost;

    /** @var array<string, mixed> */
    private array $originalServer;

    protected function setUp(): void
    {
        $this->originalPost = $_POST;
        $this->originalServer = $_SERVER;
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        FakeDatabase::$updates = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        $_SERVER = $this->originalServer;
        ConfigCache::resetInstance();
    }

    /**
     * @dataProvider requestFieldProvider
     */
    public function testStoredBodyStaysUnchanged(string $field, string $type): void
    {
        $_POST = [$field => "<b>first</b>\n<i title=\"x\">second</i>"];

        $this->process([new FakeThreadEntry(1, $type, '<p>stored</p>')]);

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function requestFieldProvider(): array
    {
        return [
            'message field' => ['message', 'M'],
            'response field with message entry' => ['response', 'M'],
            'note field with message entry' => ['note', 'M'],
            'body field' => ['body', 'M'],
            'response field' => ['response', 'R'],
            'note field' => ['note', 'N'],
        ];
    }

    public function testMessageKeepsItsContentWhenNoteHasSeveralLines(): void
    {
        $_POST = ['format' => 'html', 'response' => '', 'note' => "<p>note</p>\n<p>more</p>"];

        $this->process([
            new FakeThreadEntry(1, 'M', '<p>message</p>'),
            new FakeThreadEntry(2, 'N', '<p>note</p><p>more</p>'),
        ]);

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testMarkdownIsRestoredPerEntryType(): void
    {
        $_POST = ['format' => 'markdown', 'response' => "**reply**\n\n- a", 'note' => "# note\n\ntext"];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'M', '<p>message</p>'),
            new FakeThreadEntry(2, 'R', $_POST['response']),
            new FakeThreadEntry(3, 'N', $_POST['note']),
        ], $processor);

        self::assertSame([
            2 => ['body' => "**reply**\n\n- a", 'format' => 'markdown'],
            3 => ['body' => "# note\n\ntext", 'format' => 'markdown'],
        ], FakeDatabase::$updates);
    }

    public function testMarkdownIsNotRestoredIntoOtherEntryOfSameType(): void
    {
        $_POST = ['format' => 'markdown', 'note' => '**agent note**'];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(5, 'N', $_POST['note']),
            new FakeThreadEntry(6, 'N', '<p>Ticket assigned</p>'),
        ], $processor);

        self::assertSame([5 => ['body' => '**agent note**', 'format' => 'markdown']], FakeDatabase::$updates);
    }

    /**
     * @dataProvider variableProvider
     */
    public function testExpandedVariablesAreKept(string $markdown, string $variable, string $value): void
    {
        $_POST = ['format' => 'markdown', 'response' => $markdown];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(7, 'R', str_replace($variable, $value, $_POST['response'])),
        ], $processor);

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function variableProvider(): array
    {
        return [
            'text' => ['Hello %{ticket.name}', '%{ticket.name}', 'Jane'],
            'link target' => ['[here](%{ticket.link})', '%{ticket.link}', 'https://example.com/1'],
            'after a less-than sign' => ['under <5 items, %{ticket.name}', '%{ticket.name}', 'Jane'],
        ];
    }

    public function testUnexpandedVariablesAreRestored(): void
    {
        $_POST = ['format' => 'markdown', 'response' => '**Hello** %{ticket.name}'];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([new FakeThreadEntry(7, 'R', $_POST['response'])], $processor);

        self::assertSame('**Hello** %{ticket.name}', FakeDatabase::$updates[7]['body'] ?? null);
    }

    public function testMessageOfWebFormKeepsItsMarkdown(): void
    {
        $markdown = "# T\n\n- a\n- b\n\n> q";
        $_POST = ['format' => ['a1b2c3d4e5f607' => 'markdown'], 'a1b2c3d4e5f607' => $markdown];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'M', $_POST['a1b2c3d4e5f607']),
            new FakeThreadEntry(2, 'N', '<p>assigned</p>'),
        ], $processor);

        self::assertSame([1 => ['body' => $markdown, 'format' => 'markdown']], FakeDatabase::$updates);
    }

    public function testMarkdownIsStoredWhenRichTextIsDisabled(): void
    {
        $markdown = "# T\n\n**a** & <b>";
        $_POST = ['format' => ['response' => 'markdown'], 'response' => $markdown];
        $processor = new MarkdownPostProcessor(static function (): bool {
            return false;
        });
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'R', htmlspecialchars($_POST['response']), 'text'),
        ], $processor);

        self::assertSame([1 => ['body' => $markdown, 'format' => 'markdown']], FakeDatabase::$updates);
    }

    public function testMixedFormatsOfOneFormAreStoredPerEntry(): void
    {
        $_POST = [
            'format' => ['response' => 'html', 'note' => 'markdown'],
            'response' => '<p>**reply**</p>',
            'note' => '**note**',
        ];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'M', '<p>message</p>'),
            new FakeThreadEntry(2, 'R', $_POST['response']),
            new FakeThreadEntry(3, 'N', $_POST['note']),
        ], $processor);

        self::assertSame([3 => ['body' => '**note**', 'format' => 'markdown']], FakeDatabase::$updates);
    }

    public function testSystemNoteKeepsItsFormatWhenTheNoteFieldIsEmpty(): void
    {
        $_POST = ['format' => ['response' => 'markdown', 'note' => 'markdown'], 'response' => '**a**', 'note' => ''];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([new FakeThreadEntry(4, 'N', '<b>created from thread entry</b>')], $processor);

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * For example the message of a new ticket with an internal note
     */
    public function testFieldsWithoutEntryTypeAreFoundByTheirText(): void
    {
        $_POST = [
            'format' => ['1234567890abcd' => 'markdown', '1234567890abcdef' => 'markdown', 'note' => 'markdown'],
            '1234567890abcd' => "# Field\n\n- a",
            '1234567890abcdef' => "# Comment\n\n- a",
            'note' => '**secret**',
        ];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'M', $_POST['1234567890abcdef']),
            new FakeThreadEntry(2, 'R', $_POST['1234567890abcd']),
            new FakeThreadEntry(3, 'M', $_POST['note']),
            new FakeThreadEntry(4, 'N', 'system note'),
        ], $processor);

        self::assertSame([
            1 => ['body' => "# Comment\n\n- a", 'format' => 'markdown'],
            2 => ['body' => "# Field\n\n- a", 'format' => 'markdown'],
        ], FakeDatabase::$updates);
    }

    /**
     * @param array<string, string> $formats
     * @testWith [{"1234567890abcd": "markdown", "response": "html"}, "# Hello", "<p>Hello</p>"]
     *           [{"1234567890abcd": "markdown"}, "# Hello", "<p>Hello</p>"]
     *           [{"1234567890abcd": "markdown", "response": "html"}, "![](a.png)", "<img src=\"b.png\">"]
     */
    public function testEntryWithOwnFieldNeverGetsTheTextOfAnotherField(
        array $formats,
        string $message,
        string $reply
    ): void {
        $_POST = ['format' => $formats, '1234567890abcd' => $message, 'response' => $reply];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([
            new FakeThreadEntry(1, 'M', $_POST['1234567890abcd']),
            new FakeThreadEntry(2, 'R', $reply),
        ], $processor);

        self::assertSame([1 => ['body' => $message, 'format' => 'markdown']], FakeDatabase::$updates);
    }

    /**
     * @param array<string, string> $formats
     * @dataProvider entryFormatProvider
     */
    public function testFormatIsTakenFromTheFieldOfTheEntry(array $formats, string $type, ?string $expected): void
    {
        $_POST = ['format' => $formats];

        $this->process([new FakeThreadEntry(5, $type, 'a')]);

        self::assertSame($expected === null ? [] : [5 => ['format' => $expected]], FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{array<string, string>, string, ?string}>
     */
    public static function entryFormatProvider(): array
    {
        return [
            'own field' => [['response' => 'text', 'note' => 'markdown'], 'R', 'text'],
            'format of another entry type' => [['note' => 'markdown'], 'M', null],
            'other field' => [['body' => 'markdown'], 'R', null],
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<int, array<string, string>> $expected
     * @dataProvider autoConvertProvider
     */
    public function testMarkdownIsDetectedInTheFieldOfTheEntry(array $post, array $expected): void
    {
        ConfigCache::getInstance()->set('auto_convert_to_markdown', true);
        $_POST = $post;

        $this->process([
            new FakeThreadEntry(1, 'R', 'reply'),
            new FakeThreadEntry(2, 'N', 'note'),
            new FakeThreadEntry(3, 'M', 'message'),
        ], null, new \MarkdownDetector());

        self::assertSame($expected, FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<int, array<string, string>>}>
     */
    public static function autoConvertProvider(): array
    {
        $markdown = "## Title\n\n**a** and **b**\n\n- c\n- d";

        return [
            'other field has a format' => [
                ['format' => ['note' => 'html'], 'response' => $markdown, 'note' => $markdown],
                [1 => ['format' => 'markdown']],
            ],
            'only another field contains Markdown' => [
                ['format' => ['response' => 'html'], 'response' => $markdown, 'note' => 'note'],
                [],
            ],
            'other field without entry type has a format' => [
                ['format' => ['1234567890abcd' => 'html'], 'response' => $markdown],
                [1 => ['format' => 'markdown']],
            ],
            'message copied by osTicket from a field with a format' => [
                ['format' => ['1234567890abcd' => 'html'], '1234567890abcd' => $markdown, 'message' => $markdown],
                [],
            ],
            'no format in the request' => [
                ['response' => $markdown, 'note' => '<p>plain <b>note</b></p>'],
                [1 => ['format' => 'markdown']],
            ],
            'edited entry without a format' => [
                ['body' => $markdown],
                [1 => ['format' => 'markdown'], 2 => ['format' => 'markdown'], 3 => ['format' => 'markdown']],
            ],
            'no Markdown in the field without a format' => [
                ['format' => ['note' => 'html'], 'response' => 'a', 'note' => $markdown],
                [],
            ],
        ];
    }

    public function testMarkdownIsNotDetectedWhenAutoConvertIsOff(): void
    {
        ConfigCache::getInstance()->set('auto_convert_to_markdown', false);
        $_POST = ['response' => "## Title\n\n**a** and **b**"];

        $this->process([new FakeThreadEntry(1, 'R', 'reply')], null, new \MarkdownDetector());

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testHtmlEntryRewrittenInMarkdownKeepsItsStructure(): void
    {
        $markdown = "# T\n\n- a\n- b";
        $_POST = ['format' => ['body' => 'markdown'], 'body' => $markdown];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([new FakeThreadEntry(9, 'N', $_POST['body'])], $processor);

        self::assertSame([9 => ['body' => $markdown, 'format' => 'markdown']], FakeDatabase::$updates);
    }

    public function testEditedMarkdownEntryKeepsItsSource(): void
    {
        $markdown = "# T\n\na \\*b\\* c\n\n```\nx\n\ny\n```";
        $_POST = ['body' => $markdown];
        $saved = (new \MarkdownThreadEntryBody($markdown))->getClean();

        $this->process([new FakeThreadEntry(9, 'N', $saved, 'markdown')]);

        self::assertSame($markdown, FakeDatabase::$updates[9]['body'] ?? null);
    }

    public function testEditedMarkdownEntryKeepsItsSourceAfterTheOsTicketFilter(): void
    {
        $_POST = ['body' => '`<script>a</script>` **b**'];
        $saved = \Format::sanitize((new \MarkdownThreadEntryBody($_POST['body']))->getClean());

        $this->process([new FakeThreadEntry(9, 'N', $saved, 'markdown')]);

        self::assertSame($_POST['body'], FakeDatabase::$updates[9]['body'] ?? null);
    }

    public function testEditedEntryStaysUnchangedWhenTextDiffers(): void
    {
        $_POST = ['body' => "other\ntext"];

        $this->process([
            new FakeThreadEntry(9, 'N', '<p>stored</p>', 'markdown'),
            new FakeThreadEntry(10, 'M', '<p>other text</p>', 'html'),
        ]);

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testLongEntitySequencesAreComparedQuickly(): void
    {
        $_POST = ['format' => 'markdown', 'message' => 'x'];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();
        $start = microtime(true);

        $this->process([
            new FakeThreadEntry(1, 'M', '&' . str_repeat('amp;', 60000) . 'lt;'),
            new FakeThreadEntry(2, 'M', '&' . str_repeat('#38;', 60000)),
        ], $processor);

        self::assertSame([], FakeDatabase::$updates);
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    /**
     * @dataProvider coreCleaningProvider
     */
    public function testMarkdownIsRestoredAfterCoreCleaning(string $markdown, callable $clean): void
    {
        $_POST = ['format' => 'markdown', 'response' => $markdown];
        $processor = new MarkdownPostProcessor();
        $processor->preProcess();

        $this->process([new FakeThreadEntry(8, 'R', $clean($_POST['response']))], $processor);

        self::assertSame($markdown, FakeDatabase::$updates[8]['body'] ?? null);
    }

    /**
     * @return array<string, array{string, callable}>
     */
    public static function coreCleaningProvider(): array
    {
        return [
            'whitespace changed' => ["a\n\nb **ü**", static function (string $html): string {
                return str_replace("\n", '', $html);
            }],
            'emoji removed' => ["done \u{1F600} now", static function (string $html): string {
                return str_replace("\u{1F600}", '', $html);
            }],
            'letter-like symbol removed' => ['1ª opción', static function (string $html): string {
                return str_replace('ª', '', $html);
            }],
            'osTicket filter' => ['`<script>a</script>` **b**', static function (string $html): string {
                return \Format::sanitize($html);
            }],
            'plain text mode' => ['**bold** & more', static function (string $html): string {
                return htmlspecialchars(htmlspecialchars($html));
            }],
        ];
    }

    /**
     * @param FakeThreadEntry[] $entries
     */
    private function process(
        array $entries,
        ?MarkdownPostProcessor $processor = null,
        ?object $detector = null
    ): void
    {
        $handler = new ThreadEntryHandler(ConfigCache::getInstance(), $detector, $processor);
        foreach ($entries as $entry) {
            $handler->keepSourceOfEditedEntry($entry);
            $handler->onThreadEntryCreated($entry);
        }
        if ($processor !== null) {
            $processor->restoreMarkdownInDatabase();
        }
    }
}
