<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Checks by means of the JUnit report that a PHPUnit run reached its end
 *
 * A call to exit() in tested code ends PHPUnit with exit code 0. PHPUnit creates
 * the report at the start and writes the XML at the end, so the report of such a
 * run is empty.
 */
final class TestRunCheck
{
    /**
     * @return string Summary of the complete run
     * @throws \RuntimeException if the report does not prove a complete run
     */
    public static function check(string $path): string
    {
        if (!is_file($path)) {
            throw new \RuntimeException("The test report $path does not exist. PHPUnit did not start properly.");
        }

        $xml = (string) file_get_contents($path);
        if ($xml === '') {
            throw new \RuntimeException("The test report $path is empty. The test run was cut short.");
        }

        $root = self::parse($xml);
        if ($root === null || $root->nodeName !== 'testsuites') {
            throw new \RuntimeException("The test report $path is not a valid JUnit report.");
        }

        // The root element has no attributes, the totals are in its first test suite
        $suite = $root->getElementsByTagName('testsuite')->item(0);
        if (!$suite instanceof \DOMElement) {
            throw new \RuntimeException("The test report $path contains no test suite.");
        }
        if ((int) $suite->getAttribute('tests') === 0) {
            throw new \RuntimeException("The test report $path contains no tests.");
        }

        return sprintf(
            'Test run is complete: %d tests, %d assertions, %d errors, %d failures, %d skipped.',
            $suite->getAttribute('tests'),
            $suite->getAttribute('assertions'),
            $suite->getAttribute('errors'),
            $suite->getAttribute('failures'),
            $suite->getAttribute('skipped')
        );
    }

    private static function parse(string $xml): ?\DOMElement
    {
        $useInternalErrors = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $loaded = $document->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        return $loaded ? $document->documentElement : null;
    }
}
