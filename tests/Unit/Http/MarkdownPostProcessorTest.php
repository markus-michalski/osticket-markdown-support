<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Http;

use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Tests\Support\FakeDatabase;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

final class MarkdownPostProcessorTest extends TestCase
{
    private MarkdownPostProcessor $processor;

    /** @var array<string, mixed> */
    private array $originalPost;

    /** @var array<string, mixed> */
    private array $originalServer;

    protected function setUp(): void
    {
        FakeDatabase::$updates = [];
        $this->processor = new MarkdownPostProcessor();
        $this->originalPost = $_POST;
        $this->originalServer = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        $_SERVER = $this->originalServer;
    }

    public function testSkipsNonPostRequests(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();

        self::assertFalse($this->processor->wasProcessed());
        self::assertSame('**bold**', $_POST['response']);
    }

    public function testSkipsNonMarkdownFormat(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'html';
        $_POST['response'] = '<b>bold</b>';

        $this->processor->preProcess();

        self::assertFalse($this->processor->wasProcessed());
        self::assertSame('<b>bold</b>', $_POST['response']);
    }

    public function testSkipsWhenFormatMissing(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_POST['format']);
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();

        self::assertFalse($this->processor->wasProcessed());
    }

    public function testConvertsResponseFieldToHtml(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold text**';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
        self::assertStringContainsString('<strong>bold text</strong>', $_POST['response']);
        self::assertSame('html', $_POST['format']);
    }

    public function testConvertsNoteFieldToHtml(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['note'] = '# Heading';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
        self::assertStringContainsString('<h1>Heading</h1>', $_POST['note']);
    }

    public function testConvertsMessageFieldToHtml(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['message'] = '**bold**';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
        self::assertSame('html', $_POST['format']);
    }

    public function testOriginalMarkdownIsRestored(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold text**';

        $this->processor->preProcess();

        self::assertSame(['**bold text**'], $this->restore($this->processor, ['R' => $_POST['response']]));
    }

    public function testEntryOfAnotherTypeIsNotRestored(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();

        self::assertSame([], $this->restore($this->processor, ['N' => $_POST['response']]));
    }

    public function testRecordEntryIgnoredWhenNotProcessed(): void
    {
        $this->processor->recordEntry(42, 'R', 'bold');
        self::assertFalse($this->processor->wasProcessed());
    }

    public function testFailedRestoreIsLogged(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold**';
        $this->processor->preProcess();
        $this->processor->recordEntry(42, 'R', $_POST['response']);
        $file = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', $file);
        FakeDatabase::$fail = true;

        try {
            $this->processor->restoreMarkdownInDatabase();
            $log = file_get_contents($file);
        } finally {
            FakeDatabase::$fail = false;
            ini_set('error_log', (string) $previous);
            unlink($file);
        }

        self::assertStringContainsString('Failed to restore Markdown for entry 42', $log);
    }

    public function testRestoreSkipsWithoutEntry(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();
        // Don't record an entry — restore should be no-op
        $this->processor->restoreMarkdownInDatabase();

        self::assertTrue($this->processor->wasProcessed());
    }

    public function testRestoreSkipsWithoutProcessing(): void
    {
        $this->processor->restoreMarkdownInDatabase();
        self::assertFalse($this->processor->wasProcessed());
    }

    public function testSkipsEmptyFields(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '';
        $_POST['note'] = '**bold**';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
        self::assertSame(['**bold**'], $this->restore($this->processor, ['R' => '', 'N' => $_POST['note']]));
    }

    public function testHandlesCaseInsensitiveFormat(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'Markdown';
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
    }

    public function testHandlesFormatWithWhitespace(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = '  markdown  ';
        $_POST['response'] = '**bold**';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
    }

    public function testMultipleFieldsProcessed(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['format'] = 'markdown';
        $_POST['response'] = '**response**';
        $_POST['note'] = '*note*';

        $this->processor->preProcess();

        self::assertTrue($this->processor->wasProcessed());
        self::assertStringContainsString('<strong>response</strong>', $_POST['response']);
        self::assertStringContainsString('<em>note</em>', $_POST['note']);
        self::assertSame(
            ['**response**', '*note*'],
            $this->restore($this->processor, ['R' => $_POST['response'], 'N' => $_POST['note']])
        );
    }

    public function testFieldsThatAreNotTextAreIgnored(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => 'markdown', 'response' => ['a'], 'note' => '**b**'];

        (new MarkdownPostProcessor())->preProcess();

        self::assertSame(['a'], $_POST['response']);
        self::assertStringContainsString('<strong>b</strong>', $_POST['note']);
    }

    public function testFormatThatIsNotTextIsIgnored(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['markdown'], 'note' => '**b**'];

        (new MarkdownPostProcessor())->preProcess();

        self::assertSame('**b**', $_POST['note']);
    }

    public function testOnlyFieldsInMarkdownFormatAreConverted(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'format' => ['response' => 'html', 'note' => 'markdown'],
            'response' => '<p>**a**</p>',
            'note' => '**b**',
        ];

        $this->processor->preProcess();

        self::assertSame('<p>**a**</p>', $_POST['response']);
        self::assertStringContainsString('<strong>b</strong>', $_POST['note']);
        self::assertSame(['response' => 'html', 'note' => 'html'], $_POST['format']);
        self::assertSame(
            ['**b**'],
            $this->restore($this->processor, ['R' => $_POST['response'], 'N' => $_POST['note']])
        );
    }

    public function testFormatOfEmptyFieldIsDropped(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['response' => 'markdown', 'note' => 'markdown'], 'response' => '**a**', 'note' => ''];

        $this->processor->preProcess();

        self::assertSame(['response' => 'html'], $_POST['format']);
    }

    public function testFieldFormatsThatAreNotTextAreIgnored(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['note' => ['markdown']], 'note' => '**b**'];

        $this->processor->preProcess();

        self::assertSame('**b**', $_POST['note']);
    }

    /**
     * osTicket names the message field in web forms with a hash, a digits-only one is an integer key
     *
     * @testWith ["12345678901234"]
     *           ["1234567890abcd"]
     *           ["1234567890abcdef"]
     *           ["comments"]
     *           ["body"]
     *           ["signature"]
     */
    public function testEveryFieldInMarkdownFormatIsConverted(string $name): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => [$name => 'markdown'], $name => "# T\n\n- a\n- b"];

        $this->processor->preProcess();

        self::assertStringContainsString('<li>a</li>', $_POST[$name]);
        self::assertSame(["# T\n\n- a\n- b"], $this->restore($this->processor, ['M' => $_POST[$name]]));
    }

    public function testRequestVariablesAreConvertedOnlyIfTheyAreTheSameText(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['comments' => 'markdown', 'note' => 'markdown'], 'comments' => '**a**', 'note' => '**b**'];
        $_REQUEST = ['comments' => '**a**', 'note' => 'from the URL'];

        $this->processor->preProcess();
        $request = $_REQUEST;
        $_REQUEST = [];

        self::assertSame(['comments' => $_POST['comments'], 'note' => 'from the URL'], $request);
        self::assertStringContainsString('<strong>a</strong>', $request['comments']);
    }

    public function testMarkdownWithoutVisibleTextIsNotConverted(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['note' => 'markdown'], 'note' => '[a]: https://example.org'];

        $this->processor->preProcess();

        self::assertSame(['format' => [], 'note' => '[a]: https://example.org'], $_POST);
        self::assertFalse($this->processor->wasProcessed());
    }

    /**
     * Without rich text, osTicket stores and mails the submitted text as it is
     */
    public function testMarkdownIsNotReplacedWhenRichTextIsDisabled(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['response' => 'markdown'], 'response' => '**a** <b>'];
        $processor = new MarkdownPostProcessor(static function (): bool {
            return false;
        });

        $processor->preProcess();

        self::assertSame(['format' => ['response' => 'text'], 'response' => '**a** <b>'], $_POST);
        self::assertSame(['**a** <b>'], $this->restore($processor, ['R' => $_POST['response']]));
    }

    /**
     * @testWith [["markdown", "markdown", "markdown"], 1]
     *           [["html", "html", "html"], 0]
     *
     * @param string[] $formats
     */
    public function testRichTextSettingIsReadOncePerRequest(array $formats, int $expected): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $fields = ['response', 'note', 'comments'];
        $_POST = array_fill_keys($fields, '**a**') + ['format' => array_combine($fields, $formats)];
        $calls = 0;

        (new MarkdownPostProcessor(static function () use (&$calls): bool {
            $calls++;
            return true;
        }))->preProcess();

        self::assertSame($expected, $calls);
    }

    /**
     * @param array<string, string> $savedBodies Text of the created entries per entry type
     * @return string[] Markdown written to these entries
     */
    private function restore(MarkdownPostProcessor $processor, array $savedBodies): array
    {
        $id = 0;
        foreach ($savedBodies as $type => $body) {
            $processor->recordEntry(++$id, $type, $body);
        }
        $processor->restoreMarkdownInDatabase();

        return array_column(FakeDatabase::$updates, 'body');
    }
}
