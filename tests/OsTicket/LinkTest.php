<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\OsTicket;

use MarkdownSupport\Format\StoredHtml;
use PHPUnit\Framework\TestCase;

/**
 * osTicket creates links for addresses in the text when it shows an entry, also inside of
 * links that exist already
 */
final class LinkTest extends TestCase
{
    /**
     * @testWith ["`https://e.org/api?a=1&currency=EUR&timestamp=5`"]
     *           ["`see https://e.org/u?to=www.example.org&currency=1`"]
     *           ["`see https://e.org/u?email=max@example.org&currency=1`"]
     *           ["see https://e.org/u?email=max@example.org&x=1 ok"]
     *           ["see https://e.org/?u=http:///www.e.org ok"]
     *           ["see https://www.e.org/u?to=www.example.org ok"]
     *           ["[see ftp://e.org/x](https://e.org/a)"]
     *           ["[see www.e.org or https://e.org or max@e.org](https://e.org/a)"]
     */
    public function testOsTicketAddsNoSecondLink(string $markdown): void
    {
        $html = StoredHtml::fromMarkdown($markdown);

        self::assertSame(1, substr_count($html, '<a '));
        self::assertSame($html, \Format::clickableurls($html));
    }

    public function testOsTicketStillCreatesTheOtherLinks(): void
    {
        $html = \Format::clickableurls(StoredHtml::fromMarkdown('`GET https://e.org/?a=1&b=2`'));

        self::assertStringContainsString('<a href="https://e.org/?a=1&amp;b=2">https://e.org/?a=1&amp;b=2</a>', $html);
    }
}
