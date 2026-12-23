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
     * The text of an edited entry is called body, whatever the type of the entry is.
     */
    public static function ofEntryType(string $type): string
    {
        $field = self::FIELD_BY_TYPE[$type] ?? '';

        return self::ofField(self::arePerField() && !isset($_POST['format'][$field]) ? 'body' : $field);
    }

    /**
     * Get the submitted fields whose name does not tell whether they become a thread entry
     *
     * osTicket names most fields of its web forms with a hash, for example the message
     * of a ticket or the description of a task, see FormField::getFormName(). Custom
     * rich text fields are included: osTicket always shows them as HTML.
     *
     * @return string[]
     */
    public static function getFieldsWithoutEntryType(): array
    {
        $names = self::arePerField() ? array_map('strval', array_keys($_POST['format'])) : [];

        return array_values(preg_grep('/^(?:comments|[0-9a-f]{14}|[0-9a-f]{16})$/D', $names));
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
