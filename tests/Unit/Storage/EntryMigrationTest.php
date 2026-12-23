<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Storage;

use MarkdownSupport\Format\StoredHtml;
use MarkdownSupport\Storage\EntryMigration;
use MarkdownSupport\Storage\EntryStorage;
use MarkdownSupport\Storage\MarkdownSources;
use MarkdownSupport\Tests\Support\FakeAttachments;
use MarkdownSupport\Tests\Support\FakeDatabase;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

final class EntryMigrationTest extends TestCase
{
    private MarkdownSources $sources;

    protected function setUp(): void
    {
        FakeDatabase::reset();
        FakeAttachments::reset();
        FakeDatabase::$sources = null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->sources = new MarkdownSources();
    }

    protected function tearDown(): void
    {
        FakeDatabase::reset();
        unset($_SERVER['REQUEST_METHOD']);
    }

    public function testEntriesBecomeHtmlAndKeepTheirSource(): void
    {
        FakeDatabase::$markdownEntries = [3 => '**a** `<b>`', 9 => '# T'];

        self::assertTrue($this->migrate());

        self::assertSame('html', FakeDatabase::$updates[3]['format']);
        self::assertSame(StoredHtml::fromMarkdown('**a** `<b>`'), FakeDatabase::$updates[3]['body']);
        self::assertSame(['body' => '<h1>T</h1>', 'format' => 'html'], FakeDatabase::$updates[9]);
        self::assertSame([3 => '**a** `<b>`', 9 => '# T'], FakeDatabase::$sources);
        self::assertTrue($this->sources->isMigrated());
    }

    public function testAllEntriesAreMigratedInSeveralBatches(): void
    {
        FakeDatabase::$markdownEntries = array_fill(1, 250, 'a');

        self::assertTrue($this->migrate());

        self::assertCount(250, FakeDatabase::$updates);
        self::assertSame([], FakeDatabase::$markdownEntries);
    }

    public function testTheRestFollowsInTheNextRequestIfTheTimeIsUp(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a', 2 => 'b'];

        self::assertFalse($this->migrate(0.0));
        self::assertCount(1, FakeDatabase::$markdownEntries);
        self::assertFalse($this->sources->isMigrated());

        self::assertFalse($this->migrate(0.0));
        self::assertTrue($this->migrate(0.0));
        self::assertSame([], FakeDatabase::$markdownEntries);
    }

    public function testNothingIsSearchedAfterTheMigration(): void
    {
        $this->migrate();
        FakeDatabase::$log = [];

        self::assertTrue($this->migrate());
        self::assertSame([], FakeDatabase::$log);
    }

    public function testOnlyOneRequestMigrates(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$locked = true;

        self::assertFalse($this->migrate());
        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * The migration would take the rendering time away from the submitted Markdown
     */
    public function testFormsAreNotDelayed(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        self::assertFalse($this->migrate());
        self::assertSame([], FakeDatabase::$updates);
    }

    /**
     * osTicket installs a plugin with a POST request
     */
    public function testNewInstallationIsFinishedImmediately(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        self::assertTrue($this->migrate());
        self::assertSame([], FakeDatabase::$sources);
    }

    /**
     * @dataProvider entryWithoutHtmlProvider
     */
    public function testEntriesThatCannotBeHtmlBecomeText(string $source): void
    {
        FakeDatabase::$markdownEntries = [4 => $source];

        self::assertTrue($this->migrate());

        self::assertSame(['body' => $source, 'format' => 'text'], FakeDatabase::$updates[4]);
        self::assertSame([], FakeDatabase::$sources);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function entryWithoutHtmlProvider(): array
    {
        return [
            'HTML is longer than the column' => [str_repeat('`<b>` ', 5000)],
            'nothing visible' => ['[a]: https://example.org'],
            'empty, osTicket has the text in a file' => [''],
        ];
    }

    public function testEntryIsNotChangedIfItsSourceCannotBeSaved(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$failPattern = '/^INSERT/';

        $log = self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertSame([], FakeDatabase::$updates);
        self::assertStringContainsString('Failed to save the Markdown source of entry 1', $log);
    }

    public function testFailedQueryDoesNotEndTheMigration(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$failPattern = '/^SELECT id, body/';

        self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertFalse($this->sources->isMigrated());
    }

    public function testNothingIsMigratedWithoutTheTable(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$failPattern = '/^CREATE/';

        $log = self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertSame([], FakeDatabase::$updates);
        self::assertStringContainsString('Failed to create the table ost_markdown_source', $log);
    }

    private function migrate(float $seconds = 2.0): bool
    {
        return (new EntryMigration($this->sources, new EntryStorage($this->sources), $seconds))->run();
    }

    private static function captureLog(callable $code): string
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', $file);
        try {
            $code();
            return (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }
    }
}
