<?php

/**
 * PHPUnit Bootstrap File for Markdown Support Plugin Tests
 *
 * Loads dependencies and sets up mocks for osTicket classes
 * to allow testing without a full osTicket installation.
 */

// Autoload Composer dependencies
$autoloader = require __DIR__ . '/../vendor/autoload.php';

// Define osTicket constants if not already defined (BEFORE loading mocks)
if (!defined('INCLUDE_DIR')) {
    $osTicket = new \MarkdownSupport\Tests\Support\TemporaryOsTicket();
    define('INCLUDE_DIR', $osTicket->include . '/');
    register_shutdown_function([$osTicket, 'remove']);
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', '/');
}

// Load osTicket mock classes FIRST (before plugin classes)
require_once __DIR__ . '/Mocks/OsTicketMocks.php';

// Parsedown is loaded via Composer autoloader (vendor/autoload.php)

// Load plugin classes (will use mocks for osTicket dependencies)
require_once __DIR__ . '/../class.MarkdownPlugin.php';
require_once __DIR__ . '/../markdown-body.php';

// Set error reporting for tests
error_reporting(E_ALL);
ini_set('display_errors', '1');

echo "✓ Markdown Support Plugin Test Bootstrap loaded\n";
