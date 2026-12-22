<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Http;

use MarkdownSupport\Http\PreviewController;
use PHPUnit\Framework\TestCase;

final class PreviewControllerTest extends TestCase
{
    private const USER = true;

    /**
     * @dataProvider requestProvider
     *
     * @param mixed $markdown
     */
    public function testPreview(bool $signedIn, $markdown, int $status, ?string $html): void
    {
        [$actualStatus, $data] = (new PreviewController())->preview($signedIn, ['markdown' => $markdown]);

        self::assertSame($status, $actualStatus);
        self::assertSame($status === 200, $data['success']);
        self::assertSame($html, $data['html'] ?? null);
        self::assertSame($status !== 200, isset($data['error']));
    }

    /**
     * @return array<string, array{bool, mixed, int, string|null}>
     */
    public static function requestProvider(): array
    {
        return [
            'Markdown' => [self::USER, "# a\n\n**b**", 200, "<h1>a</h1>\n<p><strong>b</strong></p>"],
            'HTML is escaped' => [self::USER, '<b onx="y">', 200, '<p>&lt;b onx=&quot;y&quot;&gt;</p>'],
            'blank' => [self::USER, " \n", 200, ''],
            'zero' => [self::USER, '0', 200, '<p>0</p>'],
            'without session' => [!self::USER, 'a', 403, null],
            'missing' => [self::USER, null, 400, null],
            'list' => [self::USER, ['a'], 400, null],
            'too long' => [self::USER, str_repeat('a', 70000), 422, null],
        ];
    }

    public function testElementsKeepTheirAttributes(): void
    {
        [, $data] = (new PreviewController())->preview(true, ['markdown' => '![a](http://x "one two")']);

        self::assertStringContainsString('<img src="http://x" alt="a" title="one two" />', $data['html']);
    }
}
