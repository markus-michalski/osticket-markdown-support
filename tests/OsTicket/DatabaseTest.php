<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\OsTicket;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Storage\EntryMigration;
use MarkdownSupport\Storage\EntryStorage;
use MarkdownSupport\Storage\MarkdownSources;
use MarkdownSupport\Tests\Support\FakeThreadEntry;
use PHPUnit\Framework\TestCase;

/**
 * Runs the queries on a real database with osTicket's functions and tables
 *
 * Needs tests/bootstrap-osticket.php and an empty database: DB_HOST, DB_USER, DB_PASSWORD, DB_NAME
 */
final class DatabaseTest extends TestCase
{
    private MarkdownSources $sources;

    public static function setUpBeforeClass(): void
    {
        global $__db;

        // osTicket does not connect without a password
        self::assertInstanceOf(
            \mysqli::class,
            db_connect((string) getenv('DB_HOST'), (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'))
        );
        self::assertTrue($__db->select_db((string) getenv('DB_NAME')));

        $schema = (string) file_get_contents(INCLUDE_DIR . '../setup/inc/streams/core/install-mysql.sql');
        foreach (['config', 'thread_entry'] as $table) {
            self::assertSame(1, preg_match('/CREATE TABLE `%TABLE_PREFIX%' . $table . '` \(.*?;/s', $schema, $match));
            self::query('DROP TABLE IF EXISTS support_' . $table);
            self::query(str_replace('%TABLE_PREFIX%', 'support_', $match[0]));
        }
    }

    protected function setUp(): void
    {
        self::query('DROP TABLE IF EXISTS support_markdown_source');
        self::query('TRUNCATE support_thread_entry');
        self::query('TRUNCATE support_config');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->sources = new MarkdownSources();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
        $_POST = [];
        ConfigCache::resetInstance();
    }

    public function testSourceIsSavedReplacedAndFound(): void
    {
        self::addEntry(1, '<p>a</p>', 'html');
        $source = "**ä** `\\'\"` \u{1F600}\r\n" . str_repeat('x', 70000);

        self::assertTrue($this->sources->createTable());
        self::assertTrue($this->sources->createTable());
        self::assertTrue($this->sources->save(1, 'old'));
        self::assertTrue($this->sources->save(1, $source));

        self::assertSame(str_replace("\u{1F600}", '', $source), $this->sources->find(1));
        self::assertNull($this->sources->find(2));

        self::query('UPDATE support_thread_entry SET format = "text"');
        self::assertNull($this->sources->find(1));
    }

    public function testInvalidBytesDoNotCutTheSourceOff(): void
    {
        self::addEntry(1, 'a', 'html');
        $this->sources->createTable();

        self::assertTrue($this->sources->save(1, "a \xFF b"));

        self::assertSame("a \u{FFFD} b", $this->sources->find(1));
    }

    public function testSourcesOfDeletedEntriesAreRemoved(): void
    {
        self::addEntry(1, 'a', 'html');
        $this->sources->createTable();
        $this->sources->save(1, 'a');
        $this->sources->save(2, 'b');

        $this->sources->removeOrphans();

        self::assertSame([['entry_id' => '1']], self::select('SELECT entry_id FROM support_markdown_source'));
    }

    public function testEntriesAreMigrated(): void
    {
        for ($id = 1; $id <= 101; $id++) {
            self::addEntry($id, '**a** `<b>`', 'markdown');
        }
        self::addEntry(102, '**a**', 'text');

        self::assertTrue($this->migrate());

        self::assertSame(
            [
                ['format' => 'html', 'body' => '<p><strong>a</strong> <code><span>&lt;</span>b&gt;</code></p>', 'n' => '101'],
                ['format' => 'text', 'body' => '**a**', 'n' => '1'],
            ],
            self::select('SELECT format, body, COUNT(*) AS n FROM support_thread_entry GROUP BY format, body ORDER BY format')
        );
        self::assertSame('**a** `<b>`', $this->sources->find(101));
        self::assertSame(
            [['key' => 'entries_migrated', 'value' => '1'], ['key' => 'migration_position', 'value' => '0']],
            self::select('SELECT `key`, value FROM support_config'
                . ' WHERE namespace = "plugin.markdown-support" ORDER BY `key`')
        );
        self::assertFalse($this->sources->hasUnmigratedEntries());
    }

    /**
     * The database would replace the character or cut the text off
     */
    public function testEntitiesOfUnsupportedCharactersDoNotDamageTheText(): void
    {
        self::addEntry(1, 'a&#128512; **b**', 'markdown');

        self::assertTrue($this->migrate());

        self::assertSame(
            [['body' => '<p>a <strong>b</strong></p>']],
            self::select('SELECT body FROM support_thread_entry')
        );
    }

    /**
     * Auto-convert decides by the text that osTicket's filter leaves
     *
     * @testWith ["**a** and b", true]
     *           ["## a\n\n**b** 1 < 2 > 0", true]
     *           ["<p>Das ist <strong>x</strong> **fett**</p>", false]
     *           ["<h2>a</h2> **b**", false]
     *           ["**a**<br>b", false]
     *           ["**a** `<div>`", false]
     */
    public function testMarkdownIsDetectedUnlessTheStoredTextContainsTags(string $text, bool $isConverted): void
    {
        $stored = \Format::sanitize(\Format::editor_spacing($text), false, false);
        self::addEntry(1, $stored, 'html');
        $this->sources->createTable();
        ConfigCache::getInstance()->set('auto_convert_to_markdown', true);
        $_POST = ['response' => $text];

        (new ThreadEntryHandler(ConfigCache::getInstance(), new \MarkdownDetector()))
            ->onThreadEntryCreated(new FakeThreadEntry(1, 'R', $stored));

        self::assertSame($isConverted ? $stored : null, $this->sources->find(1));
        self::assertSame(
            !$isConverted,
            self::select('SELECT body FROM support_thread_entry') === [['body' => $stored]]
        );
    }

    public function testLockOfAnotherConnectionIsRespected(): void
    {
        self::addEntry(1, 'a', 'markdown');
        $other = $this->connectAgain();
        self::assertTrue($this->sources->lock());
        $this->sources->unlock();

        // The other connection takes the lock with the query of the plugin
        global $__db;
        [$own, $__db] = [$__db, $other];
        self::assertTrue($this->sources->lock());
        $__db = $own;
        self::assertFalse($this->sources->lock());
        self::assertFalse($this->migrate());
        self::assertTrue($this->sources->hasUnmigratedEntries());

        $__db = $other;
        $this->sources->unlock();
        $__db = $own;
        self::assertTrue($this->migrate());
        $other->close();
    }

    public function testStateOfTheMigrationCanBeSavedTwice(): void
    {
        foreach (['1' => true, '0' => false] as $value => $isMigrated) {
            self::assertTrue($this->sources->setMigrated($isMigrated));
            self::assertTrue($this->sources->setMigrated($isMigrated));
            self::assertSame([['value' => (string) $value]], self::select('SELECT value FROM support_config'));
            self::assertSame($isMigrated, $this->sources->isMigrated());
        }

        // Changed by another request
        self::query('UPDATE support_config SET value = "1"');
        self::assertTrue($this->sources->isMigrated());
    }

    public function testTimeOfTheCheckIsSaved(): void
    {
        self::assertTrue($this->sources->isCheckDue());
        $this->sources->setChecked();
        self::assertFalse($this->sources->isCheckDue());
    }

    public function testNothingRemainsAfterDeletingThePlugin(): void
    {
        $this->sources->createTable();
        $this->sources->drop();

        self::assertSame([], self::select('SHOW TABLES LIKE "support_markdown_source"'));
    }

    private function migrate(): bool
    {
        return (new EntryMigration($this->sources, new EntryStorage($this->sources)))->run();
    }

    private function connectAgain(): \mysqli
    {
        return new \mysqli(
            (string) getenv('DB_HOST'),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD'),
            (string) getenv('DB_NAME')
        );
    }

    private static function addEntry(int $id, string $body, string $format): void
    {
        self::query('INSERT INTO support_thread_entry (id, body, format, created, updated) VALUES ('
            . $id . ', ' . db_input($body) . ', ' . db_input($format) . ', NOW(), NOW())');
    }

    private static function query(string $sql): void
    {
        self::assertNotFalse(db_query($sql), $sql . ': ' . db_error());
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function select(string $sql): array
    {
        $result = db_query($sql);
        self::assertNotFalse($result, $sql . ': ' . db_error());
        $rows = [];
        while ($row = db_fetch_array($result)) {
            $rows[] = array_map('strval', $row);
        }

        return $rows;
    }
}
