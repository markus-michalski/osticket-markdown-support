<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Collects thread entry updates issued through osTicket's db_* functions
 */
final class FakeDatabase
{
    /** @var array<int, array<string, string>> Changed columns per entry ID */
    public static array $updates = [];

    /** @var string[] Queries that change entries by their format */
    public static array $queries = [];

    /** Whether queries fail */
    public static bool $fail = false;

    public static function query(string $sql): bool
    {
        if (self::$fail) {
            return false;
        }

        if (preg_match('/ WHERE format = "\w+"$/', $sql)) {
            self::$queries[] = $sql;
            return true;
        }

        if (!preg_match('/^UPDATE \S+ SET (.+) WHERE id = "(\d+)"$/s', $sql, $match)) {
            throw new \LogicException('Unexpected query: ' . $sql);
        }

        preg_match_all('/(\w+) = ("(?:[^"\\\\]|\\\\.)*")/s', $match[1], $columns, PREG_SET_ORDER);
        foreach ($columns as $column) {
            self::$updates[(int) $match[2]][$column[1]] = json_decode($column[2]);
        }

        return true;
    }
}
