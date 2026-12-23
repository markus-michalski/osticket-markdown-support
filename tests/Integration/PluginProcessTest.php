<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Integration;

use MarkdownSupport\Tests\Support\PluginWithoutDependencies;
use PHPUnit\Framework\TestCase;

/**
 * Runs the plugin in its own PHP process: for the end of a request and for classes that
 * other tests have loaded in this one
 */
final class PluginProcessTest extends TestCase
{
    private PluginWithoutDependencies $installation;

    protected function setUp(): void
    {
        $this->installation = new PluginWithoutDependencies();
        $this->installation->addAutoloader(
            'require_once ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
        );
    }

    protected function tearDown(): void
    {
        $this->installation->remove();
    }

    /**
     * After osTicket has sent the emails
     */
    public function testSourceIsSavedAtTheEndOfTheRequest(): void
    {
        $run = $this->installation->run(<<<'PHP'
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['format' => ['note' => 'markdown'], 'note' => '**a**'];
$plugin->init();
$plugin->bootstrap();
Signal::send('threadentry.created', new MarkdownSupport\Tests\Support\FakeThreadEntry(3, 'N', $_POST['note']));
$sources = MarkdownSupport\Tests\Support\FakeDatabase::$sources;
register_shutdown_function(static function () use ($sources): void {
    file_put_contents(dirname(INCLUDE_DIR) . '/result.json', json_encode([
        'before' => $sources,
        'after' => MarkdownSupport\Tests\Support\FakeDatabase::$sources,
    ]));
});
$result = null;
PHP
        );

        self::assertSame(0, $run['exitCode'], $run['output']);
        self::assertSame('', $run['log']);
        self::assertSame(['before' => [], 'after' => [3 => '**a**']], $run['result']);
    }

    /**
     * The API Endpoints plugin uses the class to find out whether Markdown is supported
     */
    public function testClassForOtherPluginsExistsAfterTheMigration(): void
    {
        $run = $this->installation->run(<<<'PHP'
$plugin->init();
$plugin->bootstrap();
$result = [
    'loaded' => class_exists('MarkdownThreadEntryBody', false),
    'available' => class_exists('MarkdownThreadEntryBody'),
];
PHP
        );

        self::assertSame(['loaded' => false, 'available' => true], $run['result'], $run['output']);
    }
}
