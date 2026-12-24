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
    /** HTML5 parsers, like the one of libxml 2.15, decode these names without a semicolon as well */
    private const LEGACY_NAME = '(?:[aeiouy]acute|[aeiou]circ|[aeiou]grave|[aeiouy]uml|[ano]tilde|acute|aelig|amp'
        . '|aring|brvbar|c?cedil|cent|copy|curren|deg|divide|eth|frac(?:12|14|34)|gt|iexcl|iquest|laquo|lt|macr'
        . '|micro|middot|nbsp|not|ord[fm]|oslash|para|plusmn|pound|quot|raquo|reg|sect|shy|sup[123]|szlig|thorn'
        . '|times|uml|yen)';
    /** Numeric entities are also decoded without a semicolon, and older versions of libxml remove a single "&#" */
    private const ENTITY_START = '(?=#|\w++;|' . self::LEGACY_NAME . ')';
    private const ENTITY = '~&' . self::ENTITY_START . '~i';
    private const ENCODED_ENTITY = '~&amp;' . self::ENTITY_START . '~i';
    /** In attributes, a name without a semicolon is no entity if "=", a letter or a digit follows */
    private const ENTITY_IN_ADDRESS = '~&(?=\w++;|' . self::LEGACY_NAME . '(?![=a-z0-9]))(\w)~i';
    /**
     * Before 1.18.5, osTicket also replaces these references outside of images. It creates them
     * from each src="file.php?key=...", also in the text.
     */
    private const FILE_REFERENCE = '~\bcid:(?=[\w.-]{32})~i';

    /**
     * HTML for a new entry, osTicket attaches the uploaded images when it saves it
     *
     * @return string Empty if nothing would be visible, for example for a single "-"
     */
    public static function fromMarkdown(string $markdown): string
    {
        // CRITICAL: the two layers of XSS prevention, like in MarkdownThreadEntryBody
        $html = self::encodeAddresses(MarkdownRenderer::render(MarkdownSources::removeUnsupported($markdown)));
        $html = \Format::safe_html(\Format::localizeInlineImages($html), ['decode' => false]);

        // The result has to be what osTicket itself would save
        $html = (string) \Format::sanitize(self::protect($html));

        return trim(strip_tags($html, ['img', 'hr'])) === '' ? '' : $html;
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

    /**
     * osTicket's filter cuts addresses off at a "<", which libxml 2.15 does not escape there
     */
    private static function encodeAddresses(string $html): string
    {
        $encoded = preg_replace_callback(self::TAG_OR_TEXT, static function (array $match): string {
            return !isset($match[1]) ? $match[0] : (string) preg_replace_callback(
                self::ATTRIBUTE,
                static function (array $attribute): string {
                    return self::isAddress($attribute[2])
                        ? strtr($attribute[0], ['&quot;' => '%22', '&lt;' => '%3C', '&gt;' => '%3E'])
                        : $attribute[0];
                },
                $match[1]
            );
        }, $html);

        return $encoded ?? $html;
    }

    private static function isAddress(string $attribute): bool
    {
        return in_array(strtolower($attribute), ['href', 'src'], true);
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
            ['~&lt;(?=[a-z/!?])~i', self::ENCODED_ENTITY, self::FILE_REFERENCE, '~src="~'],
            ['<span>&lt;</span>', '<span>&amp;</span>', '<span>cid:</span>', 'src=<span>"</span>'],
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
            if (self::isAddress($match[2])) {
                $value = strtr($value, ['"' => '%22', '<' => '%3C', '>' => '%3E']);
                // An "&" before the fragment separates nothing
                $value = (string) preg_replace('~&++(?=#)~', '', $value);
                // The same parameter for the server, but no entity
                $value = preg_replace_callback(self::ENTITY_IN_ADDRESS, static function (array $entity): string {
                    return '&%' . bin2hex($entity[1]);
                }, $value);
            } else {
                $value = strtr($value, ['"' => "''", '<' => '‹', '>' => '›']);
                // An invisible character that does not allow a line break
                $value = preg_replace([self::ENTITY, self::FILE_REFERENCE], ["&\u{2060}", "$0\u{2060}"], $value);
            }

            return $match[1] . htmlspecialchars((string) $value, ENT_COMPAT, 'UTF-8') . '"';
        }, $tag);
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
