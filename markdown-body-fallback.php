<?php

/**
 * Stand-in for markdown-body.php while the Composer dependencies are missing
 *
 * The case added to class.thread.php needs this class. Without Parsedown,
 * entries are handled like osTicket's own text entries: every output shows the
 * escaped Markdown source.
 */
if (class_exists('TextThreadEntryBody') && !class_exists('MarkdownThreadEntryBody', false)) {
    class MarkdownThreadEntryBody extends TextThreadEntryBody
    {
    }
}
