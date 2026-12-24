<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Attachment rows and the queries sent to them, for the mock of osTicket's Attachment
 */
final class FakeAttachments
{
    /** @var array<int, array{id: int, object_id: int, body: string, key: string, type: string|null, object_type: string}> */
    public static array $rows = [];

    /** @var array<int, array<string, mixed>> Filter of each query */
    public static array $queries = [];

    /** Whether queries throw an exception */
    public static bool $fail = false;

    /** Number of rows read from the results */
    public static int $read = 0;

    public static function reset(): void
    {
        self::$rows = [];
        self::$queries = [];
        self::$read = 0;
        self::$fail = false;
    }

    /**
     * @param string|null $type MIME type, null if the file is missing
     * @param string $objectType Type of the object the file is attached to, 'H' for thread entries
     */
    public static function add(
        int $id,
        int $objectId,
        string $body,
        string $key,
        ?string $type = 'image/png',
        string $objectType = 'H'
    ): void {
        self::$rows[] = [
            'id' => $id,
            'object_id' => $objectId,
            'body' => $body,
            'key' => $key,
            'type' => $type,
            'object_type' => $objectType,
        ];
    }

    /**
     * @param array<string, mixed> $filter
     * @return \Generator<object> Reads the rows one by one, like osTicket
     */
    public static function find(array $filter): \Generator
    {
        if (self::$fail) {
            throw new \RuntimeException('Query failed');
        }
        self::$queries[] = $filter;
        $columns = ['type' => 'object_type', 'object_id' => 'object_id', 'thread_entry__body' => 'body'];
        foreach (self::$rows as $row) {
            foreach ($filter as $field => $value) {
                $matches = match ($field) {
                    'thread_entry__format' => $value === 'markdown',
                    'file__key__in' => in_array(strtolower($row['key']), array_map('strtolower', $value), true),
                    default => $row[$columns[$field]] === $value,
                };
                if (!$matches) {
                    continue 2;
                }
            }
            self::$read++;
            yield self::createAttachment($row);
        }
    }

    /**
     * @param array{id: int, key: string, type: string|null} $row
     */
    private static function createAttachment(array $row): object
    {
        $file = $row['type'] === null ? null : new class ($row) {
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
            public function __construct(private int $id, private ?object $file)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getFile(): ?object
            {
                return $this->file;
            }
        };
    }
}
