<?php

declare(strict_types=1);

namespace MarkdownSupport\Format;

use MarkdownSupport\Storage\MarkdownSources;

/**
 * Creates the HTML that a thread entry gets for its Markdown source
 *
 * osTicket decodes the entities of an HTML entry each time it filters it: when it saves
 * the entry and, since 1.18.5, again when it shows it. A "&lt;b&gt;" in a code block would
 * become a real tag and disappear. So the characters that would start a tag or an entity
 * after decoding get an element of their own, which osTicket keeps.
 */
final class StoredHtml
{
    /** Size of the body column (TEXT) in bytes */
    public const MAX_BYTES = 65535;

    private const TAG_OR_TEXT = '~(<[a-z/](?:[^<>"]++|"[^"]*+")*+>)|[^<]++|<~i';
    private const ATTRIBUTE = '~(\s([\w-]++)=")([^"]*+)"~';
    private const ENTITY = '~&(?=#?\w++;)~';

    /**
     * HTML for a new entry, osTicket attaches the uploaded images when it saves it
     */
    public static function fromMarkdown(string $markdown): string
    {
        // CRITICAL: the two layers of XSS prevention, like in MarkdownThreadEntryBody
        $html = MarkdownRenderer::render(MarkdownSources::removeUnsupported($markdown));
        $html = \Format::safe_html(\Format::localizeInlineImages($html), ['decode' => false]);

        // The result has to be what osTicket itself would save
        return (string) \Format::sanitize(self::protect($html));
    }

    /**
     * HTML for an entry that already exists
     *
     * Before 1.18.5, osTicket shows every file whose key is in the HTML, so files that do
     * not belong to the entry are left out.
     */
    public static function forEntry(int $entryId, string $markdown): string
    {
        return EntryImages::removeOthers(self::fromMarkdown($markdown), $entryId);
    }

    /**
     * Whether osTicket can store the text without cutting it off
     */
    public static function fits(string $text): bool
    {
        return strlen($text) <= self::MAX_BYTES;
    }

    private static function protect(string $html): string
    {
        $protected = preg_replace_callback(self::TAG_OR_TEXT, static function (array $match): string {
            return isset($match[1]) ? self::protectAttributes($match[1]) : self::protectText($match[0]);
        }, $html);

        return $protected ?? $html;
    }

    private static function protectText(string $text): string
    {
        $text = htmlspecialchars(self::decode($text), ENT_NOQUOTES, 'UTF-8');

        return (string) preg_replace(
            ['~&lt;(?=[a-z/!?])~i', '~&amp;(?=#?\w++;)~'],
            ['<span>&lt;</span>', '<span>&amp;</span>'],
            $text
        );
    }

    /**
     * Attributes cannot contain elements, so the characters are replaced
     */
    private static function protectAttributes(string $tag): string
    {
        return (string) preg_replace_callback(self::ATTRIBUTE, static function (array $match): string {
            $value = self::decode($match[3]);
            if (in_array(strtolower($match[2]), ['href', 'src'], true)) {
                $value = strtr($value, ['"' => '%22', '<' => '%3C', '>' => '%3E']);
                $value = preg_replace('~(&#?\w++);~', '$1%3B', $value);
            } else {
                $value = strtr($value, ['"' => "''", '<' => '‹', '>' => '›']);
                // An invisible character that does not allow a line break
                $value = preg_replace(self::ENTITY, "&\u{2060}", $value);
            }

            return $match[1] . htmlspecialchars((string) $value, ENT_COMPAT, 'UTF-8') . '"';
        }, $tag);
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
