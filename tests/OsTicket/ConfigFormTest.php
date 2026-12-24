<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\OsTicket;

use PHPUnit\Framework\TestCase;

/**
 * The configuration form with the form classes and the template of osTicket
 */
final class ConfigFormTest extends TestCase
{
    /**
     * @testWith ["en_US", "Auto-convert requires Markdown Support to be enabled"]
     *           ["de", "Automatische Konvertierung erfordert, dass Markdown-Unterstützung aktiviert ist"]
     */
    public function testReasonIsShownAtTheOption(string $locale, string $message): void
    {
        $form = self::submit($locale, ['auto_convert_to_markdown']);

        self::assertFalse($form['valid']);
        self::assertSame(['auto_convert_to_markdown' => [$message]], self::findErrors($form['html']));
    }

    /**
     * @testWith [["enabled", "auto_convert_to_markdown"]]
     *           [["enabled"]]
     *           [["show_toolbar"]]
     *           [[]]
     */
    public function testOtherCombinationsAreValid(array $checkboxes): void
    {
        $form = self::submit('en_US', $checkboxes);

        self::assertTrue($form['valid']);
        self::assertSame([], self::findErrors($form['html']));
    }

    /**
     * @param list<string> $checkboxes Selected options
     * @return array{valid: bool, html: string}
     */
    private static function submit(string $locale, array $checkboxes): array
    {
        $command = [
            PHP_BINARY,
            '-d',
            'display_errors=1',
            dirname(__DIR__) . '/Support/config-form.php',
            realpath(getenv('OSTICKET_DIR')),
            $locale,
            ...$checkboxes,
        ];
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $exitCode);
        $output = implode("\n", $output);

        self::assertSame(0, $exitCode, $output);
        self::assertJson($output);

        return json_decode($output, true);
    }

    /**
     * @return array<string, list<string>> Messages per checkbox
     */
    private static function findErrors(string $html): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($document);

        $errors = [];
        foreach ($xpath->query('//div[@class="error"]') as $error) {
            $option = $xpath->evaluate('string(ancestor::div[@class="form-field"]//input/@value)', $error);
            $errors[$option][] = trim($error->textContent);
        }

        return $errors;
    }
}
