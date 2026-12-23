<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Collects the changes issued through osTicket's db_* functions
 */
final class FakeDatabase
{
    /** @var array<int, array<string, string>> Changed columns per entry ID */
    public static array $updates = [];

    /** @var string[] Queries that change entries by their format */
    public static array $queries = [];

    /** Whether queries fail */
    public static bool $fail = false;

    /** Pattern of queries that fail, empty for none */
    public static string $failPattern = '';

    /** @var array<int, string> Body of the entries with the format "markdown" */
    public static array $markdownEntries = [];

    /** @var array<int, string>|null Table with the Markdown sources, null if it does not exist */
    public static ?array $sources = [];

    /** Highest ID of all entries */
    public static int $lastEntryId = 0;

    /** Whether another request migrates the entries */
    public static bool $locked = false;

    /** Locks that are not released */
    public static int $heldLocks = 0;

    /** @var callable|null Called when a request asks for the lock */
    public static $onLock = null;

    /** @var string[] All queries */
    public static array $log = [];

    /** @var string[] Failed queries that osTicket logs and reports to the admin by email */
    public static array $reported = [];

    /** @var int[] Entries whose format is not HTML, so they have no usable source */
    public static array $textEntries = [];

    public static function reset(): void
    {
        self::$updates = [];
        self::$queries = [];
        self::$fail = false;
        self::$failPattern = '';
        self::$markdownEntries = [];
        self::$sources = [];
        self::$locked = false;
        self::$lastEntryId = 0;
        self::$onLock = null;
        self::$heldLocks = 0;
        self::$log = [];
        self::$reported = [];
        self::$textEntries = [];
        \Config::$values = [];
    }

    /**
     * @return bool|\ArrayIterator<int, array<string, mixed>> Rows of a SELECT query
     */
    public static function query(string $sql, bool $logError = true)
    {
        $result = self::execute($sql);
        if ($result === false && $logError) {
            self::$reported[] = $sql;
        }

        return $result;
    }

    /**
     * @return bool|\ArrayIterator<int, array<string, mixed>>
     */
    private static function execute(string $sql)
    {
        self::$log[] = $sql;
        if (self::$fail || (self::$failPattern !== '' && preg_match(self::$failPattern, $sql))) {
            return false;
        }

        if (strpos($sql, 'ost_markdown_source') !== false) {
            return self::querySources($sql);
        }
        if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(/', $sql, $match)) {
            self::$heldLocks += ($match[1] === 'GET' ? (self::$locked ? 0 : 1) : -1);
            if (self::$onLock !== null) {
                (self::$onLock)();
            }
            return new \ArrayIterator([['locked' => self::$locked ? '0' : '1']]);
        }
        if ($sql === 'SELECT id FROM ost_thread_entry WHERE format = "markdown" LIMIT 1') {
            return self::findMarkdownEntries(0, 1);
        }
        if (
            preg_match('/^SELECT value FROM ost_config WHERE namespace = "([^"]+)" AND `key` = "(\w+)"$/', $sql, $match)
        ) {
            $value = \Config::$values[$match[1]][$match[2]] ?? null;
            return new \ArrayIterator($value === null ? [] : [['value' => (string) $value]]);
        }
        if ($sql === 'SELECT MAX(id) AS id FROM ost_thread_entry') {
            return new \ArrayIterator([['id' => (string) self::$lastEntryId]]);
        }
        if (
            preg_match('/^SELECT id FROM ost_thread_entry WHERE format = "markdown" AND id > "(\d+)" LIMIT 1$/', $sql, $match)
        ) {
            return self::findMarkdownEntries((int) $match[1], 1);
        }
        if (
            preg_match('/^SELECT id(, body)? FROM ost_thread_entry'
            . ' WHERE format = "markdown" AND id = "(\d+)"$/', $sql, $match)
        ) {
            $id = (int) $match[2];
            $body = self::$markdownEntries[$id] ?? null;
            return new \ArrayIterator($body === null ? [] : [['id' => (string) $id, 'body' => $body]]);
        }
        if (
            preg_match('/^INSERT INTO ost_config \(namespace, `key`, value\) VALUES \("([^"]+)", "(\w+)", "(\d+)"\)'
            . ' ON DUPLICATE KEY UPDATE value = VALUES\(value\)$/', $sql, $match)
        ) {
            \Config::$values[$match[1]][$match[2]] = $match[3];
            return true;
        }
        if (
            preg_match('/^SELECT id, body FROM ost_thread_entry WHERE format = "markdown" AND id > "(\d+)"'
            . ' ORDER BY id LIMIT (\d+)$/', $sql, $match)
        ) {
            return self::findMarkdownEntries((int) $match[1], (int) $match[2]);
        }

        if (preg_match('/ WHERE format = "\w+"$/', $sql)) {
            self::$queries[] = $sql;
            self::$markdownEntries = [];
            return true;
        }

        if (!preg_match('/^UPDATE \S+ SET (.+) WHERE id = "(\d+)"$/s', $sql, $match)) {
            throw new \LogicException('Unexpected query: ' . $sql);
        }

        preg_match_all('/(\w+) = ("(?:[^"\\\\]++|\\\\.)*+")/s', $match[1], $columns, PREG_SET_ORDER);
        foreach ($columns as $column) {
            self::$updates[(int) $match[2]][$column[1]] = json_decode($column[2]);
        }
        if ((self::$updates[(int) $match[2]]['format'] ?? 'markdown') !== 'markdown') {
            unset(self::$markdownEntries[(int) $match[2]]);
        }

        return true;
    }

    /**
     * @return \ArrayIterator<int, array<string, mixed>>
     */
    private static function findMarkdownEntries(int $after, int $limit): \ArrayIterator
    {
        ksort(self::$markdownEntries);
        $rows = [];
        foreach (self::$markdownEntries as $id => $body) {
            if ($id > $after && count($rows) < $limit) {
                $rows[] = ['id' => (string) $id, 'body' => $body];
            }
        }

        return new \ArrayIterator($rows);
    }

    /**
     * @return bool|\ArrayIterator<int, array<string, mixed>>
     */
    private static function querySources(string $sql)
    {
        if (strpos($sql, 'CREATE TABLE IF NOT EXISTS ') === 0) {
            self::$sources = self::$sources ?? [];
            return true;
        }
        if ($sql === 'DROP TABLE IF EXISTS ost_markdown_source') {
            self::$sources = null;
            return true;
        }
        if (self::$sources === null) {
            return false;
        }
        if (
            preg_match('/^INSERT INTO \S+ \(entry_id, source\) VALUES \("(\d+)", (".*")\)'
            . ' ON DUPLICATE KEY UPDATE source = VALUES\(source\)$/s', $sql, $match)
        ) {
            self::$sources[(int) $match[1]] = json_decode($match[2]);
            return true;
        }
        if (
            preg_match('/^SELECT s\.source FROM ost_markdown_source s JOIN ost_thread_entry e ON e\.id = s\.entry_id'
            . ' WHERE s\.entry_id = "(\d+)" AND e\.format = "html"$/', $sql, $match)
        ) {
            $id = (int) $match[1];
            $isHtml = !isset(self::$markdownEntries[$id]) && !in_array($id, self::$textEntries, true);
            $source = $isHtml ? self::$sources[$id] ?? null : null;
            return new \ArrayIterator($source === null ? [] : [['source' => $source]]);
        }
        if (strpos($sql, 'DELETE s FROM ost_markdown_source s LEFT JOIN ost_thread_entry e') === 0) {
            return true;
        }

        throw new \LogicException('Unexpected query: ' . $sql);
    }
}
