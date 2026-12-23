<?php

declare(strict_types=1);

namespace MarkdownSupport\Http;

use MarkdownSupport\Format\TextFingerprint;

/**
 * Pre-processes Markdown POST fields to HTML before osTicket handles them.
 *
 * Problem: osTicket uses raw $_POST['response'] for email templates.
 * The WYSIWYG editor sends HTML, so emails render correctly.
 * The Markdown editor sends plain text, so emails show raw syntax.
 *
 * Solution: Convert Markdown to HTML in $_POST before osTicket processes it,
 * then restore the original Markdown in the database after the full request
 * cycle (including email sending) via register_shutdown_function().
 *
 * Flow:
 * 1. preProcess(): Save originals, convert POST to HTML, register shutdown
 * 2. osTicket creates ThreadEntry (HTML) and sends email (HTML)
 * 3. recordEntry(): Signal handler matches created entries with their POST field
 * 4. shutdown(): UPDATE DB entry back to Markdown + format='markdown'
 */
final class MarkdownPostProcessor
{
    /** @var array<string, string> Original Markdown content per field */
    private array $originals = [];

    /** @var array<string, string> Expected text in the database per field */
    private array $converted = [];

    /** @var array<int, string> Markdown source per thread entry ID */
    private array $entries = [];

    /** @var bool Whether pre-processing was applied */
    private bool $processed = false;

    /** @var array<string, string> Name in the request per field that may contain Markdown */
    private array $fieldNames = ['response' => 'response', 'note' => 'note', 'message' => 'message'];

    /** @var callable(): ?string */
    private $getMessageFieldName;

    /** @var callable(): bool */
    private $isRichTextEnabled;

    /**
     * @param callable(): ?string|null $getMessageFieldName Name of the message field in web forms
     * @param callable(): bool|null $isRichTextEnabled Whether osTicket expects HTML
     */
    public function __construct(?callable $getMessageFieldName = null, ?callable $isRichTextEnabled = null)
    {
        $this->getMessageFieldName = $getMessageFieldName ?? static function (): ?string {
            return null;
        };
        $this->isRichTextEnabled = $isRichTextEnabled ?? static function (): bool {
            return true;
        };
    }

    /**
     * Pre-process POST data: save originals, convert to HTML, register shutdown.
     *
     * Must be called AFTER extendCoreClasses() so MarkdownThreadEntryBody is available.
     */
    public function preProcess(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }

        if (!class_exists('MarkdownThreadEntryBody')) {
            return;
        }

        if (SubmittedFormats::haveOtherFields()) {
            $name = ($this->getMessageFieldName)();
            if ($name !== null && SubmittedFormats::useForMessage($name)) {
                $this->fieldNames['message'] = $name;
            }
        }

        // A single format applies to all fields and changes with the first one
        $fields = array_filter(array_keys($this->fieldNames), static function (string $field): bool {
            return SubmittedFormats::ofField($field) === 'markdown';
        });

        foreach ($fields as $field) {
            if (!$this->convertField($field)) {
                SubmittedFormats::drop($field);
            }
        }

        if ($this->converted === []) {
            return;
        }

        $this->processed = true;

        // Register shutdown to restore Markdown after email is sent
        register_shutdown_function([$this, 'restoreMarkdownInDatabase']);
    }

    /**
     * Replace the Markdown of a field with HTML, so that osTicket treats it as HTML
     *
     * @return bool False if there is nothing to convert
     */
    private function convertField(string $field): bool
    {
        $name = $this->fieldNames[$field];
        if (empty($_POST[$name]) || !is_string($_POST[$name])) {
            return false;
        }

        $markdown = $_POST[$name];
        $this->originals[$field] = $markdown;

        // osTicket would show the tags in this case
        if (!($this->isRichTextEnabled)()) {
            $this->converted[$field] = $markdown;
            SubmittedFormats::set($field, 'text');
            return true;
        }

        $html = (new \MarkdownThreadEntryBody($markdown, []))->display();
        if ($html === '') {
            return false;
        }

        $_POST[$name] = $html;
        $this->converted[$field] = \Format::sanitize($html); // as saved by osTicket
        SubmittedFormats::set($field, 'html');

        return true;
    }

    /**
     * Remember a created thread entry for later DB restoration.
     *
     * Called from the threadentry.created signal handler. One request can create
     * several entries (reply, note, system notes), so an entry only counts when its
     * type and its text belong to the submitted field. Other entries stay untouched.
     */
    public function recordEntry(int $entryId, string $type, string $savedBody): void
    {
        $field = SubmittedFormats::FIELD_BY_TYPE[$type] ?? null;
        if ($field === null || !isset($this->converted[$field])) {
            return;
        }

        if (TextFingerprint::matches($this->converted[$field], $savedBody)) {
            $this->entries[$entryId] = $this->originals[$field];
        }
    }

    /**
     * Whether pre-processing was applied this request.
     */
    public function wasProcessed(): bool
    {
        return $this->processed;
    }

    /**
     * Get the original Markdown content for a field.
     */
    public function getOriginal(string $field): ?string
    {
        return $this->originals[$field] ?? null;
    }

    /**
     * Restore original Markdown in the database (called via shutdown function).
     *
     * Runs after ALL PHP processing including email sending.
     * Updates the thread entries back to Markdown content + format='markdown'.
     */
    public function restoreMarkdownInDatabase(): void
    {
        if ($this->entries === []) {
            return;
        }

        if (!defined('THREAD_ENTRY_TABLE') || !function_exists('db_input') || !function_exists('db_query')) {
            return;
        }

        foreach ($this->entries as $entryId => $markdown) {
            $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
                . ' SET body = ' . db_input($markdown)
                . ', format = ' . db_input('markdown')
                . ' WHERE id = ' . db_input((string) $entryId);

            if (!db_query($sql)) {
                error_log(sprintf(
                    '[Markdown-Support] Failed to restore Markdown for entry %d: %s',
                    $entryId,
                    function_exists('db_error') ? db_error() : 'unknown'
                ));
            }
        }
    }
}
