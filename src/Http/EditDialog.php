<?php

declare(strict_types=1);

namespace MarkdownSupport\Http;

/**
 * Puts the Markdown source into osTicket's dialog for editing a thread entry
 *
 * The entry itself is HTML. osTicket checks the permissions before it creates the dialog;
 * without permission, the response contains no text field and stays as it is.
 */
final class EditDialog
{
    private const ROUTE = '~^/(?:tickets|tasks)/\d+/thread/(\d+)/(?:edit|edit_resend)$~D';
    private const TEXTAREA = '~<textarea\b((?:[^<>"]++|"[^"]*+")*+)>[^<]*+</textarea>~i';

    /**
     * Get the ID of the entry whose dialog is requested or submitted, null in other requests
     */
    public static function getEntryId(): ?int
    {
        $path = $_SERVER['PATH_INFO'] ?? $_SERVER['ORIG_PATH_INFO'] ?? '';

        return is_string($path) && preg_match(self::ROUTE, $path, $match) ? (int) $match[1] : null;
    }

    public static function insertSource(string $html, string $source): string
    {
        $result = preg_replace_callback(self::TEXTAREA, static function (array $match) use ($source): string {
            if (!preg_match('~\sname="body"~', $match[1])) {
                return $match[0];
            }

            // Without this class, osTicket does not start its HTML editor
            $attributes = preg_replace('~(\sclass="[^"]*?)\brichtext\b~', '$1', $match[1]);

            // The format is also sent if the script of the editor is not loaded. Browsers ignore
            // the first line break in a text field.
            return '<input type="hidden" name="format[body]" value="markdown">'
                . '<textarea' . $attributes . ' data-markdown="true" data-markdown-format="markdown">'
                . "\n" . htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</textarea>';
        }, $html);

        return $result ?? $html;
    }
}
