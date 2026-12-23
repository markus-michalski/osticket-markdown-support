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

    /** After so many failures in a row, the reason is probably the database and not the entry */
    private const MAX_FAILURES = 10;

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
     * @param int|null $firstId Entry that this request needs, it does not wait for the others
     * @return bool Whether no entry is left
     */
    public function run(?int $firstId = null): bool
    {
        if ($this->sources->isMigrated()) {
            return true;
        }

        // Submitted Markdown needs the rendering time itself
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            return $this->sources->finishMigration();
        }

        if ($firstId !== null && $this->sources->createTable()) {
            foreach ($this->findEntries(' AND id = ' . db_input((string) $firstId)) ?? [] as $id => $source) {
                $this->migrateEntry($id, $source);
            }
        }

        if (!$this->sources->lock()) {
            return false;
        }

        try {
            // Another request can have finished the migration since the first check
            return $this->sources->isMigrated()
                || ($this->sources->createTable() && $this->migrateAll() && $this->sources->setMigrated(true));
        } finally {
            $this->sources->unlock();
        }
    }

    /**
     * Whether the entry still has the format "markdown"
     */
    public function isPending(int $entryId): bool
    {
        return (bool) $this->findEntries(' AND id = ' . db_input((string) $entryId));
    }

    /**
     * Continues after the last entry of the previous request, so that entries that cannot be
     * saved do not block the others. They are tried again after the last entry.
     */
    private function migrateAll(): bool
    {
        $start = microtime(true);
        $lastId = $this->sources->getMigrationPosition();
        $failures = 0;
        do {
            $entries = $this->findEntries(' AND id > ' . db_input((string) $lastId)
                . ' ORDER BY id LIMIT ' . self::BATCH_SIZE);
            if ($entries === null) {
                return false;
            }

            foreach ($entries as $id => $source) {
                $lastId = $id;
                $failures = $this->migrateEntry($id, $source) ? 0 : $failures + 1;
                if ($failures >= self::MAX_FAILURES || microtime(true) - $start >= $this->maxSeconds) {
                    $this->sources->setMigrationPosition($lastId);
                    return false;
                }
            }
        } while ($entries !== []);

        $this->sources->setMigrationPosition(0);

        return $this->sources->hasUnmigratedEntries() === false;
    }

    /**
     * The migration runs on each page, so an entry must not stop osTicket
     */
    private function migrateEntry(int $id, string $source): bool
    {
        try {
            // osTicket keeps very long texts in a file. Their HTML was never filtered for this format.
            $html = $source === '' ? null : $this->storage->render($id, $source);

            return $html === null
                ? $this->storage->storeText($id, $source)
                : $this->storage->storeHtml($id, $html, $source);
        } catch (\Throwable $e) {
            error_log(sprintf('[Markdown-Support] Failed to migrate entry %d: %s', $id, $e->getMessage()));
            return false;
        }
    }

    /**
     * @param string $condition SQL that follows the condition for the format
     * @return array<int, string>|null Source per entry ID, null if the query failed
     */
    private function findEntries(string $condition): ?array
    {
        $result = db_query('SELECT id, body FROM ' . THREAD_ENTRY_TABLE
            . ' WHERE format = ' . db_input('markdown') . $condition, false);
        if (!$result) {
            MarkdownSources::logFailedQuery('Failed to read the entries that are not migrated yet');
            return null;
        }

        $entries = [];
        while ($row = db_fetch_array($result)) {
            $entries[(int) $row['id']] = (string) $row['body'];
        }

        return $entries;
    }
}
