<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Minimal osTicket directory tree for tests that change files
 */
final class TemporaryOsTicket
{
    public const THREAD_CLASS = <<<'PHP'
<?php
class ThreadEntryBody {
    static function fromFormattedText($text, $format=false, $options=array()) {
        switch ($format) {
        case 'text':
            return new TextThreadEntryBody($text);
        case 'html':
            return new HtmlThreadEntryBody($text, array('strip-embedded'=>false) + $options);
        default:
            return new ThreadEntryBody($text);
        }
    }
}

PHP;

    public string $root;
    public string $include;
    public string $threadFile;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/osticket-' . bin2hex(random_bytes(6));
        $this->include = $this->root . '/include';
        $this->threadFile = $this->include . '/class.thread.php';

        mkdir($this->root . '/api', 0755, true);
        mkdir($this->include . '/plugins/markdown-support', 0755, true);
        $this->reset();
    }

    public function reset(): void
    {
        file_put_contents($this->include . '/.htaccess', "Deny from all\n");
        file_put_contents($this->threadFile, self::THREAD_CLASS);
    }

    public function remove(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }
}
