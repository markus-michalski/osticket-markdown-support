<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Storage;

use MarkdownSupport\Storage\MarkdownSources;
use MarkdownSupport\Tests\Support\FakeDatabase;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

final class MarkdownSourcesTest extends TestCase
{
    private MarkdownSources $sources;

    protected function setUp(): void
    {
        FakeDatabase::reset();
        $this->sources = new MarkdownSources();
    }

    protected function tearDown(): void
    {
        FakeDatabase::reset();
    }

    public function testSourceIsFoundByItsEntry(): void
    {
        self::assertTrue($this->sources->save(3, "**a**\n\"b\" \\ 'c'"));

        self::assertSame("**a**\n\"b\" \\ 'c'", $this->sources->find(3));
        self::assertNull($this->sources->find(4));
    }

    /**
     * osTicket's database connection cuts the text off at such a character
     */
    public function testCharactersThatTheDatabaseCannotStoreAreLeftOut(): void
    {
        $this->sources->save(3, "done \u{1F600} now ª °");

        self::assertSame('done  now ª °', $this->sources->find(3));
    }

    public function testInvalidBytesDoNotCutTheSourceOff(): void
    {
        $this->sources->save(3, "a \xFF b \u{1F600}");

        self::assertSame("a \u{FFFD} b ", $this->sources->find(3));
    }

    /**
     * Its text would be saved in the wrong format
     */
    public function testSourceOfAnEntryInAnotherFormatIsNotFound(): void
    {
        $this->sources->save(3, 'a');
        FakeDatabase::$textEntries = [3];

        self::assertNull($this->sources->find(3));
    }

    /**
     * The key is unique: two requests can finish the migration at the same time
     */
    public function testMigrationCanBeFinishedTwiceAndReopened(): void
    {
        $this->sources->setMigrated(true);
        $this->sources->setMigrated(true);
        self::assertTrue($this->sources->isMigrated());

        $this->sources->setMigrated(false);
        self::assertFalse($this->sources->isMigrated());
    }

    /**
     * @testWith ["/^SELECT id FROM/"]
     *           ["/^CREATE/"]
     */
    public function testMigrationIsNotFinishedIfAQueryFails(string $pattern): void
    {
        FakeDatabase::$failPattern = $pattern;
        $log = ini_set('error_log', '/dev/null');
        try {
            self::assertFalse($this->sources->finishMigration());
        } finally {
            ini_set('error_log', (string) $log);
        }

        self::assertFalse($this->sources->isMigrated());
    }

    /**
     * osTicket reports failed queries by email, without the table on each request
     */
    public function testMissingTableIsNotReportedToTheAdmin(): void
    {
        FakeDatabase::$sources = null;
        FakeDatabase::$failPattern = '/^CREATE/';
        $log = ini_set('error_log', '/dev/null');
        try {
            $this->sources->createTable();
            $this->sources->save(3, 'a');
            $this->sources->find(3);
            $this->sources->removeOrphans();
            FakeDatabase::$fail = true;
            self::assertFalse($this->sources->setMigrated(true));
            self::assertFalse($this->sources->isMigrated());
            self::assertNull($this->sources->findNewUnmigratedEntries());
        } finally {
            ini_set('error_log', (string) $log);
        }

        self::assertSame([], FakeDatabase::$reported);
    }

    /**
     * osTicket has no index on the format, and cron runs every few minutes
     */
    public function testEachEntryIsCheckedOnlyOnceAfterTheMigration(): void
    {
        FakeDatabase::$lastEntryId = 50;
        self::assertFalse($this->sources->findNewUnmigratedEntries());
        self::assertStringContainsString('id > "0"', implode("\n", FakeDatabase::$log));

        FakeDatabase::$lastEntryId = 60;
        FakeDatabase::$markdownEntries = [55 => 'a'];
        FakeDatabase::$log = [];
        self::assertTrue($this->sources->findNewUnmigratedEntries());
        self::assertStringContainsString('id > "50"', implode("\n", FakeDatabase::$log));

        // Found until it is migrated
        self::assertTrue($this->sources->findNewUnmigratedEntries());
    }

    public function testTableHasOneRowPerEntryAndSpaceForLongSources(): void
    {
        $this->sources->createTable();

        self::assertSame(
            'CREATE TABLE IF NOT EXISTS ost_markdown_source (entry_id int(11) unsigned NOT NULL, '
                . 'source mediumtext NOT NULL, PRIMARY KEY (entry_id)) DEFAULT CHARSET=utf8',
            FakeDatabase::$log[0]
        );
    }

    public function testFailedQueryFindsNoSource(): void
    {
        FakeDatabase::$fail = true;

        self::assertNull($this->sources->find(3));
    }

    public function testSourcesOfDeletedEntriesAreRemoved(): void
    {
        $this->sources->removeOrphans();

        self::assertSame(
            ['DELETE s FROM ost_markdown_source s LEFT JOIN ost_thread_entry e ON e.id = s.entry_id'
                . ' WHERE e.id IS NULL'],
            FakeDatabase::$log
        );
    }

    public function testNothingRemainsAfterDeletingThePlugin(): void
    {
        $this->sources->setMigrated(true);
        self::assertTrue($this->sources->isMigrated());

        $this->sources->drop();

        self::assertNull(FakeDatabase::$sources);
        self::assertFalse((new MarkdownSources())->isMigrated());
        self::assertSame([], \Config::$values);
    }
}
