<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Core;

use MarkdownSupport\Core\CorePatcher;
use MarkdownSupport\Tests\Support\TemporaryOsTicket;
use PHPUnit\Framework\TestCase;

final class CorePatcherTest extends TestCase
{
    private TemporaryOsTicket $osTicket;
    private CorePatcher $patcher;

    protected function setUp(): void
    {
        $this->osTicket = new TemporaryOsTicket();
        $this->patcher = new CorePatcher($this->osTicket->include);
    }

    protected function tearDown(): void
    {
        chmod($this->osTicket->include, 0755);
        $this->osTicket->remove();
    }

    public function testMarkdownTypeIsAddedOnce(): void
    {
        self::assertTrue($this->patcher->patchFromFormattedText());
        self::assertTrue($this->patcher->patchFromFormattedText());

        $content = file_get_contents($this->osTicket->threadFile);
        self::assertSame(1, substr_count($content, "case 'markdown':"));
        self::assertStringContainsString('return new MarkdownThreadEntryBody($text, $options);', $content);
    }

    public function testFilePermissionsAreKept(): void
    {
        chmod($this->osTicket->threadFile, 0640);

        $this->patcher->patchFromFormattedText();

        clearstatcache();
        self::assertSame(0640, fileperms($this->osTicket->threadFile) & 0777);
    }

    public function testOnlyTheThreadClassRemainsInTheDirectory(): void
    {
        $this->patcher->patchFromFormattedText();

        self::assertSame(
            [$this->osTicket->threadFile],
            glob($this->osTicket->include . '/*class.thread*') ?: []
        );
    }

    /**
     * @dataProvider indentationProvider
     */
    public function testRemovingKeepsTheCurrentCoreVersion(string $indentation): void
    {
        $current = str_replace(
            ["\n            return new Html", "\n        case 'html'"],
            ["\n" . $indentation . '    return new Html', "\n" . $indentation . "case 'html'"],
            TemporaryOsTicket::THREAD_CLASS
        ) . "// newer core version\n";
        file_put_contents($this->osTicket->threadFile, $current);
        $this->patcher->patchFromFormattedText();
        self::assertNotSame($current, file_get_contents($this->osTicket->threadFile));
        file_put_contents($this->osTicket->threadFile . '.markdown-backup', '<?php // older core version');

        self::assertTrue($this->patcher->removePatch());

        self::assertSame($current, file_get_contents($this->osTicket->threadFile));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function indentationProvider(): array
    {
        return ['8 spaces' => ['        '], '12 spaces' => ['            ']];
    }

    public function testUnknownThreadClassStaysUnchanged(): void
    {
        file_put_contents($this->osTicket->threadFile, "<?php\n// different\n");

        self::assertFalse(@$this->patcher->patchFromFormattedText());
        self::assertTrue($this->patcher->removePatch());

        self::assertSame("<?php\n// different\n", file_get_contents($this->osTicket->threadFile));
    }

    /**
     * Another request can be writing the file at the same time. Saving the part that was
     * read would stop osTicket on each page.
     */
    public function testIncompleteFileIsNotSavedWithoutThePatch(): void
    {
        $this->patcher->patchFromFormattedText();
        $file = $this->osTicket->include . '/class.thread.php';
        $content = (string) file_get_contents($file);
        $end = strpos($content, "case 'markdown':") + 100;
        self::assertLessThan(strlen($content), $end);
        file_put_contents($file, substr($content, 0, $end));

        $log = ini_set('error_log', '/dev/null');
        try {
            self::assertFalse($this->patcher->removePatch());
        } finally {
            ini_set('error_log', (string) $log);
        }

        self::assertSame(substr($content, 0, $end), file_get_contents($file));
    }

    public function testProtectedThreadClassStaysUnchanged(): void
    {
        if (posix_getuid() === 0) {
            self::markTestSkipped('root can write to all files');
        }
        $this->protect();
        self::assertFalse($this->patcher->patchFromFormattedText());
        self::assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents($this->osTicket->threadFile));

        chmod($this->osTicket->include, 0755);
        self::assertTrue($this->patcher->patchFromFormattedText());
        $this->protect();
        self::assertFalse($this->patcher->removePatch());
        self::assertStringContainsString("case 'markdown':", file_get_contents($this->osTicket->threadFile));
    }

    private function protect(): void
    {
        chmod($this->osTicket->threadFile, 0444);
        chmod($this->osTicket->include, 0555);
        clearstatcache();
    }

    public function testMissingThreadClassIsReported(): void
    {
        unlink($this->osTicket->threadFile);

        self::assertFalse($this->patcher->patchFromFormattedText());
        self::assertTrue($this->patcher->removePatch());
        self::assertFileDoesNotExist($this->osTicket->threadFile);
    }

    public function testIncompleteThreadClassStaysUnchanged(): void
    {
        $incomplete = substr(TemporaryOsTicket::THREAD_CLASS, 0, -10);
        file_put_contents($this->osTicket->threadFile, $incomplete);

        self::assertFalse($this->patcher->patchFromFormattedText());

        self::assertSame($incomplete, file_get_contents($this->osTicket->threadFile));
    }
}
