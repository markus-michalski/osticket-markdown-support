<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Security;

use MarkdownSupport\Tests\Support\PluginWithoutDependencies;
use PHPUnit\Framework\TestCase;

/**
 * Without Parsedown, Markdown entries are shown as source and have to be escaped
 *
 * @group security
 */
final class MissingDependenciesXssTest extends TestCase
{
    public function testSourceIsEscapedInEveryOutput(): void
    {
        $installation = new PluginWithoutDependencies();
        try {
            $run = $installation->run(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$entry = build_entry("<script>alert(1)</script>\n<img src=x onerror=alert(1)>\n[x](javascript:alert(1))\n\"><svg onload=alert(1)>");
$result = [
    'default' => $entry->display(),
    'html' => $entry->display('html'),
    'email' => $entry->display('email'),
    'pdf' => $entry->display('pdf'),
    'toHtml' => $entry->toHtml(),
    'getClean' => $entry->getClean(),
];
PHP
            );
        } finally {
            $installation->remove();
        }

        self::assertSame(0, $run['exitCode'], $run['output']);
        self::assertCount(6, $run['result']);
        foreach ($run['result'] as $output => $html) {
            self::assertStringContainsString('&lt;script&gt;alert(1)', $html, $output);
            self::assertStringContainsString('&lt;img src=x', $html, $output);
            self::assertDoesNotMatchRegularExpression('/<(?!\/?(?:pre|div|br)\b)/i', $html, $output);
            self::assertStringNotContainsString('<a ', $html, $output);
        }
    }
}
