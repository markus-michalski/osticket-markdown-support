<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;

final class MarkdownConfigTest extends TestCase
{
    /**
     * @dataProvider settingsProvider
     * @param array<string, bool> $stored
     * @param array<string, bool> $submitted
     */
    public function testAutoConvertNeedsMarkdownSupport(array $stored, array $submitted, bool $expected): void
    {
        $config = new \MarkdownConfig();
        foreach ($stored as $key => $value) {
            $config->set($key, $value);
        }
        $errors = [];

        self::assertSame($expected, $config->pre_save($submitted, $errors));
        self::assertSame($expected ? [] : ['auto_convert_to_markdown'], array_keys($errors));
    }

    /**
     * @return array<string, array{array<string, bool>, array<string, bool>, bool}>
     */
    public static function settingsProvider(): array
    {
        $on = ['enabled' => true, 'auto_convert_to_markdown' => true];
        $off = ['enabled' => false, 'auto_convert_to_markdown' => false];

        return [
            'both on' => [$off, $on, true],
            'both off' => [$on, $off, true],
            'only auto-convert' => [$on, ['enabled' => false, 'auto_convert_to_markdown' => true], false],
            'stored auto-convert' => [$on, ['enabled' => false], false],
            'stored support is off' => [$off, ['auto_convert_to_markdown' => true], false],
            'stored support is on' => [$on, ['auto_convert_to_markdown' => true], true],
        ];
    }
}
