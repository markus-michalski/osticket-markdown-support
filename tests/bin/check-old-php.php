<?php

/**
 * Fails if the plugin does not stay inactive without an error on an old PHP version
 *
 * Works without Composer, because PHPUnit does not run on these versions.
 *
 * Usage: php7.4 tests/bin/check-old-php.php
 */

declare(strict_types=1);

use MarkdownSupport\Tests\Support\PluginWithoutDependencies;

require __DIR__ . '/../Support/TemporaryOsTicket.php';
require __DIR__ . '/../Support/PluginWithoutDependencies.php';

if (PHP_VERSION_ID >= 80200) {
    fwrite(STDERR, 'Error: this check needs a PHP version below 8.2, this is ' . PHP_VERSION . "\n");
    exit(1);
}

$installation = new PluginWithoutDependencies();
try {
    $installation->addAutoloader('exit("vendor/ loaded");');
    $run = $installation->run(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$plugin->bootstrap();
$options = (new MarkdownConfig())->getOptions();
$entry = build_entry('**a** <b>')->toHtml();
$patched = strpos(file_get_contents(INCLUDE_DIR . 'class.thread.php'), "case 'markdown':") !== false;
Signal::send('model.deleted', $plugin);
$result = [
    'notice' => key($options) === 'missing_dependencies',
    'source is escaped' => strpos($entry, '**a** &lt;b&gt;') !== false,
    'osTicket is patched' => $patched,
    'patch is removed' => strpos(file_get_contents(INCLUDE_DIR . 'class.thread.php'), "case 'markdown':") === false,
];
PHP
    );
} finally {
    $installation->remove();
}

$checks = (array) $run['result'] + [
    'process' => $run['exitCode'] === 0 && $run['output'] === '' && $run['result'] !== null,
    'log message' => strpos($run['log'], 'PHP 8.2 or newer is required, this is PHP ' . PHP_VERSION) !== false
        && substr_count($run['log'], "\n") === 1,
];
$failed = array_keys($checks, false, true);
if ($failed !== []) {
    fwrite(STDERR, 'Error: ' . implode(', ', $failed) . "\n" . $run['output'] . "\n" . $run['log']);
    exit(1);
}
echo 'OK: the plugin stays inactive on PHP ', PHP_VERSION, "\n";
