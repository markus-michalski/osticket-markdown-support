<?php

declare(strict_types=1);

namespace MarkdownSupport\Http;

use MarkdownSupport\Format\StoredHtml;
use MarkdownSupport\Format\TextFingerprint;
use MarkdownSupport\Storage\EntryStorage;
use MarkdownSupport\Storage\MarkdownSources;

/**
 * Pre-processes Markdown POST fields to HTML before osTicket handles them.
 *
 * osTicket then handles the text like the text of its own editor: the thread entry and the
 * emails contain HTML. The Markdown source is kept in a table of the plugin for editing.
 *
 * Flow:
 * 1. preProcess(): Save originals, convert POST to HTML, register shutdown
 * 2. osTicket creates ThreadEntry (HTML) and sends email (HTML)
 * 3. recordEntry(): Signal handler matches created entries with their POST field
 * 4. saveSources(): Save the source of these entries when the request is complete
 */
final class MarkdownPostProcessor
{
    /** @var array<string, string> Original Markdown content per field */
    private array $originals = [];

    /** @var array<string, string> Expected text in the database per field */
    private array $converted = [];

    /** @var string[] Fields named after an entry type that were filled in */
    private array $filledFields = [];

    /** From this number of characters on, osTicket puts a text into a file */
    private const FILE_LENGTH = 65000;

    /** @var array<string, bool> Whether osTicket can save the converted text of a field as HTML */
    private array $savedAsHtml = [];

    /** @var array<int, string> Field per thread entry ID */
    private array $entries = [];

    /** @var bool Whether pre-processing was applied */
    private bool $processed = false;

    /** @var callable(): bool */
    private $isRichTextEnabled;

    private EntryStorage $storage;

    /**
     * @param callable(): bool|null $isRichTextEnabled Whether osTicket expects HTML
     */
    public function __construct(?callable $isRichTextEnabled = null, ?EntryStorage $storage = null)
    {
        $this->storage = $storage ?? new EntryStorage(new MarkdownSources());
        $this->isRichTextEnabled = $isRichTextEnabled ?? static function (): bool {
            return true;
        };
    }

    /**
     * Pre-process POST data: save originals, convert to HTML, register shutdown.
     */
    public function preProcess(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }

        $this->filledFields = array_filter(SubmittedFormats::FIELD_BY_TYPE, static function (string $field): bool {
            return !empty($_POST[$field]);
        });

        foreach (SubmittedFormats::getFields() as $field) {
            if (empty($_POST[$field]) && SubmittedFormats::ofField($field) === 'html') {
                SubmittedFormats::drop($field);
            }
        }

        // A single format applies to all fields and changes with the first one
        $fields = array_filter(SubmittedFormats::getFields(), static function (string $field): bool {
            return SubmittedFormats::ofField($field) === 'markdown';
        });

        // Reads the configuration from the database, so only once and only if needed
        $isRichText = $fields !== [] && ($this->isRichTextEnabled)();
        $isEditDialog = EditDialog::getEntryId() !== null;
        foreach ($fields as $field) {
            // osTicket saves an edited entry in the format of the old one, which is HTML
            if (!$this->convertField($field, $isRichText || ($isEditDialog && $field === 'body'))) {
                SubmittedFormats::drop($field);
            }
        }

        if ($this->converted === []) {
            return;
        }

        $this->processed = true;

        // Entries that osTicket saves as text may only change after the emails are sent
        register_shutdown_function([$this, 'saveSources']);
    }

    /**
     * Replace the Markdown of a field with HTML, so that osTicket treats it as HTML
     *
     * @return bool False if there is nothing to convert
     */
    private function convertField(string $field, bool $isRichText): bool
    {
        if (empty($_POST[$field]) || !is_string($_POST[$field])) {
            return false;
        }

        $markdown = $_POST[$field];
        $this->originals[$field] = $markdown;

        // osTicket would show the tags in this case
        if (!$isRichText) {
            $this->converted[$field] = $markdown;
            $this->savedAsHtml[$field] = false;
            SubmittedFormats::set($field, 'text');
            return true;
        }

        $html = StoredHtml::fromMarkdown($markdown);
        if ($html === '') {
            return false;
        }

        $_POST[$field] = $html;
        // The status dialogs read the comment from here
        if (($_REQUEST[$field] ?? null) === $markdown) {
            $_REQUEST[$field] = $html;
        }
        $this->converted[$field] = $html;
        $this->savedAsHtml[$field] = StoredHtml::fits($html) || self::isSavedInFile($html);
        SubmittedFormats::set($field, 'html');

        return true;
    }

    /**
     * Remember a created thread entry to save its source later.
     *
     * Called from the threadentry.created signal handler. One request can create
     * several entries (reply, note, system notes), so an entry only counts when its
     * text belongs to the submitted field for its type. Only if this field was empty,
     * the entry can come from a field with another name. Other entries stay untouched.
     */
    public function recordEntry(int $entryId, string $type, string $savedBody): void
    {
        $fields = isset($this->filledFields[$type])
            ? [$this->filledFields[$type]]
            : array_diff(array_keys($this->converted), SubmittedFormats::FIELD_BY_TYPE);

        foreach ($fields as $field) {
            if (isset($this->converted[$field]) && self::isSavedAs($this->converted[$field], $savedBody)) {
                $this->entries[$entryId] = $field;
                return;
            }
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
     * osTicket reports an entry after it was saved: the body of a long text is then empty,
     * cut off or has a note at its end
     */
    private static function isSavedAs(string $html, string $savedBody): bool
    {
        if (StoredHtml::fits($html)) {
            return TextFingerprint::matches($html, $savedBody);
        }

        // osTicket removes emoji and some symbols such as ©, the cut can remove an incomplete character
        return ($savedBody === '' && self::isSavedInFile($html))
            || strncmp(
                (string) \Format::strip_emoticons($html),
                (string) \Format::strip_emoticons($savedBody),
                StoredHtml::MAX_BYTES - 3
            ) === 0;
    }

    private static function isSavedInFile(string $html): bool
    {
        return mb_strlen($html, 'UTF-8') >= self::FILE_LENGTH;
    }

    /**
     * Save the Markdown sources (called via shutdown function).
     *
     * Runs after ALL PHP processing including email sending.
     */
    public function saveSources(): void
    {
        foreach ($this->entries as $entryId => $field) {
            $markdown = $this->originals[$field];
            if ($this->savedAsHtml[$field]) {
                $this->storage->saveSource($entryId, $markdown);
                continue;
            }

            $html = $this->storage->render($entryId, $markdown);
            $html === null
                ? $this->storage->storeText($entryId, $markdown)
                : $this->storage->storeHtml($entryId, $html, $markdown);
        }
    }
}
