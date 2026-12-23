<?php

use MarkdownSupport\Format\EntryImages;
use MarkdownSupport\Format\MarkdownRenderer;

// Only load if ThreadEntryBody exists (production environment)
if (!class_exists('ThreadEntryBody')) {
    return;
}

// Load Parsedown library via Composer autoload
$autoload_file = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload_file)) {
    error_log('[Markdown-Support] Warning: Composer autoload not found');
    return;
}
require_once $autoload_file;

/**
 * MarkdownThreadEntryBody - Markdown formatter for osTicket thread entries
 *
 * Extends ThreadEntryBody to provide Markdown-to-HTML rendering with:
 * - 2-layer XSS protection (Parsedown SafeMode + Format::safe_html())
 * - Email/PDF export support
 * - Search indexing support
 * - Backward compatibility with text/html formats
 *
 * Security Architecture:
 * Layer 1: Parsedown SafeMode - Escapes inline HTML, blocks <script> tags
 * Layer 2: Format::safe_html() - Removes javascript: URLs and dangerous attributes
 */
class MarkdownThreadEntryBody extends ThreadEntryBody {

    /**
     * Constructor
     *
     * @param string $body Markdown content
     * @param array $options Options from osTicket; 'image_options' names the entry since 1.18.5
     */
    function __construct($body, $options=array()) {
        parent::__construct($body, 'markdown', $options);
    }

    /**
     * Display rendered Markdown as HTML
     *
     * This is the main rendering method called by osTicket when displaying
     * thread entries in UI, emails, and PDFs.
     *
     * Uploaded images are references (cid:) in the HTML. osTicket needs them to
     * attach the files when it saves the HTML, and for emails and PDFs. Only the
     * output for the browser ('html') gets URLs.
     *
     * @param string|bool $output Output mode: 'html', 'email', 'pdf', or false for HTML to be saved
     * @return string Rendered HTML
     */
    function display($output=false) {
        // Handle empty body
        if (empty($this->body)) {
            return '';
        }

        // CRITICAL: XSS Prevention Layer 1 - Parsedown SafeMode
        $html = MarkdownRenderer::render($this->body);

        // CRITICAL: XSS Prevention Layer 2 - osTicket's own filter
        // The HTML is already escaped, so it is not decoded again.
        $html = Format::safe_html(Format::localizeInlineImages($html), array('decode' => false));

        // Handle different output modes
        switch ($output) {
        case 'email':
            // Email clients need inline styles and safe HTML
            return $this->prepareForEmail($html);

        case 'pdf':
            // PDF export needs clean HTML without styles
            return $this->prepareForPdf($html);

        case 'html':
            // The browser cannot load references
            $entryId = $this->options['image_options']['object_id'] ?? null;
            return EntryImages::addUrls($html, $this->body, $entryId === null ? null : (int) $entryId);

        default:
            return $html;
        }
    }

    /**
     * Prepare HTML for email export
     *
     * @param string $html Sanitized HTML
     * @return string Email-ready HTML
     */
    function prepareForEmail($html) {
        // Future: Add inline CSS styles for better email rendering
        // For now, return sanitized HTML as-is
        return $html;
    }

    /**
     * Prepare HTML for PDF export
     *
     * @param string $html Sanitized HTML
     * @return string PDF-ready HTML
     */
    function prepareForPdf($html) {
        // PDF export needs clean HTML without external resources
        // Remove any remaining external links to images/scripts
        $html = preg_replace('/<img[^>]+src="https?:\/\/[^"]+"[^>]*>/i', '[Image]', $html);

        return $html;
    }

    /**
     * Get the HTML that osTicket shows in the browser
     *
     * @return string Rendered HTML
     */
    function toHtml() {
        return $this->display('html');
    }

    /**
     * Get searchable text for search indexing
     *
     * Converts Markdown → HTML → Plain Text for search indexing
     *
     * @return string Plain text without HTML tags
     */
    function getSearchable() {
        // Convert to HTML first
        $html = $this->display();

        // Strip HTML tags to get plain text
        return Format::html2text($html);
    }

    /**
     * Get the HTML that osTicket saves
     *
     * @return string Rendered HTML
     */
    function getClean() {
        return $this->display();
    }

    /**
     * Get body as plain text (for editing)
     *
     * Returns raw Markdown source, not rendered HTML
     *
     * @return string Raw Markdown content
     */
    function getOriginal() {
        return $this->body;
    }

    /**
     * Get type identifier
     *
     * @return string 'markdown'
     */
    function getType() {
        return 'markdown';
    }

    /**
     * Check if body is empty
     *
     * @return bool True if body is empty
     */
    function isEmpty() {
        return empty(trim((string)$this->body));
    }
}

/**
 * Factory method extension for ThreadEntryBody::fromFormattedText()
 *
 * This would be registered via a hook/filter if osTicket supported it.
 * For now, we rely on direct instantiation via 'new MarkdownThreadEntryBody()'
 */
if (!function_exists('markdown_thread_entry_factory')) {
    function markdown_thread_entry_factory($text, $format, $options) {
        if ($format === 'markdown') {
            return new MarkdownThreadEntryBody($text, $options);
        }
        return null; // Let osTicket handle other formats
    }
}
