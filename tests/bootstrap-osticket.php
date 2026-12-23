<?php

/**
 * PHPUnit bootstrap for tests with the code of a real osTicket instead of the mocks
 *
 * OSTICKET_DIR is the directory of the osTicket source code. Its HTML filter and database
 * functions are used, the other classes would need an installation and stay mocks.
 */

declare(strict_types=1);

$osTicket = rtrim((string) getenv('OSTICKET_DIR'), '/');
if (!is_file($osTicket . '/include/class.format.php')) {
    fwrite(STDERR, "OSTICKET_DIR is not the directory of osTicket\n");
    exit(1);
}

define('INCLUDE_DIR', $osTicket . '/include/');
define('ROOT_PATH', '/');
define('DBNAME', (string) getenv('DB_NAME'));
define('THREAD_ENTRY_TABLE', 'support_thread_entry');
define('CONFIG_TABLE', 'support_config');

if (!function_exists('__')) {
    function __($text)
    {
        return $text;
    }
}

set_include_path(INCLUDE_DIR . PATH_SEPARATOR . INCLUDE_DIR . 'pear/');
// osTicket itself runs without notices
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
require INCLUDE_DIR . 'class.format.php';
require INCLUDE_DIR . 'class.misc.php';
require INCLUDE_DIR . 'mysqli.php';

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Mocks/OsTicketMocks.php';
