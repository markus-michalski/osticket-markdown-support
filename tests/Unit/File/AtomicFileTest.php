<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\File;

use MarkdownSupport\File\AtomicFile;
use MarkdownSupport\Tests\Support\TemporaryOsTicket;
use PHPUnit\Framework\TestCase;

final class AtomicFileTest extends TestCase
{
    private TemporaryOsTicket $osTicket;

    protected function setUp(): void
    {
        $this->osTicket = new TemporaryOsTicket();
    }

    protected function tearDown(): void
    {
        chmod($this->osTicket->include, 0755);
        $this->osTicket->remove();
    }

    public function testReadersKeepTheCompleteOldVersion(): void
    {
        $reader = fopen($this->osTicket->threadFile, 'r');

        self::assertTrue(AtomicFile::write($this->osTicket->threadFile, 'new'));

        self::assertSame(TemporaryOsTicket::THREAD_CLASS, stream_get_contents($reader));
        self::assertSame('new', file_get_contents($this->osTicket->threadFile));
        fclose($reader);
    }

    public function testDirectoryCanBeALink(): void
    {
        $link = $this->osTicket->root . '/link';
        symlink($this->osTicket->include, $link);

        $written = AtomicFile::write($link . '/class.thread.php', 'new');
        unlink($link);

        self::assertTrue($written);
        self::assertSame('new', file_get_contents($this->osTicket->threadFile));
    }

    public function testFileIsOverwrittenIfTheDirectoryIsNotWritable(): void
    {
        chmod($this->osTicket->include, 0555);

        self::assertTrue(AtomicFile::write($this->osTicket->threadFile, 'new'));

        self::assertSame('new', file_get_contents($this->osTicket->threadFile));
    }

    public function testProtectedFileStaysUnchanged(): void
    {
        if (posix_getuid() === 0) {
            self::markTestSkipped('root can write to all files');
        }
        chmod($this->osTicket->threadFile, 0444);
        chmod($this->osTicket->include, 0555);

        self::assertFalse(AtomicFile::write($this->osTicket->threadFile, 'new'));

        self::assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents($this->osTicket->threadFile));
    }

    public function testMissingFileIsNotRead(): void
    {
        self::assertFalse(AtomicFile::read(sys_get_temp_dir() . '/missing-' . bin2hex(random_bytes(6))));
    }
}
