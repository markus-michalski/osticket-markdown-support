<?php

declare(strict_types=1);

namespace MarkdownSupport\Signal;

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Format\StoredHtml;
use MarkdownSupport\Format\TextFingerprint;
use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Http\SubmittedFormats;
use MarkdownSupport\Storage\EntryStorage;
use MarkdownSupport\Storage\MarkdownSources;

/**
 * ThreadEntryHandler - Handles thread entry creation signals
 *
 * Responsible for:
 * - Format detection and correction
 * - Auto-conversion to Markdown (when enabled)
 * - Markdown messages of tickets created over the API
 * - Keeping the Markdown source of edited entries that are not migrated yet
 * - Forwarding entries to MarkdownPostProcessor, which saves their source
 *
 * @package MarkdownSupport
 */
final class ThreadEntryHandler
{
    /** Short format names that the API Endpoints plugin accepts */
    private const API_FORMAT_ALIASES = ['md' => 'markdown', 'plain' => 'text', 'txt' => 'text'];

    /** An HTML tag, but not an autolink such as <https://example.com> */
    private const HTML_TAG = '~</?[a-z][a-z0-9]*(?=[\s/>])[^<>]*>~i';

    private ConfigCache $configCache;
    /** @var object|null Markdown detector with hasMarkdownSyntax() method */
    private ?object $detector;
    private ?MarkdownPostProcessor $postProcessor;
    private EntryStorage $storage;
    /** Text message of the API ticket that osTicket is creating */
    private ?\TextThreadEntryBody $apiMessage = null;
    /** Format given in the API request, null if there is none */
    private ?string $apiFormat = null;

    /**
     * @param ConfigCache $configCache
     * @param object|null $detector Object with hasMarkdownSyntax($text, $threshold) method
     * @param MarkdownPostProcessor|null $postProcessor Saves the source of submitted Markdown
     */
    public function __construct(
        ConfigCache $configCache,
        ?object $detector = null,
        ?MarkdownPostProcessor $postProcessor = null,
        ?EntryStorage $storage = null
    ) {
        $this->configCache = $configCache;
        $this->detector = $detector;
        $this->postProcessor = $postProcessor;
        $this->storage = $storage ?? new EntryStorage(new MarkdownSources());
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
        // An edited entry that is not migrated yet, see keepSourceOfEditedEntry()
        if ($this->getEntryFormat($entry) === 'markdown') {
            return;
        }

        // Its source is saved at the end of the request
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

        if ($format === 'markdown') {
            $source = $this->getSubmittedSource($entry);
            if ($source !== null) {
                $this->storeAsMarkdown($entry, $source);
            }
        } elseif ($format !== null) {
            $this->updateEntryFormat($entry, $format);
        }

        // Auto-convert to Markdown if enabled
        $this->autoConvertToMarkdown($entry);
    }

    /**
     * Get the submitted Markdown of an entry, null if the entry has another text
     *
     * A single format applies to the whole request, also to notes that osTicket adds itself.
     */
    private function getSubmittedSource(object $entry): ?string
    {
        $text = $_POST[SubmittedFormats::FIELD_BY_TYPE[$this->getEntryType($entry)] ?? ''] ?? null;
        $body = $this->getEntryBody($entry);
        if (
            is_string($text) && $text !== ''
            && (TextFingerprint::matches($text, $body) || TextFingerprint::matches(\Format::sanitize($text), $body))
        ) {
            return $text;
        }

        return null;
    }

    private function isApiMessage(object $entry): bool
    {
        return $this->apiMessage !== null
            && method_exists($entry, 'getType')
            && $entry->getType() === 'M'
            && $this->getEntryFormat($entry) === 'text';
    }

    /**
     * Convert an API message from its source if Markdown is requested or detected
     */
    private function convertApiMessage(object $entry): void
    {
        $message = $this->apiMessage;
        $format = $this->apiFormat;
        $this->apiMessage = null;
        $this->apiFormat = null;

        $source = (string) \Format::strip_emoticons($message->body);
        if (trim($source) === '' || !StoredHtml::fits($source)) {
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

        $html = $this->storeAsMarkdown($entry, $source);
        if ($html !== null) {
            $this->refreshLoadedEntry($entry, $html);
        }
    }

    /**
     * Give the entry the HTML of its Markdown source
     *
     * @return string|null The HTML, null if the entry stays as it is
     */
    private function storeAsMarkdown(object $entry, string $source): ?string
    {
        $entryId = $this->getEntryId($entry);
        $html = $entryId === null ? null : $this->storage->render($entryId, $source);

        return $html !== null && $this->storage->storeHtml($entryId, $html, $source) ? $html : null;
    }

    private function isDetectedAsMarkdown(string $text): bool
    {
        return $this->detector !== null
            && $this->configCache->get('auto_convert_to_markdown', false)
            && $this->detector->hasMarkdownSyntax($text, $this->getThreshold());
    }

    /**
     * Let osTicket use the HTML for the emails and the search index, too
     *
     * The row is changed directly, so that osTicket does not save it again.
     */
    private function refreshLoadedEntry(object $entry, string $html): void
    {
        if (!property_exists($entry, 'ht') || !property_exists($entry, '_body')) {
            return;
        }

        $entry->ht['format'] = 'html';
        $entry->ht['body'] = $html;
        $entry->_body = null;
    }

    private function getThreshold(): int
    {
        return (int) $this->configCache->get('auto_detect_threshold', \MarkdownDetector::DEFAULT_THRESHOLD);
    }

    /**
     * Let the PostProcessor save the source of the entry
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
     * Keep the Markdown source when an entry was edited that is not migrated yet
     *
     * osTicket saves an edited entry as a new one with the rendered HTML as body
     * and the format of the old entry, "markdown". Without the source, the migration
     * would take the HTML for Markdown.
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
            $this->updateEntry($entry, ['body' => $source]);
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
     * Convert the entry if its text contains Markdown syntax and no format was chosen
     */
    private function autoConvertToMarkdown(object $entry): void
    {
        if ($this->detector === null || !$this->configCache->get('auto_convert_to_markdown', false)) {
            return;
        }

        // Text of the osTicket editor or a system note
        if ($this->getEntryFormat($entry) === 'html' && preg_match(self::HTML_TAG, $this->getEntryBody($entry)) === 1) {
            return;
        }

        $text = $this->getTextWithoutFormat($entry);
        if ($text !== null && $this->detector->hasMarkdownSyntax($text, $this->getThreshold())) {
            $this->storeAsMarkdown($entry, $this->getEntryBody($entry));
        }
    }

    /**
     * Get the submitted text of the entry if it was sent without a format
     */
    private function getTextWithoutFormat(object $entry): ?string
    {
        $type = $this->getEntryType($entry);
        if (SubmittedFormats::ofEntryType($type) !== '') {
            return null;
        }

        $field = SubmittedFormats::FIELD_BY_TYPE[$type] ?? '';
        if (!SubmittedFormats::arePerField()) {
            $fields = [$field, 'body']; // Edited entries are in "body"
        } else {
            // The message of a web form has a hashed name, osTicket copies it to this one
            $fields = $type === 'M' ? [] : [$field];
        }

        foreach ($fields as $name) {
            if (isset($_POST[$name]) && is_string($_POST[$name]) && $_POST[$name] !== '') {
                return $_POST[$name];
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
    private function updateEntry(object $entry, array $columns): void
    {
        $entryId = $this->getEntryId($entry);
        if ($entryId !== null) {
            $this->storage->update($entryId, $columns);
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
