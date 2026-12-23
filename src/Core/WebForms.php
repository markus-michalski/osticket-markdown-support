<?php

declare(strict_types=1);

namespace MarkdownSupport\Core;

/**
 * Reads how osTicket builds its web forms
 *
 * The plugin handles a request before osTicket has loaded its configuration and
 * the signed-in user. Form objects created at this point would stay in osTicket's
 * cache with the wrong required fields, so none of them are loaded here.
 */
final class WebForms
{
    /**
     * Get the name of the message field in the forms for tickets and client replies
     *
     * osTicket derives it from the session, see FormField::getFormName().
     */
    public static function getMessageFieldName(): ?string
    {
        if (!class_exists('DynamicFormField') || !class_exists('SimpleForm')) {
            return null;
        }

        try {
            $row = \DynamicFormField::objects()
                ->filter(['form__type' => 'T', 'name' => 'message'])
                ->values_flat('id', 'form_id', 'name')
                ->first();
            if (!$row) {
                return null;
            }

            [$id, $formId, $name] = $row;
            $field = new \FormField(['id' => $id, 'name' => $name]);
            $field->setForm(new \SimpleForm([], null, ['id' => $formId]));

            return (string) $field->getFormName();
        } catch (\Throwable $e) {
            error_log('[Markdown-Support] Message field not found: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Whether osTicket treats submitted text as HTML
     */
    public static function isRichTextEnabled(): bool
    {
        return !class_exists('OsticketConfig') || (bool) (new \OsticketConfig())->isRichTextEnabled();
    }
}
