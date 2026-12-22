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

    /** @var array<string, string> Expected HTML in the database per field */
    private array $converted = [];

    /** @var array<int, string> Markdown source per thread entry ID */
    private array $entries = [];

    /** @var bool Whether pre-processing was applied */
    private bool $processed = false;

    /** @var string[] POST fields that may contain Markdown */
    private const MARKDOWN_FIELDS = ['response', 'note', 'message'];

    /** @var array<string, string> POST field per osTicket thread entry type */
    private const FIELD_BY_TYPE = ['M' => 'message', 'R' => 'response', 'N' => 'note'];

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

        if (($this->getPostFormat()) !== 'markdown') {
            return;
        }

        if (!class_exists('MarkdownThreadEntryBody')) {
            return;
        }

        $converted = false;

        foreach (self::MARKDOWN_FIELDS as $field) {
            if (empty($_POST[$field]) || !is_string($_POST[$field])) {
                continue;
            }

            // Save original Markdown
            $this->originals[$field] = $_POST[$field];

            // Convert to HTML via MarkdownThreadEntryBody
            $html = (new \MarkdownThreadEntryBody($_POST[$field], []))->display();
            if ($html !== '') {
                $_POST[$field] = $html;
                $this->converted[$field] = \Format::sanitize($html); // as saved by osTicket
                $converted = true;
            }
        }

        if (!$converted) {
            return;
        }

        // Switch format so osTicket treats content as HTML
        $_POST['format'] = 'html';
        $this->processed = true;

        // Register shutdown to restore Markdown after email is sent
        register_shutdown_function([$this, 'restoreMarkdownInDatabase']);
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
        $field = self::FIELD_BY_TYPE[$type] ?? null;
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

    /**
     * Get the POST format value.
     */
    private function getPostFormat(): string
    {
        $format = $_POST['format'] ?? '';

        return is_string($format) ? strtolower(trim($format)) : '';
    }
}
