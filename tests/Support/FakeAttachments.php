<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Attachment rows and the queries sent to them, for the mock of osTicket's Attachment
 */
final class FakeAttachments
{
    /** @var array<int, array{id: int, object_id: int, body: string, key: string, type: string}> */
    public static array $rows = [];

    /** @var array<int, array<string, mixed>> Filter of each query */
    public static array $queries = [];

    public static function reset(): void
    {
        self::$rows = [];
        self::$queries = [];
    }

    public static function add(int $id, int $entryId, string $body, string $key, string $type = 'image/png'): void
    {
        self::$rows[] = ['id' => $id, 'object_id' => $entryId, 'body' => $body, 'key' => $key, 'type' => $type];
    }

    /**
     * @param array<string, mixed> $filter
     * @return object[]
     */
    public static function find(array $filter): array
    {
        self::$queries[] = $filter;
        $columns = ['object_id' => 'object_id', 'thread_entry__body' => 'body'];
        $found = [];
        foreach (self::$rows as $row) {
            foreach ($filter as $field => $value) {
                $matches = match ($field) {
                    'type' => $value === 'H',
                    'thread_entry__format' => $value === 'markdown',
                    'file__key__in' => in_array(strtolower($row['key']), array_map('strtolower', $value), true),
                    default => $row[$columns[$field]] === $value,
                };
                if (!$matches) {
                    continue 2;
                }
            }
            $found[] = self::createAttachment($row);
        }

        return $found;
    }

    /**
     * @param array{id: int, key: string, type: string} $row
     */
    private static function createAttachment(array $row): object
    {
        $file = new class ($row) {
            public function __construct(private array $row)
            {
            }

            public function getKey(): string
            {
                return $this->row['key'];
            }

            public function getType(): string
            {
                return $this->row['type'];
            }

            public function getDownloadUrl(array $options = []): string
            {
                return '/file.php?' . http_build_query(['key' => strtolower($this->row['key'])] + $options);
            }
        };

        return new class ($row['id'], $file) {
            public function __construct(private int $id, private object $file)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getFile(): object
            {
                return $this->file;
            }
        };
    }
}
