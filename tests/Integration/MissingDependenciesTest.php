<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Integration;

use MarkdownSupport\Tests\Support\PluginWithoutDependencies;
use MarkdownSupport\Tests\Support\TemporaryOsTicket;
use PHPUnit\Framework\TestCase;

/**
 * Installation from Git without composer install, or on a PHP version that is too old
 *
 * @group integration
 */
final class MissingDependenciesTest extends TestCase
{
    private const LOG_MESSAGE = '[Markdown-Support] vendor/autoload.php not found. '
        . 'Run `composer install --no-dev` in the plugin folder. The plugin stays inactive.';

    private PluginWithoutDependencies $installation;

    protected function setUp(): void
    {
        $this->installation = new PluginWithoutDependencies();
    }

    protected function tearDown(): void
    {
        $this->installation->remove();
    }

    public function testPluginStaysInactiveAndLogsTheReasonOnce(): void
    {
        $run = $this->runCode(<<<'PHP'
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/scp/tickets.php';
$_POST = $post = ['format' => 'markdown', 'response' => '**bold**', 'body' => '**bold**'];
$bufferLevel = ob_get_level();
$plugin->init();
$plugin->bootstrap();
$result = ['postUnchanged' => $_POST === $post, 'buffers' => ob_get_level() - $bufferLevel];
foreach (['object.view', 'threadentry.created', 'ajax.scp', 'ajax.client'] as $signal) {
    $result[$signal] = count(Signal::getHandlers($signal));
}
PHP
        );

        self::assertSame([
            'postUnchanged' => true,
            'buffers' => 0,
            'object.view' => 0,
            'threadentry.created' => 0,
            'ajax.scp' => 0,
            'ajax.client' => 0,
        ], $run['result']);
        self::assertSame(1, substr_count($run['log'], "\n"), $run['log']);
        self::assertStringContainsString(self::LOG_MESSAGE, $run['log']);
    }

    /**
     * osTicket calls init() on each request for disabled plugins, too, but bootstrap() for active ones only
     */
    public function testDisabledPluginLogsNothing(): void
    {
        $run = $this->runCode('$plugin->init(); $result = true;');

        self::assertSame('', $run['log']);
    }

    public function testConfigurationFormExplainsTheProblem(): void
    {
        $run = $this->runCode(<<<'PHP'
$options = (new MarkdownConfig())->getOptions();
$notice = reset($options);
$result = [key($options), get_class($notice), $notice->get('label'), $notice->get('hint'), isset($options['enabled'])];
PHP
        );

        self::assertSame('missing_dependencies', $run['result'][0]);
        self::assertStringEndsWith('SectionBreakField', $run['result'][1]);
        self::assertStringContainsString('inactive', $run['result'][2]);
        self::assertStringContainsString('composer install --no-dev', $run['result'][3]);
        self::assertTrue($run['result'][4]);
    }

    public function testPluginStaysInactiveOnOldPhpVersions(): void
    {
        $this->installation->requireNewerPhp();
        $run = $this->runCode(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$plugin->bootstrap();
$options = (new MarkdownConfig())->getOptions();
$notice = $options['missing_dependencies'];
$result = [$notice->get('label'), $notice->get('hint'), build_entry('**a** <b>')->toHtml()];
PHP
        );

        self::assertStringContainsString('PHP version is too old', $run['result'][0]);
        self::assertStringContainsString('PHP 8.2', $run['result'][1]);
        self::assertStringContainsString('**a** &lt;b&gt;', $run['result'][2]);
        self::assertSame(1, substr_count($run['log'], "\n"), $run['log']);
        self::assertStringContainsString(
            'PHP 8.2 or newer is required, this is PHP ' . PHP_VERSION . '. The plugin stays inactive.',
            $run['log']
        );
    }

