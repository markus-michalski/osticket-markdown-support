<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Support;

/**
 * Copy of the plugin without vendor/, like a Git clone without composer install
 *
 * Code runs in its own PHP process, because this one has loaded the autoloader.
 */
final class PluginWithoutDependencies
{
    private const PROLOGUE = <<<'PHP'
<?php
error_reporting(E_ALL);
define('INCLUDE_DIR', %s);
define('ROOT_PATH', '/');
require %s;
require %s;
require %s;
require INCLUDE_DIR . 'plugins/markdown-support/class.MarkdownPlugin.php';

// The factory method of the installed class.thread.php
function build_entry(string $text): object
{
    $code = file_get_contents(INCLUDE_DIR . 'class.thread.php');
    eval(str_replace(['<?php', 'class ThreadEntryBody '], ['', 'class InstalledFactory '], $code));

    return InstalledFactory::fromFormattedText($text, 'markdown');
}

$plugin = new MarkdownPlugin();

PHP;

    public TemporaryOsTicket $osTicket;

    public function __construct()
    {
        $this->osTicket = new TemporaryOsTicket();

        $source = dirname(__DIR__, 2);
        $target = $this->osTicket->include . '/plugins/markdown-support';
        foreach (glob($source . '/*.php') as $file) {
            copy($file, $target . '/' . basename($file));
        }
        self::copyDirectory($source . '/src', $target . '/src');
    }

    /**
     * Let the running PHP version count as too old for the plugin
     *
     * vendor/ exists, but loading it ends the process.
     */
    public function requireNewerPhp(): void
    {
        $plugin = $this->osTicket->include . '/plugins/markdown-support';
        $config = file_get_contents($plugin . '/config.php');
        file_put_contents($plugin . '/config.php', str_replace('80200', '990000', $config));
        $this->addAutoloader('exit("vendor/ loaded");');
    }

    public function addAutoloader(string $code): void
    {
        $vendor = $this->osTicket->include . '/plugins/markdown-support/vendor';
        mkdir($vendor);
        file_put_contents($vendor . '/autoload.php', '<?php ' . $code);
    }

    /**
     * @return array{exitCode: int, output: string, log: string, result: mixed} The code sets $result
     */
    public function run(string $code): array
    {
        $script = $this->osTicket->root . '/script.php';
        $log = $this->osTicket->root . '/error.log';
        $resultFile = $this->osTicket->root . '/result.json';
        $prologue = sprintf(
            self::PROLOGUE,
            var_export($this->osTicket->include . '/', true),
            var_export(dirname(__DIR__) . '/Mocks/OsTicketMocks.php', true),
            var_export(__DIR__ . '/FakeDatabase.php', true),
            var_export(__DIR__ . '/database-functions.php', true)
        );
        $epilogue = "\nfile_put_contents(" . var_export($resultFile, true) . ', json_encode($result));';
        file_put_contents($script, $prologue . $code . $epilogue);
        file_put_contents($log, '');
        file_put_contents($resultFile, 'null');

        exec(sprintf(
            '%s -d display_errors=1 -d error_log=%s %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($log),
            escapeshellarg($script)
        ), $output, $exitCode);

        return [
            'exitCode' => $exitCode,
            'output' => implode("\n", $output),
            'log' => file_get_contents($log),
            'result' => json_decode(file_get_contents($resultFile), true),
        ];
    }

    public function remove(): void
    {
        $this->osTicket->remove();
    }

    private static function copyDirectory(string $source, string $target): void
    {
        mkdir($target);
        foreach (new \FilesystemIterator($source) as $file) {
            $copy = $target . '/' . $file->getFilename();
            $file->isDir() ? self::copyDirectory($file->getPathname(), $copy) : copy($file->getPathname(), $copy);
        }
    }
}
