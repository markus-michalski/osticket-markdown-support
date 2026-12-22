<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Minimal stand-in for osTicket's ThreadEntry (types: M, R, N)
 */
final class FakeThreadEntry
{
    private int $id;
    private string $type;
    private string $body;
    private string $format;

    public function __construct(int $id, string $type, string $body, string $format = 'html')
    {
        $this->id = $id;
        $this->type = $type;
        $this->body = $body;
        $this->format = $format;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function get(string $field): string
    {
        return $field === 'format' ? $this->format : '';
    }
}
