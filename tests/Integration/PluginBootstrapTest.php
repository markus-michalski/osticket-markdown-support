<?php

namespace MarkdownSupport\Tests\Integration;

use PHPUnit\Framework\TestCase;
use MarkdownPlugin;
use ThreadEntryBody;
use Signal;
use Ticket;
use ReflectionClass;
use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Tests\Support\FakeDatabase;
use MarkdownSupport\Tests\Support\FakeThreadEntry;
use MarkdownSupport\Tests\Support\TemporaryOsTicket;

require_once __DIR__ . '/../Support/database-functions.php';

/**
 * Plugin Bootstrap Integration Tests
 *
 * Tests the plugin's bootstrap process, reflection-based extension,
 * signal handlers, and lifecycle management.
 *
 * @group integration
 */
class PluginBootstrapTest extends TestCase
{
    private $plugin;

    protected function setUp(): void
    {
        parent::setUp();

        file_put_contents(INCLUDE_DIR . 'class.thread.php', TemporaryOsTicket::THREAD_CLASS);

        FakeDatabase::reset();

        // Clear signal handlers before each test
        Signal::clearHandlers();

        // Reset ConfigCache singleton
        ConfigCache::resetInstance();

        // Create fresh plugin instance
        $this->plugin = new MarkdownPlugin();
    }

    protected function tearDown(): void
    {
        // Cleanup: Reset ThreadEntryBody::$types to default
        $reflection = new ReflectionClass('ThreadEntryBody');
        $types_prop = $reflection->getProperty('types');
        $types_prop->setAccessible(true);
        $types_prop->setValue(null, ['text', 'html']);

        Signal::clearHandlers();
        ConfigCache::resetInstance();
        \Plugin::$translations = [];
        \OsticketConfig::$richText = true;
        FakeDatabase::reset();
        if (is_file(self::installedPluginFile())) {
            unlink(self::installedPluginFile());
        }
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['PATH_INFO']);

