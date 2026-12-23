<?php

declare(strict_types=1);

namespace MarkdownSupport\Http;

/**
 * Reads the format of the submitted fields
 *
 * The editor sends one value per field: format[<field name>]. API requests and
 * other plugins send a single value, which applies to the whole request.
 */
final class SubmittedFormats
{
    /** Field per osTicket thread entry type */
    public const FIELD_BY_TYPE = ['M' => 'message', 'R' => 'response', 'N' => 'note'];

    /**
     * Whether the request contains a format for each field
     */
    public static function arePerField(): bool
    {
        return is_array($_POST['format'] ?? null);
    }

    /**
     * Get the format of a field in lower case, an empty string if there is none
     */
    public static function ofField(string $field): string
    {
        return self::normalize(self::arePerField() ? $_POST['format'][$field] ?? null : $_POST['format'] ?? null);
    }

    /**
     * Get the format for a created thread entry, an empty string if there is none
     *
     * Fields such as the text of an edited entry or a comment on a status change
     * do not tell the entry type. They only count if no other format was submitted.
     */
    public static function ofEntryType(string $type): string
    {
        $field = self::FIELD_BY_TYPE[$type] ?? '';
        if (!self::arePerField() || isset($_POST['format'][$field])) {
            return self::ofField($field);
        }

        $formats = $_POST['format'];
        if (count($formats) !== 1 || in_array(key($formats), self::FIELD_BY_TYPE, true)) {
            return '';
        }

        return self::normalize(reset($formats));
    }

    /**
     * Note that a field contains HTML now
     */
    public static function setHtml(string $field): void
    {
        if (self::arePerField()) {
            $_POST['format'][$field] = 'html';
        } else {
            $_POST['format'] = 'html';
        }
    }

    /**
     * Drop the format of a field without content, so that it is not used for
     * other entries of the same type, for example system notes
     */
    public static function drop(string $field): void
    {
        if (self::arePerField()) {
            unset($_POST['format'][$field]);
        }
    }

    /**
     * @param mixed $format
     */
    private static function normalize($format): string
    {
        return is_string($format) ? strtolower(trim($format)) : '';
    }
}
