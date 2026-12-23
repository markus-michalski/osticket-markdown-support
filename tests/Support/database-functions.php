<?php

use MarkdownSupport\Tests\Support\FakeDatabase;

defined('THREAD_ENTRY_TABLE') || define('THREAD_ENTRY_TABLE', 'ost_thread_entry');

if (!function_exists('db_input')) {
    function db_input($value)
    {
        return json_encode((string) $value);
    }

    function db_query($sql)
    {
        return FakeDatabase::query($sql);
    }

    function db_fetch_array($result)
    {
        $row = $result->current();
        $result->next();

        return $row;
    }
}
