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
        $this->sources->setMigrated();
        self::assertTrue($this->sources->isMigrated());

        $this->sources->drop();

        self::assertNull(FakeDatabase::$sources);
        self::assertFalse((new MarkdownSources())->isMigrated());
        self::assertSame([], \Config::$values);
    }
}
