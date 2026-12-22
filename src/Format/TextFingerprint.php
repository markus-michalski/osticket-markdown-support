<?php

declare(strict_types=1);

namespace MarkdownSupport\Format;

/**
 * Compares HTML before and after osTicket saved it.
 *
 * osTicket changes whitespace, tags, entities and symbols while saving, so only
 * letters, digits and unexpanded template variables are compared.
 */
final class TextFingerprint
{
    private const MAX_ENTITY_LEVELS = 5;

    public static function matches(string $html, string $savedHtml): bool
    {
        $fingerprint = self::create($html);

        return $fingerprint !== null && $fingerprint === self::create($savedHtml);
    }

    /**
     * @return array{string, int}|null Null if the content cannot be compared
     */
    private static function create(string $html): ?array
    {
        $html = preg_replace('/&(?:amp;|#0*38;|#x0*26;)+/i', '&', $html);
        if ($html === null) {
            return null;
        }

        for ($level = 0; $level < self::MAX_ENTITY_LEVELS; $level++) {
            $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $html) {
                break;
            }
            $html = $decoded;
        }
        if ($level === self::MAX_ENTITY_LEVELS) {
            return null;
        }

        $variables = preg_match_all('/%(?:25)?(?:\{|%?7B)/i', $html);
        $text = preg_replace('/<\/?[a-z][^>]*>/i', '', $html);
        if ($text === null) {
            return null;
        }
        // U+00AA counts as a letter, but osTicket removes it together with symbols
        $text = preg_replace('/[^\p{L}\p{Nd}]+|\x{AA}/u', '', $text);

        return $text === null || $variables === false ? null : [$text, $variables];
    }
}
