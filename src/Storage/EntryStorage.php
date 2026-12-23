<?php

declare(strict_types=1);

namespace MarkdownSupport\Storage;

use MarkdownSupport\Format\StoredHtml;

/**
 * Writes Markdown to existing thread entries: the entry gets the HTML, the source is kept
 * in a table of the plugin
 */
final class EntryStorage
{
    public function __construct(private MarkdownSources $sources)
    {
    }

    /**
     * @return string|null Null if the entry cannot show the Markdown as HTML
     */
    public function render(int $entryId, string $source): ?string
    {
        $html = StoredHtml::forEntry($entryId, $source);

        return $html !== '' && StoredHtml::fits($html) ? $html : null;
    }

    public function storeHtml(int $entryId, string $html, string $source): bool
    {
        // The source first: without it, the Markdown would be lost
        return $this->saveSource($entryId, $source)
            && $this->update($entryId, ['body' => $html, 'format' => 'html']);
    }

    /**
     * Let osTicket show the source as text
     */
    public function storeText(int $entryId, string $source): bool
    {
        return $this->update($entryId, [
            'body' => MarkdownSources::removeUnsupported($source),
            'format' => 'text',
        ]);
    }

    public function saveSource(int $entryId, string $source): bool
    {
        return $this->sources->save($entryId, $source);
    }

    /**
     * @param array<string, string> $columns New values per column
     */
    public function update(int $entryId, array $columns): bool
    {
        $assignments = [];
        foreach ($columns as $column => $value) {
            $assignments[] = $column . ' = ' . db_input($value);
        }

        $updated = db_query('UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET ' . implode(', ', $assignments)
            . ' WHERE id = ' . db_input((string) $entryId), false);
        if (!$updated) {
            error_log(sprintf(
                '[Markdown-Support] Failed to update %s of entry %d: %s',
                implode(' and ', array_keys($columns)),
                $entryId,
                function_exists('db_error') ? db_error() : 'unknown'
            ));
        }

        return (bool) $updated;
    }
}
