<?php

/**
 * Fails if the JUnit report of a PHPUnit run does not prove a complete run
 *
 * Usage: php tests/bin/check-test-run.php build/phpunit-junit.xml
 */

declare(strict_types=1);

use MarkdownSupport\Tests\Support\TestRunCheck;

require __DIR__ . '/../Support/TestRunCheck.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php tests/bin/check-test-run.php <junit-report>\n");
    exit(1);
}

try {
    echo TestRunCheck::check($argv[1]), "\n";
} catch (\RuntimeException $exception) {
    fwrite(STDERR, 'Error: ' . $exception->getMessage() . "\n");
    exit(1);
}
