<?php

declare(strict_types=1);

namespace MarkdownSupport\Storage;

/**
 * Table with the Markdown source of thread entries, which are stored as HTML
 *
 * osTicket would report each failed query to the admin by email, so they are only logged.
 *
 * This file has to work with PHP 7.4: the plugin also has to know on versions that it does
 * not support whether entries of earlier versions are left, and it can be deleted there.
 */
final class MarkdownSources
{
    private const CONFIG_NAMESPACE = 'plugin.markdown-support';
    private const MIGRATED = 'entries_migrated';
    private const POSITION = 'migration_position';
    private const CHECKED = 'last_checked_entry';

    /** @var string */
    private $table;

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
            . ') DEFAULT CHARSET=utf8', false);
        if (!$created) {
            self::logFailedQuery('Failed to create the table ' . $this->table);
        }

        return (bool) $created;
    }

    public function save(int $entryId, string $source): bool
    {
        $saved = db_query('INSERT INTO ' . $this->table . ' (entry_id, source) VALUES ('
            . db_input((string) $entryId) . ', ' . db_input(self::removeUnsupported($source))
            . ') ON DUPLICATE KEY UPDATE source = VALUES(source)', false);
        if (!$saved) {
            self::logFailedQuery('Failed to save the Markdown source of entry ' . $entryId);
        }

        return (bool) $saved;
    }

    /**
     * Get the source of an entry that shows its HTML
     */
    public function find(int $entryId): ?string
    {
        $result = db_query('SELECT s.source FROM ' . $this->table . ' s'
            . ' JOIN ' . THREAD_ENTRY_TABLE . ' e ON e.id = s.entry_id'
            . ' WHERE s.entry_id = ' . db_input((string) $entryId)
            . ' AND e.format = ' . db_input('html'), false);
        $row = $result ? db_fetch_array($result) : null;

        return $row ? (string) $row['source'] : null;
    }

    /**
     * Remove the sources of deleted entries: osTicket does not report them one by one
     */
    public function removeOrphans(): void
    {
        $removed = db_query('DELETE s FROM ' . $this->table . ' s'
            . ' LEFT JOIN ' . THREAD_ENTRY_TABLE . ' e ON e.id = s.entry_id'
            . ' WHERE e.id IS NULL', false);
        if (!$removed) {
            self::logFailedQuery('Failed to remove the sources of deleted entries');
        }
    }

    /**
     * Whether no entry has the format "markdown" of earlier versions any more
     *
     * osTicket has no index on the format, so this is not looked up on each request.
     */
    public function isMigrated(): bool
    {
        return $this->getState(self::MIGRATED) === 1;
    }

    public function setMigrated(bool $isMigrated): bool
    {
        return $this->setState(self::MIGRATED, $isMigrated ? 1 : 0);
    }

    /**
     * ID of the entry after which the migration continues
     */
    public function getMigrationPosition(): int
    {
        return $this->getState(self::POSITION);
    }

    public function setMigrationPosition(int $entryId): void
    {
        $this->setState(self::POSITION, $entryId);
    }

    /**
     * osTicket's Config keeps the first value of the request, but another request can change it
     */
    private function getState(string $key): int
    {
        $result = db_query('SELECT value FROM ' . CONFIG_TABLE
            . ' WHERE namespace = ' . db_input(self::CONFIG_NAMESPACE) . ' AND `key` = ' . db_input($key), false);
        $row = $result ? db_fetch_array($result) : null;

        return (int) ($row['value'] ?? 0);
    }

    /**
     * osTicket's Config would report an error if two requests add the key at the same time
     */
    private function setState(string $key, int $value): bool
    {
        $saved = db_query('INSERT INTO ' . CONFIG_TABLE . ' (namespace, `key`, value) VALUES ('
            . db_input(self::CONFIG_NAMESPACE) . ', ' . db_input($key) . ', ' . db_input((string) $value)
            . ') ON DUPLICATE KEY UPDATE value = VALUES(value)', false);
        if (!$saved) {
            self::logFailedQuery('Failed to save the state of the migration');
        }

        return (bool) $saved;
    }

    /**
     * Like hasUnmigratedEntries(), but looks at each entry only once: for regular checks after
     * the migration. The first one covers all entries, because a request that was running
     * during the update can have changed one.
     */
    public function findNewUnmigratedEntries(): ?bool
    {
        $result = db_query('SELECT MAX(id) AS id FROM ' . THREAD_ENTRY_TABLE, false);
        $row = $result ? db_fetch_array($result) : null;
        if (!$row) {
            return null;
        }

        $hasEntries = $this->hasUnmigratedEntries(' AND id > ' . db_input((string) $this->getState(self::CHECKED)));
        if ($hasEntries === false) {
            $this->setState(self::CHECKED, (int) $row['id']);
        }

        return $hasEntries;
    }

    /**
     * Whether an entry has the format "markdown", null if the query failed
     *
     * @param string $condition SQL that follows the condition for the format
     */
    public function hasUnmigratedEntries(string $condition = ''): ?bool
    {
        $result = db_query('SELECT id FROM ' . THREAD_ENTRY_TABLE
            . ' WHERE format = ' . db_input('markdown') . $condition . ' LIMIT 1', false);
        if (!$result) {
            self::logFailedQuery('Failed to look for entries that are not migrated yet');
        }

        return $result ? (bool) db_fetch_array($result) : null;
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

        return $this->hasUnmigratedEntries() === false && $this->createTable() && $this->setMigrated(true);
    }

    /**
     * Keep other requests from migrating entries or changing class.thread.php
     *
     * @param int $seconds Time to wait for the other request
     */
    public function lock(int $seconds = 0): bool
    {
        $result = db_query('SELECT GET_LOCK(' . $this->getLockName() . ', ' . $seconds . ') AS locked', false);
        $row = $result ? db_fetch_array($result) : null;

        return (int) ($row['locked'] ?? 0) === 1;
    }

    public function unlock(): void
    {
        db_query('SELECT RELEASE_LOCK(' . $this->getLockName() . ')', false);
    }

    /**
     * Locks apply to the whole database server
     */
    private function getLockName(): string
    {
        return db_input('markdown-' . md5((defined('DBNAME') ? DBNAME : '') . THREAD_ENTRY_TABLE));
    }

    /**
     * Remove everything when the plugin is deleted
     */
    public function drop(): void
    {
        if (!db_query('DROP TABLE IF EXISTS ' . $this->table, false)) {
            self::logFailedQuery('Failed to delete the table ' . $this->table);
        }
        (new \Config(self::CONFIG_NAMESPACE))->destroy();
    }

    /**
     * osTicket's connection does not support characters with 4 bytes, for example emoji.
     * The database would cut the text off there, and also at bytes that are not valid UTF-8.
     */
    public static function removeUnsupported(string $text): string
    {
        $text = htmlspecialchars_decode(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_NOQUOTES);

        return preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text) ?? $text;
    }

    /**
     * Log a query that was sent without osTicket's own error report
     */
    public static function logFailedQuery(string $message): void
    {
        error_log('[Markdown-Support] ' . $message . ': ' . db_error());
    }
}
