<?php

declare(strict_types=1);

namespace MarkdownSupport\Storage;

/**
 * Table with the Markdown source of thread entries, which are stored as HTML
 *
 * This file has to work with PHP 7.4: the plugin also has to know on versions that it does
 * not support whether entries of earlier versions are left, and it can be deleted there.
 */
final class MarkdownSources
{
    private const CONFIG_NAMESPACE = 'plugin.markdown-support';
    private const MIGRATED = 'entries_migrated';

    /** @var string */
    private $table;

    /** @var \Config|null */
    private $config = null;

    public function __construct()
    {
        $this->table = preg_replace('/thread_entry$/', 'markdown_source', THREAD_ENTRY_TABLE);
    }

    public function createTable(): bool
    {
        $created = db_query('CREATE TABLE IF NOT EXISTS ' . $this->table . ' ('
            . 'entry_id int(11) unsigned NOT NULL, '
            . 'source mediumtext NOT NULL, '
            . 'PRIMARY KEY (entry_id)'
            . ') DEFAULT CHARSET=utf8');
        if (!$created) {
            self::log('Failed to create the table ' . $this->table);
        }

        return (bool) $created;
    }

    public function save(int $entryId, string $source): bool
    {
        $saved = db_query('INSERT INTO ' . $this->table . ' (entry_id, source) VALUES ('
            . db_input((string) $entryId) . ', ' . db_input(self::removeUnsupported($source))
            . ') ON DUPLICATE KEY UPDATE source = VALUES(source)');
        if (!$saved) {
            self::log('Failed to save the Markdown source of entry ' . $entryId);
        }

        return (bool) $saved;
    }

    public function find(int $entryId): ?string
    {
        $result = db_query('SELECT source FROM ' . $this->table . ' WHERE entry_id = ' . db_input((string) $entryId));
        $row = $result ? db_fetch_array($result) : null;

        return $row ? (string) $row['source'] : null;
    }

    /**
     * Remove the sources of deleted entries: osTicket does not report them one by one
     */
    public function removeOrphans(): void
    {
        db_query('DELETE s FROM ' . $this->table . ' s LEFT JOIN ' . THREAD_ENTRY_TABLE . ' e ON e.id = s.entry_id'
            . ' WHERE e.id IS NULL');
    }

    /**
     * Whether no entry has the format "markdown" of earlier versions any more
     *
     * osTicket has no index on the format, so this is not looked up on each request.
     */
    public function isMigrated(): bool
    {
        return (bool) $this->getConfig()->get(self::MIGRATED);
    }

    public function setMigrated(): void
    {
        $this->getConfig()->set(self::MIGRATED, '1');
    }

    /**
     * Finish the migration if there is nothing to migrate, for example in a new installation
     *
     * @return bool Whether the migration is finished
     */
    public function finishMigration(): bool
    {
        if ($this->isMigrated()) {
            return true;
        }

        $result = db_query('SELECT id FROM ' . THREAD_ENTRY_TABLE
            . ' WHERE format = ' . db_input('markdown') . ' LIMIT 1');
        if (!$result || db_fetch_array($result) || !$this->createTable()) {
            return false;
        }
        $this->setMigrated();

        return true;
    }

    /**
     * Remove everything when the plugin is deleted
     */
    public function drop(): void
    {
        if (!db_query('DROP TABLE IF EXISTS ' . $this->table)) {
            self::log('Failed to delete the table ' . $this->table);
        }
        $this->getConfig()->destroy();
        $this->config = null;
    }

    /**
     * osTicket's connection does not support characters with 4 bytes, for example emoji.
     * The database would cut the text off there.
     */
    public static function removeUnsupported(string $text): string
    {
        return preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text) ?? $text;
    }

    private function getConfig(): \Config
    {
        if ($this->config === null) {
            $this->config = new \Config(self::CONFIG_NAMESPACE);
        }

        return $this->config;
    }

    private static function log(string $message): void
    {
        error_log('[Markdown-Support] ' . $message);
    }
}
