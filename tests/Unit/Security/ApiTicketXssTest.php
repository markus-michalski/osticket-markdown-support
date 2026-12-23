<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Security;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Tests\Support\FakeDatabase;
use MarkdownSupport\Tests\Support\FakeThreadEntry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/database-functions.php';

/**
 * Markdown from the API is stored unescaped and has to be safe in each output
 *
 * @group security
 */
final class ApiTicketXssTest extends TestCase
{
    protected function tearDown(): void
    {
        ConfigCache::resetInstance();
    }

    /**
     * @dataProvider payloadProvider
     */
    public function testStoredSourceIsSafeInEachOutput(string $payload): void
    {
        FakeDatabase::$updates = [];
        ConfigCache::resetInstance();
        ConfigCache::getInstance()->set('auto_convert_to_markdown', true);
        $source = "**bold**\n\n" . $payload;
        $body = new \TextThreadEntryBody($source);
        $entry = new FakeThreadEntry(1, 'M', $body->getClean(), 'text');

        $handler = new ThreadEntryHandler(ConfigCache::getInstance(), new \MarkdownDetector());
        $handler->onTicketCreateBefore(null, ['message' => $body]);
        $handler->onThreadEntryCreated($entry);

        self::assertSame($source, FakeDatabase::$updates[1]['body'] ?? null);
        foreach (['html', 'email', 'pdf', false] as $output) {
            $html = $entry->getBodyObject()->display($output);
            self::assertStringContainsString('<strong>bold</strong>', $html);
            self::assertDoesNotMatchRegularExpression('/<(?:script|img|svg|iframe)\b/i', $html);
            self::assertDoesNotMatchRegularExpression('/<[^>]+(?:\son\w+\s*=|javascript:)/i', $html);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function payloadProvider(): array
    {
        return [
            'script' => ['<script>alert(1)</script>'],
            'event handler' => ['<img src=x onerror=alert(1)>'],
            'svg' => ['<svg/onload=alert(1)>'],
            'link target' => ['[a](javascript:alert(1))'],
            'escaped source' => ['&lt;script&gt;alert(1)&lt;/script&gt;'],
            'code' => ['`<script>alert(1)</script>`'],
            'attribute break-out' => ['[a](https://example.com/"onmouseover="alert(1))'],
        ];
    }
}
