<?php

use MarkdownSupport\Tests\Support\FakeDatabase;

defined('CONFIG_TABLE') || define('CONFIG_TABLE', 'ost_config');
defined('THREAD_ENTRY_TABLE') || define('THREAD_ENTRY_TABLE', 'ost_thread_entry');

if (!function_exists('db_input')) {
    function db_input($value)
    {
        return json_encode((string) $value);
    }

    function db_query($sql, $logError = true)
    {
        return FakeDatabase::query($sql, (bool) $logError);
    }

    function db_error()
    {
        return 'Reason of the database';
    }

    function db_fetch_array($result)
    {
        $row = $result->current();
        $result->next();

        return $row;
    }
}
