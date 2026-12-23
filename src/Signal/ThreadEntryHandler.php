<?php

declare(strict_types=1);

namespace MarkdownSupport\Signal;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Format\TextFingerprint;
use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Http\SubmittedFormats;

/**
 * ThreadEntryHandler - Handles thread entry creation signals
 *
 * Responsible for:
 * - Format detection and correction
 * - Auto-conversion to Markdown (when enabled)
 * - Markdown messages of tickets created over the API
 * - Keeping the Markdown source of edited entries
 * - Forwarding entries to MarkdownPostProcessor for DB restoration
 *
 * @package MarkdownSupport
 */
final class ThreadEntryHandler
{
    /** Size of the body column (TEXT) in bytes */
    private const MAX_BODY_LENGTH = 65535;

    /** Short format names that the API Endpoints plugin accepts */
    private const API_FORMAT_ALIASES = ['md' => 'markdown', 'plain' => 'text', 'txt' => 'text'];

    private ConfigCache $configCache;
    /** @var object|null Markdown detector with hasMarkdownSyntax() method */
    private ?object $detector;
    private ?MarkdownPostProcessor $postProcessor;
    /** Text message of the API ticket that osTicket is creating */
    private ?\TextThreadEntryBody $apiMessage = null;
    /** Format given in the API request, null if there is none */
    private ?string $apiFormat = null;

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
     * Handle ticket.create.before signal
     *
     * Only API requests and emails contain the message as an object. osTicket
     * escapes a text message when it is stored, so the source is kept here.
     *
     * @param mixed $object Always null
     * @param mixed $vars Ticket data
     */
    public function onTicketCreateBefore($object, $vars): void
    {
        $this->apiMessage = null;
        $this->apiFormat = null;

        if (!is_array($vars) || !(($vars['message'] ?? null) instanceof \TextThreadEntryBody)) {
            return;
        }

        // Emails
        if (array_key_exists('header', $vars) || array_key_exists('mid', $vars)) {
            return;
        }

        $this->apiMessage = $vars['message'];

        // The API Endpoints plugin leaves the format in $_POST only
        $format = $vars['format'] ?? $_POST['format'] ?? '';
        if ($format !== '') {
            $this->apiFormat = is_string($format) ? $this->validateApiFormat($format) : 'text';
        }
    }

    private function validateApiFormat(string $format): string
    {
        return self::API_FORMAT_ALIASES[strtolower(trim($format))] ?? $this->validateFormat($format);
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

        if ($this->isApiMessage($entry)) {
            $this->convertApiMessage($entry);
            return;
        }

        // The format of an API ticket belongs to its message, not to other entries
        if (is_object($_POST['message'] ?? null)) {
            return;
        }

        // Detect and set format
        $format = $this->detectFormat($entry);

        if ($format !== null) {
            $this->updateEntryFormat($entry, $format);
        }

        // Auto-convert to Markdown if enabled
        if ($this->shouldAutoConvert($entry)) {
            $this->autoConvertToMarkdown($entry);
        }
    }

    private function isApiMessage(object $entry): bool
    {
        return $this->apiMessage !== null
            && method_exists($entry, 'getType')
            && $entry->getType() === 'M'
            && $this->getEntryFormat($entry) === 'text';
    }

    /**
     * Store the source of an API message as Markdown if requested or detected
     */
    private function convertApiMessage(object $entry): void
    {
        $message = $this->apiMessage;
        $format = $this->apiFormat;
        $this->apiMessage = null;
        $this->apiFormat = null;

        $source = (string) \Format::strip_emoticons($message->body);
        if (trim($source) === '' || strlen($source) > self::MAX_BODY_LENGTH) {
            return;
        }

        if ($format === null ? !$this->isDetectedAsMarkdown($source) : $format !== 'markdown') {
            return;
        }

        // The message can belong to a ticket that osTicket has rejected. The database
        // cuts the stored text at the first character it does not support.
        $stored = (string) $entry->get('body');
        $expected = (string) \Format::strip_emoticons($message->getClean());
        if ($stored === '' || strncmp($expected, $stored, strlen($stored)) !== 0) {
            return;
        }

        if ($this->updateEntry($entry, ['format' => 'markdown', 'body' => $source])) {
            $this->refreshLoadedEntry($entry, $source);
        }
    }

