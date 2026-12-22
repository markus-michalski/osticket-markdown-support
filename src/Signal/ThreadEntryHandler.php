<?php

declare(strict_types=1);

namespace MarkdownSupport\Signal;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Format\TextFingerprint;
use MarkdownSupport\Http\MarkdownPostProcessor;

/**
 * ThreadEntryHandler - Handles thread entry creation signals
 *
 * Responsible for:
 * - Format detection and correction
 * - Auto-conversion to Markdown (when enabled)
 * - Keeping the Markdown source of edited entries
 * - Forwarding entries to MarkdownPostProcessor for DB restoration
 *
 * @package MarkdownSupport
 */
final class ThreadEntryHandler
{
    private ConfigCache $configCache;
    /** @var object|null Markdown detector with hasMarkdownSyntax() method */
    private ?object $detector;
    private ?MarkdownPostProcessor $postProcessor;

    /**
     * @param ConfigCache $configCache
     * @param object|null $detector Object with hasMarkdownSyntax($text, $threshold) method
     * @param MarkdownPostProcessor|null $postProcessor For Markdown DB restoration
     */
    public function __construct(
        ConfigCache $configCache,
        ?object $detector = null,
        ?MarkdownPostProcessor $postProcessor = null
    ) {
        $this->configCache = $configCache;
        $this->detector = $detector;
        $this->postProcessor = $postProcessor;
    }

    /**
     * Handle threadentry.created signal
     *
     * @param object $entry ThreadEntry object
     */
    public function onThreadEntryCreated(object $entry): void
    {
        // Record entry for Markdown DB restoration (shutdown function)
        $this->forwardEntryToPostProcessor($entry);

        // Detect and set format
        $format = $this->detectFormat();

        if ($format !== null) {
            $this->updateEntryFormat($entry, $format);
        }

        // Auto-convert to Markdown if enabled
        if ($this->shouldAutoConvert($entry)) {
            $this->autoConvertToMarkdown($entry);
        }
    }

    /**
     * Forward entry to PostProcessor for shutdown DB restoration
     */
    private function forwardEntryToPostProcessor(object $entry): void
    {
        if ($this->postProcessor === null || !$this->postProcessor->wasProcessed()) {
            return;
        }

        $entryId = $this->getEntryId($entry);
        if ($entryId !== null && method_exists($entry, 'getType')) {
            $this->postProcessor->recordEntry($entryId, (string) $entry->getType(), $this->getEntryBody($entry));
        }
    }

    /**
     * Keep the Markdown source when an existing Markdown entry was edited
     *
     * osTicket saves an edited entry as a new one with the rendered HTML as body
     * and the format of the old entry. New entries never start out as Markdown.
     * Entries can also be edited while the plugin is disabled.
     */
    public function keepSourceOfEditedEntry(object $entry): void
    {
        $source = $_POST['body'] ?? null;
        if (!is_string($source) || $source === '' || $this->getEntryFormat($entry) !== 'markdown') {
            return;
        }

        $rendered = (new \MarkdownThreadEntryBody($source))->getClean();
        $saved = $this->getEntryBody($entry);
        if (
            TextFingerprint::matches($rendered, $saved)
            || TextFingerprint::matches(\Format::sanitize($rendered), $saved)
        ) {
            $this->updateEntryBody($entry, $source);
        }
    }

    /**
     * Detect format from request data
     *
     * @return string|null Format if detected, null otherwise
     */
    private function detectFormat(): ?string
    {
        // Check POST data first
        if (isset($_POST['format']) && $_POST['format'] !== '') {
            return is_string($_POST['format']) ? $this->validateFormat($_POST['format']) : null;
        }

        // Check JSON body for API requests
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($contentType, 'application/json') !== false) {
            $jsonInput = file_get_contents('php://input');
            if ($jsonInput !== false) {
                $data = json_decode($jsonInput, true);
                if (isset($data['format']) && is_string($data['format']) && $data['format'] !== '') {
                    return $this->validateFormat($data['format']);
                }
            }
        }

        return null;
    }

    /**
     * Check if auto-conversion should be applied
     */
    private function shouldAutoConvert(object $entry): bool
    {
        // Only if enabled in config
        if (!$this->configCache->get('auto_convert_to_markdown', false)) {
            return false;
        }

        // Only if format was not explicitly set
        if (isset($_POST['format']) && $_POST['format'] !== '') {
            return false;
        }

        return true;
    }

    /**
     * Auto-convert entry to Markdown if content contains Markdown syntax
     */
    private function autoConvertToMarkdown(object $entry): void
    {
        if ($this->detector === null) {
            return;
        }

        $postBody = $this->getPostBody();
        if ($postBody === null) {
            return;
        }

        $threshold = (int) $this->configCache->get('auto_detect_threshold', 5);

        if ($this->detector->hasMarkdownSyntax($postBody, $threshold)) {
            $this->updateEntryFormat($entry, 'markdown');
        }
    }

    /**
     * Get body content from POST data
     */
    private function getPostBody(): ?string
    {
        $fields = ['response', 'note', 'message', 'body'];

        foreach ($fields as $field) {
            if (isset($_POST[$field]) && is_string($_POST[$field]) && $_POST[$field] !== '') {
                return $_POST[$field];
            }
        }

        return null;
    }

    /**
     * Get entry body via reflection or method call
     */
    private function getEntryBody(object $entry): string
    {
        if (method_exists($entry, 'getBody')) {
            return (string) $entry->getBody();
        }

        return '';
    }

    /**
     * Update entry body in database
     */
    private function updateEntryBody(object $entry, string $body): void
    {
        if (!defined('THREAD_ENTRY_TABLE') || !function_exists('db_input') || !function_exists('db_query')) {
            return;
        }

        $entryId = $this->getEntryId($entry);
        if ($entryId === null) {
            return;
        }

        $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET body = ' . db_input($body)
            . ' WHERE id = ' . db_input((string) $entryId);

        if (!db_query($sql)) {
            error_log('[Markdown-Support] Failed to keep Markdown source: ' . (function_exists('db_error') ? db_error() : 'unknown'));
        }
    }

    /**
     * Update entry format in database
     */
    private function updateEntryFormat(object $entry, string $format): void
    {
        if (!defined('THREAD_ENTRY_TABLE') || !function_exists('db_input') || !function_exists('db_query')) {
            return;
        }

        $entryId = $this->getEntryId($entry);
        if ($entryId === null) {
            return;
        }

        // Check current format
        $currentFormat = $this->getEntryFormat($entry);
        if ($currentFormat === $format) {
            return;
        }

        $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET format = ' . db_input($format)
            . ' WHERE id = ' . db_input($entryId);

        if (!db_query($sql)) {
            error_log('[Markdown-Support] Failed to update format: ' . (function_exists('db_error') ? db_error() : 'unknown'));
        }
    }

    /**
     * Get entry ID
     */
    private function getEntryId(object $entry): ?int
    {
        if (method_exists($entry, 'getId')) {
            return (int) $entry->getId();
        }

        return null;
    }

    /**
     * Get entry format
     */
    private function getEntryFormat(object $entry): string
    {
        if (method_exists($entry, 'get')) {
            return (string) $entry->get('format');
        }

        return '';
    }

    /**
     * Validate format value
     */
    private function validateFormat(string $format): string
    {
        $format = strtolower(trim($format));
        $validFormats = ['markdown', 'html', 'text'];

        return in_array($format, $validFormats, true) ? $format : 'html';
    }
}
