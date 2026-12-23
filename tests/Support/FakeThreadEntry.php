<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Minimal stand-in for osTicket's ThreadEntry (types: M, R, N)
 */
final class FakeThreadEntry
{
    /** @var array<string, mixed> Loaded database row, public in osTicket's models */
    public array $ht;

    /** @var object|null Body object cached by osTicket */
    public ?object $_body = null;

    public function __construct(int $id, string $type, string $body, string $format = 'html')
    {
        $this->ht = ['id' => $id, 'type' => $type, 'body' => $body, 'format' => $format];
    }

    public function getId(): int
    {
        return $this->ht['id'];
    }

    public function getType(): string
    {
        return $this->ht['type'];
    }

    public function getBody(): string
    {
        return $this->ht['body'];
    }

    public function get(string $field): string
    {
        return (string) ($this->ht[$field] ?? '');
    }

    /**
     * Body object as osTicket's getBody() creates and caches it
     */
    public function getBodyObject(): object
    {
        if ($this->_body === null) {
            $this->_body = $this->ht['format'] === 'html'
                ? new \ThreadEntryBody($this->ht['body'], 'html')
                : new \TextThreadEntryBody($this->ht['body']);
        }

        return $this->_body;
    }
}