    /**
     * After an update with Git, vendor/ can still contain the old version; another plugin
     * can have loaded any version
     *
     * @testWith ["1.7.4"]
     *           ["1.8.0-beta-7"]
     *           ["1.9.0"]
     */
    public function testPluginStaysInactiveWithAnotherParsedown(string $version): void
    {
        $this->installation->addAutoloader("class Parsedown { const version = '$version'; }");
        $run = $this->runCode(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$plugin->bootstrap();
$options = (new MarkdownConfig())->getOptions();
$notice = $options['missing_dependencies'];
$result = [$notice->get('label'), $notice->get('hint'), build_entry('- a <b>')->toHtml()];
PHP
        );

        self::assertStringContainsString('Parsedown version is not supported', $run['result'][0]);
        self::assertStringContainsString('composer install --no-dev', $run['result'][1]);
        self::assertStringContainsString('- a &lt;b&gt;', $run['result'][2]);
        self::assertSame(1, substr_count($run['log'], "\n"), $run['log']);
        self::assertMatchesRegularExpression(
            '~Parsedown 1\.8 is required, but \S+/vendor/autoload\.php contains ' . preg_quote($version) . '\. ~',
            $run['log']
        );
    }

    public function testConfigurationFormHasNoNoticeWithDependencies(): void
    {
        self::assertArrayNotHasKey('missing_dependencies', (new \MarkdownConfig())->getOptions());
    }

    public function testPluginCanBeEnabled(): void
    {
        $run = $this->runCode('$plugin->init(); $result = $plugin->enable();');

        self::assertTrue($run['result']);
    }

    /**
     * The first run patches osTicket, the second one finds the existing patch. Without
     * dependencies, the entries of earlier versions cannot be migrated.
     */
    public function testMarkdownEntriesShowTheirEscapedSource(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $run = $this->runCode(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$result = [in_array('markdown', ThreadEntryBody::$types, true), build_entry('**a** <b>')->toHtml()];
PHP
            );

            self::assertTrue($run['result'][0]);
            self::assertStringContainsString('**a** &lt;b&gt;', $run['result'][1]);
        }
    }

    /**
     * An earlier version was installed again after the migration
     */
    public function testEntriesOfAnEarlierVersionAreShownAfterTheMigration(): void
    {
        $run = $this->installation->run(<<<'PHP'
$_SERVER['REQUEST_METHOD'] = 'GET';
require_once INCLUDE_DIR . 'plugins/markdown-support/src/File/AtomicFile.php';
require_once INCLUDE_DIR . 'plugins/markdown-support/src/Core/CorePatcher.php';
(new MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();
Config::$values = ['plugin.markdown-support' => ['entries_migrated' => '1']];
$plugin->init();
$result = build_entry('**a** <b>')->toHtml();
PHP
        );

        self::assertStringContainsString('**a** &lt;b&gt;', (string) $run['result'], $run['output']);
    }

    public function testNewInstallationDoesNotChangeOsTicket(): void
    {
        $run = $this->runCode(<<<'PHP'
$plugin->init();
$result = [MarkdownSupport\Tests\Support\FakeDatabase::$sources, Config::$values];
PHP
        );

        self::assertSame([[], ['plugin.markdown-support' => ['entries_migrated' => '1']]], $run['result']);
        self::assertSame(
            TemporaryOsTicket::THREAD_CLASS,
            file_get_contents($this->installation->osTicket->threadFile)
        );
    }

    public function testDeletingThePluginRestoresOsTicket(): void
    {
        $run = $this->runCode(<<<'PHP'
MarkdownSupport\Tests\Support\FakeDatabase::$markdownEntries = [1 => 'old'];
$plugin->init();
$patched = strpos(file_get_contents(INCLUDE_DIR . 'class.thread.php'), "case 'markdown':") !== false;
Signal::send('model.deleted', $plugin);
$database = 'MarkdownSupport\Tests\Support\FakeDatabase';
$result = [$patched, $database::$queries, $database::$sources];
PHP
        );

        self::assertSame(
            [true, ['UPDATE ost_thread_entry SET format = "text" WHERE format = "markdown"'], null],
            $run['result']
        );
        self::assertSame(
            TemporaryOsTicket::THREAD_CLASS,
            file_get_contents($this->installation->osTicket->threadFile)
        );
    }

    /**
     * @return array{exitCode: int, output: string, log: string, result: mixed}
     */
    private function runCode(string $code): array
    {
        $run = $this->installation->run($code);

        self::assertSame('', $run['output']);
        self::assertSame(0, $run['exitCode']);

        return $run;
    }
}
