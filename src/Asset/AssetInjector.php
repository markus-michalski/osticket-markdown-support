<?php

declare(strict_types=1);

namespace MarkdownSupport\Asset;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Http\PreviewController;

/**
 * AssetInjector - Injects CSS/JS assets into osTicket pages
 *
 * Handles:
 * - CSS injection (in <head> for FOUC prevention)
 * - JavaScript injection (deferred for performance)
 * - Configuration injection (window.osTicketMarkdownConfig)
 * - Output buffer-based injection for pages without proper hooks
 *
 * @package MarkdownSupport
 */
final class AssetInjector
{
    private string $pluginUrl;
    private ConfigCache $configCache;

    /** @var callable(string): string */
    private $translate;

    /** @var callable(): bool */
    private $isRichTextEnabled;

    /**
     * @param callable(string): string|null $translate Called when the page is sent, because
     *     osTicket does not know the language of the user before
     * @param callable(): bool|null $isRichTextEnabled Whether osTicket expects HTML
     */
    public function __construct(
        string $pluginUrl,
        ConfigCache $configCache,
        ?callable $translate = null,
        ?callable $isRichTextEnabled = null
    ) {
        $this->isRichTextEnabled = $isRichTextEnabled ?? static function (): bool {
            return true;
        };
        $this->translate = $translate ?? static function (string $text): string {
            return $text;
        };
        $this->pluginUrl = rtrim($pluginUrl, '/');
        $this->configCache = $configCache;
    }

    /**
     * Check if current page needs Markdown editor assets
     *
     * @return bool True if page is ticket-related
     */
    public function isEditorPage(): bool
    {
        $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';

        // Pages that need the editor
        return in_array($script, ['tickets.php', 'ticket.php', 'open.php'], true)
            || ($script === 'ajax.php' && strpos($requestUri, 'ticket') !== false);
    }

    /**
     * Check if current request is AJAX
     *
     * @return bool True if AJAX request
     */
    public function isAjaxRequest(): bool
    {
        $xRequestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return strtolower($xRequestedWith) === 'xmlhttprequest';
    }

    /**
     * Get editor assets as HTML string
     *
     * @return string HTML with config, CSS, and JS tags
     */
    public function getAssetsHtml(): string
    {
        $config = $this->configCache;

        $defaultFormat = $config->get('default_format', 'markdown');
        $allowFormatSwitch = (bool) $config->get('allow_format_switch', true);
        $showToolbar = (bool) $config->get('show_toolbar', true);
        $version = $config->get('installed_version', '');

        // Build URLs with cache-busting
        $cacheParam = $version ? '?v=' . urlencode($version) : '';
        $cssUrl = $this->pluginUrl . '/css/markdown-editor.css' . $cacheParam;
        $jsUrl = $this->pluginUrl . '/js/markdown-editor.js' . $cacheParam;

        // Determine preview API URL
        $previewApiUrl = $this->getPreviewApiUrl();

        // Build HTML
        $html = $this->buildConfigScript($defaultFormat, $allowFormatSwitch, $showToolbar, $previewApiUrl);
        $html .= $this->buildCssTag($cssUrl);
        $html .= $this->buildJsTag($jsUrl);

        return $html;
    }

    /**
     * Inject assets directly (for use in Signal handlers)
     */
    public function injectAssets(): void
    {
        echo $this->getAssetsHtml();
    }

    /**
     * Output buffer callback to inject assets into HTML output
     *
     * @param string $buffer HTML output buffer
     * @return string Modified HTML with injected assets
     */
    public function injectAssetsIntoOutput(string $buffer): string
    {
        // Print (PDF) and export requests run through the same buffer
        if (!$this->isHtmlDocument($buffer)) {
            return $buffer;
        }

        // Prevent double injection
        if (strpos($buffer, 'window.osTicketMarkdownConfig') !== false) {
            return $buffer;
        }

        $assets = $this->getAssetsHtml();

        // Inject before </head> if possible
        if (stripos($buffer, '</head>') !== false) {
            return str_ireplace('</head>', $assets . '</head>', $buffer);
        }

        // Fallback: inject before </body>
        if (stripos($buffer, '</body>') !== false) {
            return str_ireplace('</body>', $assets . '</body>', $buffer);
        }

        return $buffer;
    }

    /**
     * Check whether the output is an HTML document, not binary data or a fragment
     *
     * It has to start with markup (after an optional BOM and whitespace),
     * which rules out PDF, ZIP and CSV data quoting HTML, and needs an <html> tag.
     */
    private function isHtmlDocument(string $buffer): bool
    {
        return preg_match('/^(?:\xEF\xBB\xBF)?\s*</', $buffer) === 1
            && preg_match('/<html[\s>]/i', $buffer) === 1;
    }

    /**
     * Build JavaScript config object
     */
    private function buildConfigScript(
        string $defaultFormat,
        bool $allowFormatSwitch,
        bool $showToolbar,
        string $previewApiUrl
    ): string {
        $config = [
            'defaultFormat' => $defaultFormat,
            'allowFormatSwitch' => $allowFormatSwitch,
            'showToolbar' => $showToolbar,
            'previewApiUrl' => $previewApiUrl,
            // Other rich text fields of clients are saved as HTML. Without rich text, only
            // custom fields with their own HTML option are left, and they need HTML
            'compactEditors' => self::isAgentPage() && ($this->isRichTextEnabled)(),
            'texts' => array_combine(EditorTexts::ALL, array_map($this->translate, EditorTexts::ALL)),
        ];

        return '<script>' . "\n"
            . 'window.osTicketMarkdownConfig = ' . json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';' . "\n"
            . '</script>' . "\n";
    }

    /**
     * Build CSS link tag
     */
    private function buildCssTag(string $url): string
    {
        return '<link rel="stylesheet" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . "\n";
    }

    /**
     * Build deferred JavaScript tag
     */
    private function buildJsTag(string $url): string
    {
        return '<script defer src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
    }

    /**
     * Get the preview URL below osTicket's ajax.php for agents or clients
     *
     * @return string Empty without a login, which the preview requires
     */
    private function getPreviewApiUrl(): string
    {
        if (!self::isAgentPage() && empty($GLOBALS['thisclient'])) {
            return '';
        }

        return (defined('ROOT_PATH') ? ROOT_PATH : '/')
            . (self::isAgentPage() ? 'scp/' : '')
            . 'ajax.php/' . PreviewController::ROUTE;
    }

    private static function isAgentPage(): bool
    {
        return defined('OSTSCPINC');
    }
}
