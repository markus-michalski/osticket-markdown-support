<?php

declare(strict_types=1);

namespace MarkdownSupport\Storage;

/**
 * Turns the entries of versions up to 2.3.0, which have the format "markdown", into HTML
 *
 * osTicket itself does not know this format. The entries are migrated during ordinary
 * requests, each one only for a short time.
 */
final class EntryMigration
{
    private const BATCH_SIZE = 100;

    /**
     * With more time, MarkdownRenderer would run out of its budget per request and show
     * slow entries as plain text, which would then be stored
     */
    private const MAX_SECONDS = 2.0;

    public function __construct(
        private MarkdownSources $sources,
        private EntryStorage $storage,
        private float $maxSeconds = self::MAX_SECONDS
    ) {
    }

    /**
     * @return bool Whether no entry is left
     */
    public function run(): bool
    {
        if ($this->sources->isMigrated()) {
            return true;
        }

        $entries = $this->findEntries(0);
        if (!$this->sources->createTable() || $entries === null) {
            return false;
        }

        if ($entries !== [] && !$this->migrateLocked($entries)) {
            return false;
        }
        $this->sources->setMigrated();

        return true;
    }

    /**
     * @param array<int, string> $entries
     */
    private function migrateLocked(array $entries): bool
    {
        // Submitted Markdown needs the rendering time itself
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' || !$this->lock()) {
            return false;
        }

        try {
            return $this->migrate($entries);
        } finally {
            db_query('SELECT RELEASE_LOCK(' . $this->getLockName() . ')');
        }
    }

    /**
     * @param array<int, string> $entries
     */
    private function migrate(array $entries): bool
    {
        $start = microtime(true);
        while ($entries !== []) {
            foreach ($entries as $id => $source) {
                if (!$this->migrateEntry($id, $source) || microtime(true) - $start >= $this->maxSeconds) {
                    return false;
                }
            }

            $entries = $this->findEntries((int) array_key_last($entries));
            if ($entries === null) {
                return false;
            }
        }

        return true;
    }

    private function migrateEntry(int $id, string $source): bool
    {
        // osTicket keeps very long texts in a file. Their HTML was never filtered for this format.
        $html = $source === '' ? null : $this->storage->render($id, $source);

        return $html === null
            ? $this->storage->storeText($id, $source)
            : $this->storage->storeHtml($id, $html, $source);
    }

    /**
     * @return array<int, string>|null Source per entry ID, null if the query failed
     */
    private function findEntries(int $afterId): ?array
    {
        $result = db_query('SELECT id, body FROM ' . THREAD_ENTRY_TABLE
            . ' WHERE format = ' . db_input('markdown') . ' AND id > ' . db_input((string) $afterId)
            . ' ORDER BY id LIMIT ' . self::BATCH_SIZE);
        if (!$result) {
            return null;
        }

        $entries = [];
        while ($row = db_fetch_array($result)) {
            $entries[(int) $row['id']] = (string) $row['body'];
        }

        return $entries;
    }

    private function lock(): bool
    {
        $result = db_query('SELECT GET_LOCK(' . $this->getLockName() . ', 0) AS locked');
        $row = $result ? db_fetch_array($result) : null;

        return (int) ($row['locked'] ?? 0) === 1;
    }

    /**
     * Locks apply to the whole database server
     */
    private function getLockName(): string
    {
        return db_input('markdown-' . md5((defined('DBNAME') ? DBNAME : '') . THREAD_ENTRY_TABLE));
    }
}
