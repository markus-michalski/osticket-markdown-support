<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Storage;

use MarkdownSupport\Format\MarkdownRenderer;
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
        self::assertSame([], preg_grep('/thread_entry/', FakeDatabase::$log));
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

    /**
     * osTicket cannot show the entries that are left
     *
     * @testWith ["/^SELECT id, body/"]
     *           ["/id > \"100\"/"]
     *           ["/^UPDATE/"]
     *           ["/^SELECT GET_LOCK/"]
     */
    public function testFailedQueryDoesNotEndTheMigration(string $pattern): void
    {
        FakeDatabase::$markdownEntries = array_fill(1, 150, 'a');
        FakeDatabase::$failPattern = $pattern;

        self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertFalse($this->sources->isMigrated());
        self::assertSame([], FakeDatabase::$reported);
        self::assertSame(0, FakeDatabase::$heldLocks);
    }

    /**
     * More than the migration tries in one request
     */
    public function testManyEntriesThatCannotBeSavedDoNotBlockTheOthers(): void
    {
        FakeDatabase::$markdownEntries = array_fill(1, 30, 'a');
        FakeDatabase::$failPattern = '/^UPDATE.* WHERE id = "(1?\d|2[0-4])"$/s';

        self::captureLog(function (): void {
            for ($i = 0; $i < 3; $i++) {
                self::assertFalse($this->migrate());
            }
        });
        self::assertSame(range(1, 24), array_keys(FakeDatabase::$markdownEntries));

        // They are tried again
        FakeDatabase::$failPattern = '';
        self::assertTrue($this->migrate());
    }

    /**
     * Slow entries that cannot be saved must not use up the time of each request
     */
    public function testNextRequestContinuesAfterTheLastEntryIfTheTimeIsUp(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a', 2 => 'b'];
        FakeDatabase::$failPattern = '/^UPDATE.* WHERE id = "1"$/s';

        self::captureLog(function (): void {
            $this->migrate(0.0);
            $this->migrate(0.0);
        });

        self::assertSame([1 => 'a'], FakeDatabase::$markdownEntries);
    }

    /**
     * Without the answer, entries can be left that osTicket cannot show
     */
    public function testMigrationStaysOpenIfItIsUnknownWhetherEntriesAreLeft(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$failPattern = '/^(UPDATE|SELECT id FROM)/';

        $log = self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertFalse($this->sources->isMigrated());
        self::assertSame([], FakeDatabase::$reported);
        self::assertStringContainsString('Failed to look for entries that are not migrated yet: Reason', $log);
    }

    public function testSingleFailuresDoNotStopTheRequest(): void
    {
        FakeDatabase::$markdownEntries = array_fill(1, 40, 'a');
        FakeDatabase::$failPattern = '/^UPDATE.* WHERE id = "\d*[02468]"$/s';

        self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertCount(20, FakeDatabase::$markdownEntries);
    }

    public function testNothingIsReadIfAnotherRequestHasJustFinished(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        FakeDatabase::$onLock = function (): void {
            $this->sources->setMigrated(true);
        };

        self::assertTrue($this->migrate());

        self::assertSame([], preg_grep('/body/', FakeDatabase::$log));
    }

    /**
     * osTicket does not log it, because it would also send an email for each query
     */
    public function testReasonOfAFailedQueryIsLogged(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        foreach (['CREATE', 'INSERT INTO ost_markdown', 'SELECT id, body', 'UPDATE'] as $query) {
            FakeDatabase::$failPattern = '/^' . $query . '/';
            $log = self::captureLog(function (): void {
                $this->migrate();
            });

            self::assertStringContainsString(': Reason of the database', $log, $query);
        }
    }

    public function testEntryThatCannotBeSavedDoesNotBlockTheOthers(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a', 2 => 'b', 3 => 'c'];
        FakeDatabase::$failPattern = '/^UPDATE.* WHERE id = "1"$/s';

        self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertSame([1 => 'a'], FakeDatabase::$markdownEntries);
        self::assertFalse($this->sources->isMigrated());

        FakeDatabase::$failPattern = '';
        self::assertTrue($this->migrate());
    }

    /**
     * The migration runs on each page, also in the admin panel
     */
    public function testExceptionDoesNotStopOsTicket(): void
    {
        FakeDatabase::$markdownEntries = [1 => '![a](/file.php?key=' . str_repeat('a', 32) . ')', 2 => 'b'];
        FakeAttachments::$fail = true;

        $log = self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertSame([2], array_keys(FakeDatabase::$updates));
        self::assertStringContainsString('Failed to migrate entry 1: ', $log);
    }

    public function testBrokenDatabaseIsNotTriedForEachEntry(): void
    {
        FakeDatabase::$markdownEntries = array_fill(1, 50, 'a');
        FakeDatabase::$failPattern = '/^INSERT INTO ost_markdown/';

        $log = self::captureLog(function (): void {
            self::assertFalse($this->migrate());
        });

        self::assertSame(10, substr_count($log, 'Failed to save'));
    }

    /**
     * The table has no index on the format, and an entry can have 64 KB
     */
    public function testRequestsThatDoNotMigrateReadNoEntries(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->migrate();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        FakeDatabase::$locked = true;
        $this->migrate();

        self::assertSame([], preg_grep('/body/', FakeDatabase::$log));
    }

    public function testLockIsReleased(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a'];
        $this->migrate();

        $get = array_values(preg_grep('/GET_LOCK/', FakeDatabase::$log));
        $release = array_values(preg_grep('/RELEASE_LOCK/', FakeDatabase::$log));
        self::assertCount(1, $get);
        self::assertCount(1, $release);
        preg_match('/"[^"]+"/', $get[0], $name);
        self::assertStringContainsString($name[0], $release[0]);
    }

    /**
     * osTicket 1.18.0-1.18.4 shows any file whose key is in the HTML
     */
    public function testImagesOfOtherEntriesAreLeftOut(): void
    {
        $own = str_repeat('Ab', 16);
        $others = [str_repeat('c', 32), str_repeat('d', 32)];
        FakeAttachments::add(1, 7, '', $own);
        FakeAttachments::add(2, 8, '', $others[0]);
        FakeAttachments::add(3, 7, '', $others[1], 'image/png', 'T');
        FakeDatabase::$markdownEntries = [7 => ''];
        foreach ([strtolower($own), ...$others] as $key) {
            FakeDatabase::$markdownEntries[7] .= '![a](/file.php?key=' . $key . '&expires=1) ';
        }

        $this->migrate();

        $html = FakeDatabase::$updates[7]['body'];
        self::assertStringContainsString('src="cid:' . strtolower($own) . '"', $html);
        self::assertSame(2, substr_count($html, 'src=""'));
    }

    /**
     * An agent opens the entry for editing
     */
    public function testRequestedEntryIsMigratedFirst(): void
    {
        FakeDatabase::$markdownEntries = [1 => 'a', 2 => 'b'];
        FakeDatabase::$locked = true;

        self::assertFalse($this->migrate(2.0, 2));

        self::assertSame([1 => 'a'], FakeDatabase::$markdownEntries);
        self::assertSame([2 => 'b'], FakeDatabase::$sources);
    }

    /**
     * MarkdownRenderer shows an entry as plain text when its budget for the request is used
     * up, and the migration would store that
     */
    public function testRendererHasTimeForTheLastEntry(): void
    {
        $limit = (new \ReflectionClassConstant(EntryMigration::class, 'MAX_SECONDS'))->getValue();
        $entry = (new \ReflectionClassConstant(MarkdownRenderer::class, 'MAX_SECONDS'))->getValue();
        $request = (new \ReflectionClassConstant(MarkdownRenderer::class, 'MAX_SLOW_SECONDS'))->getValue();

        self::assertLessThanOrEqual($request, $limit + $entry);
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

    private function migrate(float $seconds = 2.0, ?int $firstId = null): bool
    {
        return (new EntryMigration($this->sources, new EntryStorage($this->sources), $seconds))->run($firstId);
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
