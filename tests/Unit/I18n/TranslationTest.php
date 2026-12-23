<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\I18n;

use MarkdownSupport\Asset\EditorTexts;
use PHPUnit\Framework\TestCase;

/**
 * Compares the texts in the code with the translation files
 */
final class TranslationTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../';

    public function testEditorTextsMatchTheJavaScriptSources(): void
    {
        $source = '';
        foreach (glob(self::ROOT . 'js/src/*.js') as $file) {
            $source .= file_get_contents($file);
        }

        self::assertEqualsCanonicalizing(self::findTexts('/\bt\(/', $source), EditorTexts::ALL);
    }

    public function testGermanFileContainsExactlyTheTextsInUse(): void
    {
        // osTicket's German language pack is named "de"; "de_DE" falls back to it
        $german = require self::ROOT . 'i18n/de/LC_MESSAGES/markdown-support.mo.php';
        unset($german['']);
        $used = array_merge(
            EditorTexts::ALL,
            self::findTexts('/\$__\(/', (string) file_get_contents(self::ROOT . 'config.php'))
        );

        self::assertEqualsCanonicalizing(array_unique($used), array_keys($german));
        self::assertNotContains('', $german);
    }

    public function testErrorOfTheConfigurationIsTranslated(): void
    {
        $errors = [];
        $config = ['auto_convert_to_markdown' => true, 'enabled' => false];

        self::assertFalse((new \MarkdownConfig())->pre_save($config, $errors));
        self::assertSame(
            'Auto-convert requires Markdown Support to be enabled',
            $errors['auto_convert_to_markdown']
        );
    }

    /**
     * @return string[] Texts passed to a translation function; each call needs a literal
     */
    private static function findTexts(string $call, string $source): array
    {
        $source = (string) preg_replace('/(?:function t\(|\[\$__, |\* .*)[^\n]*/', '', $source);
        $literals = preg_match_all(substr($call, 0, -1) . "'((?:[^'\\\\\\\\]|\\\\\\\\.)*)'\\)/", $source, $matches);
        self::assertSame(preg_match_all($call, $source), $literals, 'Translated text is not a literal');

        return array_values(array_unique(array_map('stripslashes', $matches[1])));
    }
}
