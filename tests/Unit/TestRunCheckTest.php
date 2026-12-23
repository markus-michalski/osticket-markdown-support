<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit;

use MarkdownSupport\Tests\Support\TestRunCheck;
use PHPUnit\Framework\TestCase;

final class TestRunCheckTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../bin/check-test-run.php';

    private const COMPLETE_REPORT = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="" tests="3" assertions="7" errors="0" failures="1" skipped="1" time="0.1">
    <testsuite name="Unit" tests="2" assertions="5" errors="0" failures="1" skipped="0" time="0.1"/>
  </testsuite>
</testsuites>
XML;

    private string $report;

    protected function setUp(): void
    {
        $this->report = sys_get_temp_dir() . '/junit-' . bin2hex(random_bytes(6)) . '.xml';
    }

    protected function tearDown(): void
    {
        if (is_file($this->report)) {
            unlink($this->report);
        }
    }

    public function testCompleteReportReturnsTheCounts(): void
    {
        file_put_contents($this->report, self::COMPLETE_REPORT);

        self::assertSame(
            'Test run is complete: 3 tests, 7 assertions, 0 errors, 1 failures, 1 skipped.',
            TestRunCheck::check($this->report)
        );
    }

    public function testMissingReportIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('does not exist');

        TestRunCheck::check($this->report);
    }

    /**
     * @dataProvider incompleteReports
     */
    public function testIncompleteReportIsRejected(string $content, string $message): void
    {
        file_put_contents($this->report, $content);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);

        TestRunCheck::check($this->report);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function incompleteReports(): array
    {
        return [
            'empty file, run was cut short' => ['', 'is empty'],
            'not XML' => ['Fatal error', 'is not a valid JUnit report'],
            'truncated XML' => [substr(self::COMPLETE_REPORT, 0, -20), 'is not a valid JUnit report'],
            'other XML document' => ['<html><testsuite tests="3"/></html>', 'is not a valid JUnit report'],
            'no test suite' => ['<testsuites/>', 'contains no test suite'],
            'no tests' => ['<testsuites><testsuite name="" tests="0"/></testsuites>', 'contains no tests'],
            'no test count' => ['<testsuites><testsuite name=""/></testsuites>', 'contains no tests'],
        ];
    }

    public function testScriptSucceedsForACompleteReport(): void
    {
        file_put_contents($this->report, self::COMPLETE_REPORT);

        [$exitCode, $output] = $this->runScript([$this->report]);

        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('3 tests', $output);
    }

    public function testScriptFailsForAnEmptyReport(): void
    {
        touch($this->report);

        [$exitCode, $output] = $this->runScript([$this->report]);

        self::assertSame(1, $exitCode, $output);
        self::assertStringContainsString('is empty', $output);
    }

    public function testScriptFailsWithoutAnArgument(): void
    {
        [$exitCode, $output] = $this->runScript([]);

        self::assertSame(1, $exitCode, $output);
        self::assertStringContainsString('Usage:', $output);
    }

    /**
     * @param string[] $arguments
     * @return array{int, string}
     */
    private function runScript(array $arguments): array
    {
        $command = array_map('escapeshellarg', array_merge([PHP_BINARY, self::SCRIPT], $arguments));
        exec(implode(' ', $command) . ' 2>&1', $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }
}