        parent::tearDown();
    }

    /**
     * Test 1: Plugin is a singleton
     */
    public function testPluginIsSingleton(): void
    {
        $this->assertTrue($this->plugin->isSingleton());
    }

    /**
     * Test 2: Plugin has correct configuration class
     */
    public function testPluginHasCorrectConfigClass(): void
    {
        $reflection = new ReflectionClass($this->plugin);
        $property = $reflection->getProperty('config_class');
        $property->setAccessible(true);

        $this->assertSame('MarkdownConfig', $property->getValue($this->plugin));
    }

    /**
     * Test 3: Bootstrap method exists and is callable
     */
    public function testBootstrapMethodExists(): void
    {
        $this->assertTrue(method_exists($this->plugin, 'bootstrap'));
        $this->assertTrue(is_callable([$this->plugin, 'bootstrap']));
    }

    /**
     * Test 4: 'markdown' is added to ThreadEntryBody::$types until all entries are migrated
     */
    public function testBootstrapAddsMarkdownToTypes(): void
    {
        // Verify 'markdown' is not in types initially
        $reflection = new ReflectionClass('ThreadEntryBody');
        $types_prop = $reflection->getProperty('types');
        $types_prop->setAccessible(true);
        $initialTypes = $types_prop->getValue();

        $this->assertNotContains('markdown', $initialTypes);
        self::keepUnmigratedEntry();

        // Bootstrap plugin (which calls extendThreadEntryTypes internally)
        $this->plugin->bootstrap();

        // Verify 'markdown' was added
        $updatedTypes = $types_prop->getValue();
        $this->assertContains('markdown', $updatedTypes);
    }

    /**
     * Test 5: Multiple bootstrap calls are idempotent (no duplicate 'markdown')
     */
    public function testBootstrapIsIdempotent(): void
    {
        self::keepUnmigratedEntry();

        // Call bootstrap twice
        $this->plugin->bootstrap();
        $this->plugin->bootstrap();

        // Verify 'markdown' appears only once
        $reflection = new ReflectionClass('ThreadEntryBody');
        $types_prop = $reflection->getProperty('types');
        $types_prop->setAccessible(true);
        $types = $types_prop->getValue();

        $markdownCount = array_count_values($types)['markdown'] ?? 0;
        $this->assertSame(1, $markdownCount, "'markdown' should appear exactly once in types array");
    }

    /**
     * Test 7: Bootstrap registers signal handlers
     */
    public function testBootstrapRegistersSignalHandlers(): void
    {
        $this->plugin->bootstrap();

        // Verify 'object.view' signal has handler
        $objectViewHandlers = Signal::getHandlers('object.view');
        $this->assertNotEmpty($objectViewHandlers, 'object.view signal should have handlers');

        // Verify 'threadentry.created' signal has handler
        $threadEntryHandlers = Signal::getHandlers('threadentry.created');
        $this->assertNotEmpty($threadEntryHandlers, 'threadentry.created signal should have handlers');
    }

    /**
     * Test 8: onObjectView handler is called when Ticket is viewed
     */
    public function testOnObjectViewHandlerCalledForTicket(): void
    {
        $this->plugin->bootstrap();

        $ticket = new Ticket(123, 'TEST-123');

        // Capture output from injectEditorAssets
        ob_start();
        Signal::send('object.view', $ticket);
        $output = ob_get_clean();

        // Verify assets were injected
        $this->assertStringContainsString(
            'markdown-editor.css',
            $output,
            'CSS should be injected on ticket view'
        );
        $this->assertStringContainsString(
            'markdown-editor.js',
            $output,
            'JavaScript should be injected on ticket view'
        );
    }

    /**
     * Test 9: onObjectView ignores non-Ticket objects
     */
    public function testOnObjectViewIgnoresNonTicketObjects(): void
    {
        $this->plugin->bootstrap();

        $nonTicket = new \stdClass();

        // Should not throw exception
        ob_start();
        Signal::send('object.view', $nonTicket);
        $output = ob_get_clean();

        // Should not inject assets for non-Ticket objects
        $this->assertStringNotContainsString('markdown-editor', $output);
    }

    /**
     * Test 10: Enable creates singleton instance if none exists
     */
    public function testEnableCreatesSingletonInstance(): void
    {
        // Mock getNumInstances to return 0
        $this->assertSame(0, $this->plugin->getNumInstances());

        $result = $this->plugin->enable();

        $this->assertTrue(
            $result === true || is_array($result) && empty($result),
            'Enable should return true or empty errors array'
        );

        // Should have created instance
        $this->assertSame(1, $this->plugin->getNumInstances());
    }

    /**
     * Test 11: Enable sets installed_version in config
     */
    public function testEnableSetsInstalledVersion(): void
    {
        self::installVersion('4.5.6');

        $this->plugin->enable();

        $this->assertSame('4.5.6', $this->plugin->getConfig()->get('installed_version'));
    }

    public function testEnableReportsWhyOsTicketCannotCreateTheInstance(): void
    {
        $plugin = new class extends MarkdownPlugin {
            public function addInstance($vars, &$errors)
            {
                $errors['name'] = 'already in use';
                return false;
            }
        };

        $log = self::captureLog(function () use ($plugin): void {
            $this->assertSame(['name' => 'already in use'], $plugin->enable());
        });

        $this->assertStringContainsString('Failed to auto-create instance: {"name":"already in use"}', $log);
    }

    public function testAssetsOfANewVersionAreLoadedImmediately(): void
    {
        self::installVersion('4.5.6');
        $this->plugin->bootstrap();

        ob_start();
        Signal::send('object.view', new Ticket(123, 'TEST-123'));
        $output = ob_get_clean();

        $this->assertSame('4.5.6', $this->plugin->getConfig()->get('installed_version'));
        $this->assertStringContainsString('markdown-editor.js?v=4.5.6', $output);
    }

    public function testAnOlderVersionIsNotStored(): void
    {
        self::installVersion('0.9.0');

        $this->plugin->bootstrap();

        $this->assertSame('1.0.0', $this->plugin->getConfig()->get('installed_version'));
    }

    /**
     * Test 12: osTicket calls init() for disabled plugins, too
     */
    public function testDisabledPluginKeepsEntriesReadableUntilTheyAreMigrated(): void
    {
        self::keepUnmigratedEntry();

        $this->plugin->init();

        $this->assertContains('markdown', ThreadEntryBody::$types);
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
        foreach (['ajax.scp', 'ajax.client', 'object.view'] as $signal) {
            $this->assertEmpty(Signal::getHandlers($signal), $signal);
        }
    }

    public function testNewInstallationNeverChangesOsTicket(): void
    {
        touch(INCLUDE_DIR . 'class.thread.php', 1000);

        $this->plugin->init();
        $this->plugin->bootstrap();
        clearstatcache();

        $this->assertSame(1000, filemtime(INCLUDE_DIR . 'class.thread.php'));
        $this->assertNotContains('markdown', ThreadEntryBody::$types);
        $this->assertNotEmpty(Signal::getHandlers('object.view'));
    }

    public function testCaseOfEarlierVersionsIsRemovedAfterTheMigration(): void
    {
        $file = INCLUDE_DIR . 'class.thread.php';
        (new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();
        $this->assertStringContainsString("case 'markdown':", file_get_contents($file));
        FakeDatabase::$markdownEntries = [3 => '**a**'];

        $this->plugin->init();

        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents($file));
        $this->assertSame('html', FakeDatabase::$updates[3]['format']);
        $this->assertSame([3 => '**a**'], FakeDatabase::$sources);
    }

    /**
     * The dialog was opened before the update
     *
     * @testWith [{"body": "# T\n\n- a\n- b"}]
     *           [{"body": "# T\n\n- a\n- b", "format": {"body": "markdown"}}]
     */
    public function testEditedEntryKeepsItsSourceBeforeTheMigration(array $post): void
    {
        self::keepUnmigratedEntry();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['PATH_INFO'] = '/tickets/1/thread/99/edit';
        $_POST = $post;
        $this->plugin->getConfig()->set('auto_convert_to_markdown', true);
        $this->plugin->init();
        $this->plugin->bootstrap();

        $this->assertSame($post['body'], $_POST['body']);
        Signal::send('threadentry.created', new FakeThreadEntry(3, 'N', '<h1>T</h1> <ul><li>a</li><li>b</li></ul>', 'markdown'));
        $_POST = [];

        $this->assertSame([3 => ['body' => $post['body']]], FakeDatabase::$updates);
        $this->assertSame([], FakeDatabase::$sources);
    }

    /**
     * The dialog was opened before the update, and the entry was migrated since then
     */
    public function testDialogOpenedBeforeTheMigrationIsSavedAsMarkdown(): void
    {
        FakeDatabase::$sources = [5 => 'old'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['PATH_INFO'] = '/tickets/1/thread/5/edit';
        $_POST = ['body' => '**a**'];

        $this->plugin->bootstrap();
        ob_end_clean();
        $body = $_POST['body'];
        $_POST = [];

        $this->assertSame('<p><strong>a</strong></p>', $body);
    }

    /**
     * An agent can switch the dialog to HTML
     */
    public function testDialogSwitchedToHtmlIsSavedAsHtml(): void
    {
        FakeDatabase::$sources = [5 => 'old'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['PATH_INFO'] = '/tickets/1/thread/5/edit';
        $_POST = ['body' => '<p>**a**</p>', 'format' => ['body' => 'html']];

        $this->plugin->bootstrap();
        ob_end_clean();
        $post = $_POST;
        $_POST = [];

        $this->assertSame(['body' => '<p>**a**</p>', 'format' => ['body' => 'html']], $post);
        $this->assertSame([5 => 'old'], FakeDatabase::$sources);
    }

    public function testEntryIsMigratedWhenItsDialogIsOpened(): void
    {
        self::keepUnmigratedEntry();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = '/tickets/1/thread/99/edit';

        $this->plugin->init();

        $this->assertSame([99 => 'old'], FakeDatabase::$sources);
    }

    /**
     * For example after a temporary return to version 2.3.0, or if a request was still running
     * during the update
     */
    public function testEntriesThatAppearLaterAreMigratedAfterCron(): void
    {
        $this->plugin->init();
        FakeDatabase::$markdownEntries = [7 => '**a**'];

        Signal::send('cron', null, []);
        Signal::clearHandlers();
        (new MarkdownPlugin())->init();

        $this->assertSame([7 => '**a**'], FakeDatabase::$sources);
    }

    /**
     * Another request finishes the migration and removes the case while this one adds it
     */
    public function testCaseIsNotLeftAfterTheMigrationOfAnotherRequest(): void
    {
        FakeDatabase::$markdownEntries = [99 => 'old'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        // Not before the case is in the file: checking first and adding it then would be too early
        $wasPatched = false;
        FakeDatabase::$beforeQuery = static function () use (&$wasPatched): void {
            if ((new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->isPatched()) {
                $wasPatched = true;
                \Config::$values['plugin.markdown-support']['entries_migrated'] = '1';
            }
        };

        $this->plugin->init();

        $this->assertTrue($wasPatched);

        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    /**
     * Many requests can come at once, and each migration takes seconds
     *
     * @testWith [true, "GET"]
     *           [false, "GET"]
     *           [false, "POST"]
     */
    public function testNoRequestWaitsForTheMigration(bool $isPatched, string $method): void
    {
        self::keepUnmigratedEntry();
        $_SERVER['REQUEST_METHOD'] = $method;
        if ($isPatched) {
            (new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();
        }

        $this->plugin->init();

        $this->assertSame([], preg_grep('/GET_LOCK\(.*, [1-9]\d*\)/', FakeDatabase::$log));
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    /**
     * Without the answer, entries can exist that need the case
     */
    public function testCronChecksAgainIfItsQueryFails(): void
    {
        $this->plugin->init();
        (new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();
        FakeDatabase::$markdownEntries = [7 => 'a'];
        FakeDatabase::$failPattern = '/^SELECT id FROM/';
        $sources = new \MarkdownSupport\Storage\MarkdownSources();

        self::captureLog(static function (): void {
            Signal::send('cron', null, []);
        });
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
        $this->assertTrue($sources->isMigrated());

        FakeDatabase::$failPattern = '';
        Signal::send('cron', null, []);
        $this->assertFalse($sources->isMigrated());
    }

    /**
     * An earlier version saves an entry as HTML and changes its format at the end of the request
     */
    public function testEntryThatIsChangedAfterACheckIsFoundLater(): void
    {
        $this->plugin->init();
        Signal::send('cron', null, []);
        FakeDatabase::$markdownEntries = [7 => 'a'];
        $sources = new \MarkdownSupport\Storage\MarkdownSources();

        Signal::send('cron', null, []);
        $this->assertTrue($sources->isMigrated());

        \Config::$values['plugin.markdown-support']['last_check'] = (string) (time() - 3601);
        Signal::send('cron', null, []);
        $this->assertFalse($sources->isMigrated());
    }

    /**
     * For example if the file could not be changed when the migration was complete
     */
    public function testRemainingCaseIsRemovedByCron(): void
    {
        $this->plugin->init();
        (new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();

        Signal::send('cron', null, []);

        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    /**
     * An earlier version was installed again for some time: it adds the case and saves entries
     * in its format, which have to stay readable until cron runs
     */
    public function testEntriesOfAnEarlierVersionAreReadableBeforeCron(): void
    {
        $this->plugin->init();
        (new \MarkdownSupport\Core\CorePatcher(INCLUDE_DIR))->patchFromFormattedText();
        FakeDatabase::$markdownEntries = [7 => '**a**'];
        $types = new \ReflectionProperty('ThreadEntryBody', 'types');
        $types->setValue(null, ['text', 'html']);
        Signal::clearHandlers();

        $plugin = new MarkdownPlugin();
        $plugin->init();
        $this->assertContains('markdown', $types->getValue());

        Signal::send('cron', null, []);
        Signal::clearHandlers();
        (new MarkdownPlugin())->init();
        $this->assertSame([7 => '**a**'], FakeDatabase::$sources);
        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    public function testCronChangesNothingBeforeTheMigration(): void
    {
        self::keepUnmigratedEntry();
        $this->plugin->init();
        FakeDatabase::$log = [];

        Signal::send('cron', null, []);

        $this->assertSame([], preg_grep('/thread_entry|markdown_source/', FakeDatabase::$log));
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    /**
     * The case is still needed for the entries that are left
     */
    public function testCaseStaysIfAnEntryCannotBeSaved(): void
    {
        FakeDatabase::$markdownEntries = [3 => '**a**'];
        FakeDatabase::$failPattern = '/^UPDATE/';

        self::captureLog(function (): void {
            $this->plugin->init();
        });

        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    public function testDialogForEditingContainsTheSource(): void
    {
        FakeDatabase::$sources = [5 => '**a** </textarea>'];
        $_SERVER['PATH_INFO'] = '/tickets/1/thread/5/edit';
        $level = ob_get_level();
        ob_start();

        $this->plugin->bootstrap();
        echo '<textarea name="body" class="large richtext">&lt;p&gt;a&lt;/p&gt;</textarea>';
        while (ob_get_level() > $level + 1) {
            ob_end_flush();
        }
        $output = ob_get_clean();

        $this->assertStringContainsString('**a** &lt;/textarea&gt;</textarea>', $output);
    }

    /**
     * @testWith ["/tickets/1/thread/6/edit"]
     *           ["/tickets/1/thread/5/previous"]
     */
    public function testOtherRequestsAreNotBuffered(string $path): void
    {
        FakeDatabase::$sources = [5 => '**a**'];
        $_SERVER['PATH_INFO'] = $path;
        $level = ob_get_level();

        $this->plugin->bootstrap();

        $this->assertSame($level, ob_get_level());
    }

    public function testSourcesOfDeletedEntriesAreRemovedByCron(): void
    {
        $this->plugin->init();
        Signal::send('cron', null, []);
        FakeDatabase::$log = [];

        // Not only when the entries are checked
        Signal::send('cron', null, []);

        $this->assertCount(1, preg_grep('/^DELETE s FROM ost_markdown_source/', FakeDatabase::$log));
    }

    public function testMarkdownInApiTicketsIsDetected(): void
    {
        $this->plugin->getConfig()->set('auto_convert_to_markdown', true);
        $this->plugin->init();
        $this->plugin->bootstrap();
        $vars = ['message' => new \TextThreadEntryBody('**a** & b')];

        Signal::send('ticket.create.before', null, $vars);
        Signal::send('threadentry.created', new FakeThreadEntry(3, 'M', '**a** &amp; b', 'text'));

        $this->assertSame(
            [3 => ['body' => '<p><strong>a</strong> &amp; b</p>', 'format' => 'html']],
            FakeDatabase::$updates
        );
        $this->assertSame([3 => '**a** & b'], FakeDatabase::$sources);
    }

    /**
     * @testWith [true, "<p><strong>a</strong></p>"]
     *           [false, "**a**"]
     */
    public function testSubmittedMarkdownIsConvertedIfOsTicketExpectsHtml(bool $richText, string $expected): void
    {
        \OsticketConfig::$richText = $richText;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['format' => ['1234567890abcd' => 'markdown'], '1234567890abcd' => '**a**'];

        $this->plugin->bootstrap();

        $this->assertSame($expected, $_POST['1234567890abcd']);
    }

    public function testEditorAndConfigurationAreTranslated(): void
    {
        \Plugin::$translations = require __DIR__ . '/../../i18n/de/LC_MESSAGES/markdown-support.mo.php';
        $this->plugin->bootstrap();

        ob_start();
        Signal::send('object.view', new Ticket(123, 'TEST-123'));
        $output = ob_get_clean();
        $errors = [];
        $settings = ['auto_convert_to_markdown' => true, 'enabled' => false];
        $saved = (new \MarkdownConfig())->pre_save($settings, $errors);

        $this->assertStringContainsString('"Preview":"Vorschau"', $output);
        $this->assertFalse($saved);
        $this->assertSame(
            \Plugin::$translations['Auto-convert requires Markdown Support to be enabled'],
            $errors['auto_convert_to_markdown']
        );
    }

    public function testAutoDetectionThresholdIsCached(): void
    {
        $this->plugin->bootstrap();

        $this->assertSame(10, ConfigCache::getInstance()->get('auto_detect_threshold'));
    }

    public function testFilesOfEarlierVersionsAreRemoved(): void
    {
        $file = dirname(INCLUDE_DIR) . '/api/markdown-preview.php';
        file_put_contents($file, '<?php');

        $this->plugin->init();

        $this->assertFileDoesNotExist($file);
    }

    /**
     * New entries are HTML and do not need the change
     */
    public function testEditorIsOfferedEvenIfOsTicketCannotBeChanged(): void
    {
        file_put_contents(INCLUDE_DIR . 'class.thread.php', "<?php\n// different\n");
        self::keepUnmigratedEntry();

        $log = self::captureLog(function (): void {
            $this->plugin->bootstrap();
        });

        $this->assertStringContainsString('pattern not found', $log);
        $this->assertNotEmpty(Signal::getHandlers('object.view'));
        $this->assertNotEmpty(Signal::getHandlers('threadentry.created'));
    }

    public function testPreviewIsAvailableForAgentsAndClients(): void
    {
        $this->plugin->bootstrap();

        $this->assertCount(1, Signal::getHandlers('ajax.scp'));
        $this->assertCount(1, Signal::getHandlers('ajax.client'));
    }

    public function testDeletingThePluginRestoresOsTicket(): void
    {
        self::keepUnmigratedEntry();
        $this->plugin->init();

        Signal::send('model.deleted', $this->plugin);

        $this->assertSame(
            ['UPDATE ost_thread_entry SET format = "text" WHERE format = "markdown"'],
            FakeDatabase::$queries
        );
        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents(INCLUDE_DIR . 'class.thread.php'));
        $this->assertNull(FakeDatabase::$sources);
        $this->assertSame([], \Config::$values);
    }

    public function testOsTicketStaysPatchedIfEntriesCannotBeConverted(): void
    {
        self::keepUnmigratedEntry();
        $this->plugin->init();
        FakeDatabase::$fail = true;

        $log = self::captureLog(function (): void {
            Signal::send('model.deleted', $this->plugin);
        });

        $this->assertStringContainsString('Failed to convert Markdown entries', $log);
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
        $this->assertNotNull(FakeDatabase::$sources);
    }

    public function testDeletingOtherObjectsChangesNothing(): void
    {
        FakeDatabase::$queries = [];
        $this->plugin->init();
        $other = new class extends \Plugin {
            public function getId()
            {
                return 8;
            }
        };

        Signal::send('model.deleted', $other);
        Signal::send('model.deleted', new Ticket(7));

        $this->assertSame([], FakeDatabase::$queries);
        $this->assertNotNull(FakeDatabase::$sources);
    }

    /**
     * Test 13: Bootstrap only proceeds if plugin is enabled
     */
    public function testBootstrapChecksEnabledStatus(): void
    {
        // Disable plugin
        $this->plugin->getConfig()->set('enabled', false);

        // Bootstrap should not register signals
        $this->plugin->bootstrap();

        $handlers = Signal::getHandlers('object.view');
        $this->assertEmpty($handlers, 'No handlers should be registered when plugin is disabled');
    }

    /**
     * Test 14: Asset injection includes version parameter for cache busting
     */
    public function testAssetInjectionIncludesVersionParameter(): void
    {
        $this->plugin->getConfig()->set('installed_version', '1.2.3');
        $this->plugin->bootstrap();

        $ticket = new Ticket(123, 'TEST-123');

        ob_start();
        Signal::send('object.view', $ticket);
        $output = ob_get_clean();

        $this->assertStringContainsString(
            '?v=1.2.3',
            $output,
            'Version parameter should be included for cache busting'
        );
    }

    /**
     * Test 15: Asset injection properly escapes HTML
     */
    public function testAssetInjectionEscapesHtml(): void
    {
        $this->plugin->bootstrap();

        $ticket = new Ticket(123, 'TEST-123');

        ob_start();
        Signal::send('object.view', $ticket);
        $output = ob_get_clean();

        // Verify HTML is properly escaped (no unescaped quotes)
        $this->assertStringContainsString('<link rel="stylesheet"', $output);
        $this->assertStringContainsString('<script defer src=', $output);

        // Should not contain unescaped special characters that could break HTML
        $this->assertStringNotContainsString(
            '"><script>',
            $output,
            'Output should not be vulnerable to XSS via attribute injection'
        );
    }

    /**
     * Test 16: GetPluginUrl returns correct plugin path
     */
    public function testGetPluginUrlReturnsCorrectPath(): void
    {
        // osTicket allows any folder name
        $folder = basename(dirname(__DIR__, 2));

        $this->assertSame('/include/plugins/' . $folder, $this->plugin->getPluginUrl());
    }

    /**
     * @runInSeparateProcess
     * @testWith [true, "true"]
     *           [false, "false"]
     */
    public function testAgentsGetCompactEditorsOnlyWithRichText(bool $richText, string $expected): void
    {
        define('OSTSCPINC', true);
        \OsticketConfig::$richText = $richText;
        $this->plugin->bootstrap();

        ob_start();
        Signal::send('object.view', new Ticket(123, 'TEST-123'));

        $this->assertStringContainsString('"compactEditors":' . $expected, ob_get_clean());
    }

    /**
     * Test 19: Multiple bootstrap calls don't cause errors
     */
    public function testMultipleBootstrapCallsDontCauseErrors(): void
    {
        // Call bootstrap multiple times
        $this->plugin->bootstrap();
        $this->plugin->bootstrap();
        $this->plugin->bootstrap();

        // Should not crash, should handle gracefully
        $this->assertTrue(true);
    }

    /**
     * Test 20: Plugin lifecycle - enable, bootstrap
     */
    public function testPluginLifecycle(): void
    {
        // Enable
        $enableResult = $this->plugin->enable();
        $this->assertTrue($enableResult === true || is_array($enableResult));

        // Bootstrap
        $this->plugin->bootstrap();

        // Verify plugin is active
        $this->assertNotEmpty(Signal::getHandlers('object.view'));
    }

    /**
     * Test 21: Config object is accessible
     */
    public function testConfigObjectIsAccessible(): void
    {
        $config = $this->plugin->getConfig();

        $this->assertNotNull($config);
        $this->assertTrue(method_exists($config, 'get'));
        $this->assertTrue(method_exists($config, 'set'));
    }

    /**
     * Test 22: Config default values
     */
    public function testConfigDefaultValues(): void
    {
        $config = $this->plugin->getConfig();

        $this->assertTrue($config->get('enabled'), 'Plugin should be enabled by default');
        $this->assertFalse(
            $config->get('auto_convert_to_markdown'),
            'Auto-convert should be disabled by default'
        );
    }

    /**
     * Test 23: Plugin name is correct
     */
    public function testPluginNameIsCorrect(): void
    {
        $name = $this->plugin->getName();

        $this->assertSame('Markdown Support', $name);
    }

    /**
     * Test 24: ConfigCache is populated after bootstrap
     */
    public function testConfigCacheIsPopulatedAfterBootstrap(): void
    {
        $this->plugin->bootstrap();

        $cache = ConfigCache::getInstance();

        $this->assertNotNull($cache->get('default_format'));
    }

    /**
     * An entry of an earlier version that another request is migrating
     */
    private static function keepUnmigratedEntry(): void
    {
        FakeDatabase::$markdownEntries = [99 => 'old'];
        FakeDatabase::$locked = true;
    }

    private static function installedPluginFile(): string
    {
        return INCLUDE_DIR . 'plugins/' . basename(dirname(__DIR__, 2)) . '/plugin.php';
    }

    private static function installVersion(string $version): void
    {
        $file = self::installedPluginFile();
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file));
        }
        file_put_contents($file, '<?php return ' . var_export(['version' => $version], true) . ';');
    }

    private static function captureLog(callable $code): string
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', $file);
        try {
            $code();
            return (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }
    }
}
