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
     * Get the format of the field for an entry type, an empty string if there is none
     */
    public static function ofEntryType(string $type): string
    {
        return self::ofField(self::FIELD_BY_TYPE[$type] ?? '');
    }

    /**
     * Get the names of the fields that can contain Markdown
     *
     * osTicket names most fields of its web forms with a hash, for example the message
     * of a ticket or the description of a task, see FormField::getFormName().
     *
     * @return string[]
     */
    public static function getFields(): array
    {
        return self::arePerField()
            ? array_map('strval', array_keys($_POST['format']))
            : ['response', 'note', 'message'];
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
