<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Signal;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Format\StoredHtml;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Tests\Support\FakeDatabase;
use MarkdownSupport\Tests\Support\FakeThreadEntry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

/**
 * Tickets created over the API: osTicket wraps the message in a body object
 * and stores a text message with escaped HTML
 */
final class ApiTicketMessageTest extends TestCase
{
    private const MARKDOWN = "# Title\n\nUse `a < b` & **c**";

    /** @var array<string, mixed> */
    private array $originalPost;

    private ThreadEntryHandler $handler;

    protected function setUp(): void
    {
        $this->originalPost = $_POST;
        $_POST = [];
        FakeDatabase::reset();
        ConfigCache::resetInstance();
        ConfigCache::getInstance()->set('auto_convert_to_markdown', true);
        $this->handler = new ThreadEntryHandler(ConfigCache::getInstance(), new \MarkdownDetector());
    }

    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        ConfigCache::resetInstance();
    }

    public function testMarkdownIsDetectedAndStoredWithItsSource(): void
    {
        $this->createTicket(self::MARKDOWN);

        self::assertStored(self::MARKDOWN);
    }

    public function testLoadedEntryIsUpdatedForEmailsAndSearch(): void
    {
        $entry = $this->textEntry(1, self::MARKDOWN);
        $entry->getBodyObject();

        $this->createTicket(self::MARKDOWN, [], $entry);

        self::assertSame('html', $entry->ht['format']);
        self::assertSame(StoredHtml::fromMarkdown(self::MARKDOWN), $entry->ht['body']);
        self::assertStringContainsString('<strong>c</strong>', $entry->getBodyObject()->display('email'));
    }

    public function testOrdinaryTextStaysText(): void
    {
        $this->createTicket('1. Januar 2025 war es');

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testNothingIsDetectedWhenTheOptionIsOff(): void
    {
        ConfigCache::getInstance()->set('auto_convert_to_markdown', false);

        $this->createTicket(self::MARKDOWN);

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testExplicitMarkdownNeedsNeitherOptionNorSyntax(): void
    {
        ConfigCache::getInstance()->set('auto_convert_to_markdown', false);

        $this->createTicket('a < b', ['format' => 'Markdown']);

        self::assertStored('a < b');
    }

    /**
     * @dataProvider otherFormatProvider
     * @param mixed $format
     */
    public function testOtherExplicitFormatIsLeftAsIs($format): void
    {
        $this->createTicket(self::MARKDOWN, ['format' => $format]);

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function otherFormatProvider(): array
    {
        return [
            'text' => ['text'],
            'plain' => ['plain'],
            'txt' => ['TXT'],
            'html' => ['html'],
            'unknown' => ['rtf'],
            'no string' => [['markdown']],
        ];
    }

    /**
     * The API Endpoints plugin accepts short names and does not replace them
     *
     * @dataProvider formatAliasProvider
     */
    public function testFormatAliasesOfTheApiAreKnown(string $alias, string $format): void
    {
        $_POST = ['message' => new \TextThreadEntryBody('text'), 'format' => $alias];
        $property = new \ReflectionProperty(ThreadEntryHandler::class, 'apiFormat');
        $property->setAccessible(true);

        $this->handler->onTicketCreateBefore(null, ['message' => $_POST['message']]);

        self::assertSame($format, $property->getValue($this->handler));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function formatAliasProvider(): array
    {
        return [
            'md' => ['md', 'markdown'],
            'upper case with spaces' => [' MD ', 'markdown'],
            'plain' => ['plain', 'text'],
            'txt' => ['txt', 'text'],
        ];
    }

    public function testMessageWithMarkdownAliasIsConverted(): void
    {
        $_POST = ['message' => new \TextThreadEntryBody('text'), 'format' => 'md'];

        $this->createTicket('text');

        self::assertStored('text');
    }

    /**
     * The API Endpoints plugin puts the parsed request into $_POST and passes
     * the ticket data without the format
     */
    public function testFormatFromParsedPostOnlyAppliesToTheMessage(): void
    {
        $_POST = ['message' => new \TextThreadEntryBody('text'), 'format' => 'markdown'];

        $this->createTicket('text');
        $this->handler->onThreadEntryCreated(new FakeThreadEntry(2, 'R', '<p>canned reply</p>'));

        self::assertStored('text');
    }

    public function testMessageIsUsedOnlyOnce(): void
    {
        $this->createTicket(self::MARKDOWN);
        $this->handler->onThreadEntryCreated($this->textEntry(2, self::MARKDOWN));

        self::assertSame([1], array_keys(FakeDatabase::$updates));
    }

    public function testOtherEntriesBeforeTheMessageAreSkipped(): void
    {
        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody(self::MARKDOWN)]);
        $this->handler->onThreadEntryCreated(new FakeThreadEntry(1, 'N', '<p>note</p>'));
        $this->handler->onThreadEntryCreated($this->textEntry(2, self::MARKDOWN));

        self::assertSame([2], array_keys(FakeDatabase::$updates));
    }

    public function testTextNoteBeforeTheMessageIsSkipped(): void
    {
        $message = $this->textEntry(2, self::MARKDOWN);

        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody(self::MARKDOWN)]);
        $this->handler->onThreadEntryCreated(new FakeThreadEntry(1, 'N', $message->getBody(), 'text'));
        $this->handler->onThreadEntryCreated($message);

        self::assertSame([2], array_keys(FakeDatabase::$updates));
    }

    public function testHtmlEntryWithTheSameBodyIsNotConverted(): void
    {
        $body = $this->textEntry(1, self::MARKDOWN)->getBody();

        $this->createTicket(self::MARKDOWN, [], new FakeThreadEntry(1, 'M', $body, 'html'));

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testMessageOfRejectedTicketIsNotWrittenToAnotherEntry(): void
    {
        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody(self::MARKDOWN)]);
        $this->handler->onThreadEntryCreated($this->textEntry(1, 'other message'));

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testNextTicketReplacesThePendingMessage(): void
    {
        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody(self::MARKDOWN)]);
        $this->handler->onTicketCreateBefore(null, ['message' => 'web form']);
        $this->handler->onThreadEntryCreated($this->textEntry(1, self::MARKDOWN));

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * @dataProvider emailProvider
     * @param array<string, mixed> $vars
     */
    public function testEmailsAreIgnored(array $vars): void
    {
        $this->createTicket(self::MARKDOWN, $vars);

        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function emailProvider(): array
    {
        return ['header' => [['header' => 'From: a']], 'message ID' => [['mid' => null]]];
    }

    public function testHtmlMessageIsIgnored(): void
    {
        $this->handler->onTicketCreateBefore(null, ['message' => new \ThreadEntryBody('**a**', 'html')]);
        $this->handler->onThreadEntryCreated(new FakeThreadEntry(1, 'M', '**a**'));

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testEmojiAreRemovedAsInOsTicket(): void
    {
        $this->createTicket("**done** \u{1F600}!");

        self::assertStored('**done** !');
    }

    public function testMessageCutByTheDatabaseIsConverted(): void
    {
        $source = "**done** \u{1F7E2} ok";

        $this->createTicket($source, [], new FakeThreadEntry(1, 'M', '**done** ', 'text'));

        self::assertStored('**done**  ok');
    }

    public function testMessageThatDoesNotFitTheColumnStaysText(): void
    {
        $this->createTicket('**a** ' . str_repeat("\u{E4}", 32765));

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testMessageStoredAsAttachmentStaysText(): void
    {
        $this->createTicket('**a**', [], new FakeThreadEntry(1, 'M', '', 'text'));

        self::assertSame([], FakeDatabase::$updates);
    }

    public function testFailedUpdateLeavesTheLoadedEntryUnchanged(): void
    {
        $entry = $this->textEntry(1, self::MARKDOWN);
        $log = ini_set('error_log', '/dev/null');
        FakeDatabase::$fail = true;

        try {
            $this->createTicket(self::MARKDOWN, [], $entry);
        } finally {
            FakeDatabase::$fail = false;
            ini_set('error_log', (string) $log);
        }

        self::assertSame('text', $entry->ht['format']);
        self::assertStringContainsString('&lt;', $entry->ht['body']);
    }

    public function testEntryWithoutPublicRowIsSupported(): void
    {
        $entry = new class {
            public function getId(): int
            {
                return 1;
            }

            public function getType(): string
            {
                return 'M';
            }

            public function get(string $field): string
            {
                return ['format' => 'text', 'body' => '**a**'][$field];
            }
        };

        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody('**a**')]);
        $this->handler->onThreadEntryCreated($entry);

        self::assertStored('**a**');
    }

    public function testMessageStaysTextIfItsHtmlDoesNotFitTheColumn(): void
    {
        $this->createTicket(str_repeat('`<b>` ', 5000), ['format' => 'markdown']);

        self::assertSame([], FakeDatabase::$updates);
        self::assertSame([], FakeDatabase::$sources);
    }

    public function testImagesOfOtherEntriesAreLeftOut(): void
    {
        $this->createTicket('![a](/file.php?key=' . str_repeat('c', 32) . ') **b**', ['format' => 'markdown']);

        self::assertStringContainsString('src=""', FakeDatabase::$updates[1]['body']);
    }

    private static function assertStored(string $source): void
    {
        self::assertSame(
            [1 => ['body' => StoredHtml::fromMarkdown($source), 'format' => 'html']],
            FakeDatabase::$updates
        );
        self::assertSame([1 => $source], FakeDatabase::$sources);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function createTicket(string $message, array $vars = [], ?FakeThreadEntry $entry = null): void
    {
        $this->handler->onTicketCreateBefore(null, ['message' => new \TextThreadEntryBody($message)] + $vars);
        $this->handler->onThreadEntryCreated($entry ?? $this->textEntry(1, $message));
    }

    private function textEntry(int $id, string $message): FakeThreadEntry
    {
        $stored = \Format::strip_emoticons((new \TextThreadEntryBody($message))->getClean());

        return new FakeThreadEntry($id, 'M', $stored, 'text');
    }
}