    private function isDetectedAsMarkdown(string $text): bool
    {
        return $this->detector !== null
            && $this->configCache->get('auto_convert_to_markdown', false)
            && $this->detector->hasMarkdownSyntax($text, $this->getThreshold());
    }

    /**
     * Let osTicket use the Markdown for the emails and the search index, too
     *
     * The row is changed directly, so that osTicket does not save it again.
     */
    private function refreshLoadedEntry(object $entry, string $source): void
    {
        if (!property_exists($entry, 'ht') || !property_exists($entry, '_body')) {
            return;
        }

        $entry->ht['format'] = 'markdown';
        $entry->ht['body'] = $source;
        $entry->_body = null;
    }

    private function getThreshold(): int
    {
        return (int) $this->configCache->get('auto_detect_threshold', \MarkdownDetector::DEFAULT_THRESHOLD);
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
     * Detect format from form data
     *
     * @return string|null Format if detected, null otherwise
     */
    private function detectFormat(object $entry): ?string
    {
        $format = SubmittedFormats::ofEntryType($this->getEntryType($entry));

        return $format === '' ? null : $this->validateFormat($format);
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
        if (SubmittedFormats::arePerField()) {
            return SubmittedFormats::ofEntryType($this->getEntryType($entry)) === ''
                && SubmittedFormats::getFieldsWithoutEntryType() === [];
        }

        return !isset($_POST['format']) || $_POST['format'] === '';
    }

    /**
     * Auto-convert entry to Markdown if content contains Markdown syntax
     */
    private function autoConvertToMarkdown(object $entry): void
    {
        if ($this->detector === null) {
            return;
        }

        $postBody = $this->getPostBody($entry);
        if ($postBody === null) {
            return;
        }

        if ($this->detector->hasMarkdownSyntax($postBody, $this->getThreshold())) {
            $this->updateEntryFormat($entry, 'markdown');
        }
    }

    /**
     * Get body content from POST data
     */
    private function getPostBody(object $entry): ?string
    {
        $fields = SubmittedFormats::arePerField()
            ? [SubmittedFormats::FIELD_BY_TYPE[$this->getEntryType($entry)] ?? '']
            : ['response', 'note', 'message', 'body'];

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
        $this->updateEntry($entry, ['body' => $body]);
    }

    /**
     * Update entry format in database
     */
    private function updateEntryFormat(object $entry, string $format): void
    {
        if ($this->getEntryFormat($entry) !== $format) {
            $this->updateEntry($entry, ['format' => $format]);
        }
    }

    /**
     * @param array<string, string> $columns New values per column
     */
    private function updateEntry(object $entry, array $columns): bool
    {
        if (!defined('THREAD_ENTRY_TABLE') || !function_exists('db_input') || !function_exists('db_query')) {
            return false;
        }

        $entryId = $this->getEntryId($entry);
        if ($entryId === null) {
            return false;
        }

        $assignments = [];
        foreach ($columns as $column => $value) {
            $assignments[] = $column . ' = ' . db_input($value);
        }

        $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET ' . implode(', ', $assignments)
            . ' WHERE id = ' . db_input((string) $entryId);

        if (!db_query($sql)) {
            error_log(sprintf(
                '[Markdown-Support] Failed to update %s of entry %d: %s',
                implode(' and ', array_keys($columns)),
                $entryId,
                function_exists('db_error') ? db_error() : 'unknown'
            ));
            return false;
        }

        return true;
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
     * Get entry type: M (message), R (response) or N (note)
     */
    private function getEntryType(object $entry): string
    {
        return method_exists($entry, 'getType') ? (string) $entry->getType() : '';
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
