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
     * Whether there is a format for a field whose name does not tell its entry type
     */
    public static function haveOtherFields(): bool
    {
        return self::arePerField() && array_diff(array_keys($_POST['format']), self::FIELD_BY_TYPE) !== [];
    }

    /**
     * Use the format of a field for the messages of the request
     *
     * @return bool False if there is no format for this field
     */
    public static function useForMessage(string $field): bool
    {
        if (!isset($_POST['format'][$field])) {
            return false;
        }

        $format = $_POST['format'][$field];
        unset($_POST['format'][$field]);
        $_POST['format'][self::FIELD_BY_TYPE['M']] = $format;

        return true;
    }

    /**
     * Change the format of a field to the one that osTicket now has to use
     */
    public static function set(string $field, string $format): void
    {
        if (self::arePerField()) {
            $_POST['format'][$field] = $format;
        } else {
            $_POST['format'] = $format;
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
