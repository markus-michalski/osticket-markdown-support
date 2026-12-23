<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Asset;

use MarkdownSupport\Asset\AssetInjector;
use MarkdownSupport\Config\ConfigCache;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MarkdownSupport\Asset\AssetInjector
 */
final class AssetInjectorTest extends TestCase
{
    private ConfigCache $configCache;

    /** @var array<string, mixed> */
    private array $originalServer;

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
        ConfigCache::resetInstance();
        $this->configCache = ConfigCache::getInstance();
        $this->configCache->populate([
            'default_format' => 'markdown',
            'allow_format_switch' => true,
            'show_toolbar' => true,
            'installed_version' => '1.0.0',
        ]);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        unset($GLOBALS['thisclient']);
        ConfigCache::resetInstance();
    }

    /** @test */
    public function it_generates_config_script(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('window.osTicketMarkdownConfig', $html);
        $this->assertStringContainsString('"defaultFormat":"markdown"', $html);
        $this->assertStringContainsString('"allowFormatSwitch":true', $html);
        $this->assertStringContainsString('"showToolbar":true', $html);
    }

    /** @test */
    public function it_includes_css_tag_with_cache_busting(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('<link rel="stylesheet"', $html);
        $this->assertStringContainsString('markdown-editor.css?v=1.0.0', $html);
    }

    /** @test */
    public function it_includes_deferred_js_tag(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('<script defer src=', $html);
        $this->assertStringContainsString('markdown-editor.js?v=1.0.0', $html);
    }

    /** @test */
    public function it_escapes_urls_properly(): void
    {
        $this->configCache->set('installed_version', '1.0.0&test=<script>');

        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $html = $injector->getAssetsHtml();

        // URL encoding converts <script> to %3Cscript%3E
        $this->assertStringNotContainsString('><script>', $html);
        $this->assertStringContainsString('%3Cscript%3E', $html);
    }

    /** @test */
    public function it_injects_assets_before_head_closing_tag(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $buffer = '<html><head><title>Test</title></head><body></body></html>';

        $result = $injector->injectAssetsIntoOutput($buffer);

        $this->assertStringContainsString('osTicketMarkdownConfig', $result);
        // Assets should be before </head>
        $headEndPos = strpos($result, '</head>');
        $configPos = strpos($result, 'osTicketMarkdownConfig');
        $this->assertLessThan($headEndPos, $configPos);
    }

    /** @test */
    public function it_injects_assets_before_body_closing_tag_as_fallback(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $buffer = '<html><body><p>Content</p></body></html>';

        $result = $injector->injectAssetsIntoOutput($buffer);

        $this->assertStringContainsString('osTicketMarkdownConfig', $result);
        // Assets should be before </body>
        $bodyEndPos = strpos($result, '</body>');
        $configPos = strpos($result, 'osTicketMarkdownConfig');
        $this->assertLessThan($bodyEndPos, $configPos);
    }

    /** @test */
    public function it_prevents_double_injection(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $buffer = '<html><head>window.osTicketMarkdownConfig = {};</head></html>';

        $result = $injector->injectAssetsIntoOutput($buffer);

        // Should return unchanged (already injected)
        $this->assertSame($buffer, $result);
    }

    /**
     * @test
     * @dataProvider nonHtmlOutputProvider
     */
    public function it_leaves_output_without_an_html_document_unchanged(string $buffer): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);

        $this->assertSame($buffer, $injector->injectAssetsIntoOutput($buffer));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonHtmlOutputProvider(): array
    {
        return [
            'empty output' => [''],
            'PDF data' => ["%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<< /Type /Catalog >>\n%%EOF\n"],
            'PDF data containing HTML closing tags' => [
                "%PDF-1.4\n(<html><head></head><body></body></html>)\n%%EOF\n",
            ],
            'CSV export quoting an HTML mail' => [
                "Ticket,Subject\n1,\"<html><body>Hello</body></html>\"\n",
            ],
            'HTML fragment' => ['<div>Incomplete HTML'],
            'fragment with a closing body tag' => ['<p>Quoted </body> tag</p>'],
        ];
    }

    /** @test */
    public function it_injects_into_a_document_with_doctype_and_leading_whitespace(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $buffer = "\xEF\xBB\xBF\r\n<!DOCTYPE html>\n<HTML lang=\"de\"><HEAD></HEAD><BODY></BODY></HTML>";

        $result = $injector->injectAssetsIntoOutput($buffer);

        $this->assertStringContainsString('osTicketMarkdownConfig', $result);
    }

    /** @test */
    public function it_uses_default_values_when_config_missing(): void
    {
        $this->configCache->clear();
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);

        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('"defaultFormat":"markdown"', $html);
        $this->assertStringContainsString('markdown-editor.css', $html);
        // No version parameter when version is empty
        $this->assertStringNotContainsString('?v=', $html);
    }

    /**
     * @test
     * @dataProvider editorPageProvider
     */
    public function it_is_active_on_pages_with_ticket_editors(string $script, bool $expected): void
    {
        $_SERVER['SCRIPT_NAME'] = $script;
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);

        $this->assertSame($expected, $injector->isEditorPage());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function editorPageProvider(): array
    {
        return [
            'agent or client tickets' => ['/scp/tickets.php', true],
            'new ticket by a client' => ['/open.php', true],
            'client profile' => ['/profile.php', false],
        ];
    }

    /** @test */
    public function clients_get_the_editor_for_the_message_only(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);

        $this->assertStringContainsString('"compactEditors":false', $injector->getAssetsHtml());
    }

    /**
     * @test
     * @runInSeparateProcess
     */
    public function agents_get_compact_editors_and_the_preview(): void
    {
        define('OSTSCPINC', true);
        $html = (new AssetInjector('/plugins/markdown-support', $this->configCache))->getAssetsHtml();

        $this->assertStringContainsString('"compactEditors":true', $html);
        $this->assertStringContainsString('"previewApiUrl":"/scp/ajax.php/markdown/preview"', $html);
    }

    /**
     * @test
     * @runInSeparateProcess
     */
    public function agents_get_no_compact_editors_without_rich_text(): void
    {
        define('OSTSCPINC', true);
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache, null, static function (): bool {
            return false;
        });

        $this->assertStringContainsString('"compactEditors":false', $injector->getAssetsHtml());
    }

    /** @test */
    public function the_preview_is_only_offered_to_signed_in_clients(): void
    {
        $injector = new AssetInjector('/plugins/markdown-support', $this->configCache);
        $this->assertStringContainsString('"previewApiUrl":""', $injector->getAssetsHtml());

        $GLOBALS['thisclient'] = new \stdClass();
        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('"previewApiUrl":"/ajax.php/markdown/preview"', $html);
    }

    /** @test */
    public function editor_texts_are_translated_when_the_page_is_sent(): void
    {
        $language = 'en';
        $injector = new AssetInjector(
            '/plugins/markdown-support',
            $this->configCache,
            static function (string $text) use (&$language): string {
                return $language . ':' . $text . '</script>';
            }
        );
        $language = 'de';

        $html = $injector->getAssetsHtml();

        $this->assertStringContainsString('"Preview":"de:Preview', $html);
        $this->assertSame(2, substr_count($html, '</script>'), 'a text must not end the script');
    }
}
