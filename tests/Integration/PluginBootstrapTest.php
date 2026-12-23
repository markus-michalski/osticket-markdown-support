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
        FakeDatabase::$fail = false;
        if (is_file(self::installedPluginFile())) {
            unlink(self::installedPluginFile());
        }
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);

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
     * Test 4: Bootstrap adds 'markdown' to ThreadEntryBody::$types via Reflection
     */
    public function testBootstrapAddsMarkdownToTypes(): void
    {
        // Verify 'markdown' is not in types initially
        $reflection = new ReflectionClass('ThreadEntryBody');
        $types_prop = $reflection->getProperty('types');
        $types_prop->setAccessible(true);
        $initialTypes = $types_prop->getValue();

        $this->assertNotContains('markdown', $initialTypes);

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
     * Test 6: Bootstrap loads MarkdownThreadEntryBody class
     */
    public function testBootstrapLoadsMarkdownBodyClass(): void
    {
        $this->plugin->bootstrap();

        $this->assertTrue(class_exists('MarkdownThreadEntryBody'));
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
        $this->assertStringContainsString('markdown-editor.css', $output,
            'CSS should be injected on ticket view');
        $this->assertStringContainsString('markdown-editor.js', $output,
            'JavaScript should be injected on ticket view');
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

        $this->assertTrue($result === true || is_array($result) && empty($result),
            'Enable should return true or empty errors array');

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
    public function testDisabledPluginKeepsMarkdownEntriesReadable(): void
    {
        $this->plugin->init();

        $this->assertContains('markdown', ThreadEntryBody::$types);
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
        foreach (['ajax.scp', 'ajax.client', 'object.view'] as $signal) {
            $this->assertEmpty(Signal::getHandlers($signal), $signal);
        }
    }

    public function testEditedEntryKeepsItsSourceWhileThePluginIsDisabled(): void
    {
        FakeDatabase::$updates = [];
        $_POST = ['body' => '**a**'];
        $this->plugin->init();

        Signal::send('threadentry.created', new FakeThreadEntry(3, 'N', '<p><strong>a</strong></p>', 'markdown'));
        $_POST = [];

        $this->assertSame([3 => ['body' => '**a**']], FakeDatabase::$updates);
    }

    public function testMarkdownInApiTicketsIsDetected(): void
    {
        FakeDatabase::$updates = [];
        $this->plugin->getConfig()->set('auto_convert_to_markdown', true);
        $this->plugin->init();
        $this->plugin->bootstrap();
        $vars = ['message' => new \TextThreadEntryBody('**a** & b')];

        Signal::send('ticket.create.before', null, $vars);
        Signal::send('threadentry.created', new FakeThreadEntry(3, 'M', '**a** &amp; b', 'text'));

        $this->assertSame([3 => ['format' => 'markdown', 'body' => '**a** & b']], FakeDatabase::$updates);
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

    public function testTicketFormHandlerUsesTheSameThreshold(): void
    {
        $handler = new \TicketFormatHandler(['auto_detect_markdown' => true]);

        $this->plugin->bootstrap();

        $this->assertSame(10, ConfigCache::getInstance()->get('auto_detect_threshold'));
        $this->assertSame('html', $handler->determineFormat(['message' => 'an *italic* word']));
    }

    public function testFilesOfEarlierVersionsAreRemoved(): void
    {
        $file = dirname(INCLUDE_DIR) . '/api/markdown-preview.php';
        file_put_contents($file, '<?php');

        $this->plugin->init();

        $this->assertFileDoesNotExist($file);
    }

    public function testEditorIsNotOfferedIfOsTicketCannotShowMarkdown(): void
    {
        file_put_contents(INCLUDE_DIR . 'class.thread.php', "<?php\n// different\n");

        $this->plugin->bootstrap();

        $this->assertEmpty(Signal::getHandlers('object.view'));
        $this->assertEmpty(Signal::getHandlers('threadentry.created'));
    }

    public function testPreviewIsAvailableForAgentsAndClients(): void
    {
        $this->plugin->bootstrap();

        $this->assertCount(1, Signal::getHandlers('ajax.scp'));
        $this->assertCount(1, Signal::getHandlers('ajax.client'));
    }

    public function testDeletingThePluginRestoresOsTicket(): void
    {
        FakeDatabase::$queries = [];
        $this->plugin->init();

        Signal::send('model.deleted', $this->plugin);

        $this->assertSame(
            ['UPDATE ost_thread_entry SET format = "text" WHERE format = "markdown"'],
            FakeDatabase::$queries
        );
        $this->assertSame(TemporaryOsTicket::THREAD_CLASS, file_get_contents(INCLUDE_DIR . 'class.thread.php'));
    }

    public function testOsTicketStaysPatchedIfEntriesCannotBeConverted(): void
    {
        $this->plugin->init();
        FakeDatabase::$fail = true;

        $log = self::captureLog(function (): void {
            Signal::send('model.deleted', $this->plugin);
        });

        $this->assertStringContainsString('Failed to convert Markdown entries', $log);
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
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
        $this->assertStringContainsString("case 'markdown':", file_get_contents(INCLUDE_DIR . 'class.thread.php'));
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

        $this->assertStringContainsString('?v=1.2.3', $output,
            'Version parameter should be included for cache busting');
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
        $this->assertStringNotContainsString('"><script>', $output,
            'Output should not be vulnerable to XSS via attribute injection');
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
     * Test 18: Bootstrap loads all dependencies
     */
    public function testBootstrapLoadsAllDependencies(): void
    {
        $this->plugin->bootstrap();

        // Verify MarkdownThreadEntryBody class is available
        $this->assertTrue(class_exists('MarkdownThreadEntryBody'));

        // Verify Parsedown is available
        $this->assertTrue(class_exists('Parsedown'));

        // Verify 'markdown' type was added
        $reflection = new ReflectionClass('ThreadEntryBody');
        $types_prop = $reflection->getProperty('types');
        $types_prop->setAccessible(true);
        $types = $types_prop->getValue();

        $this->assertContains('markdown', $types);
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
        $this->assertTrue(class_exists('MarkdownThreadEntryBody'));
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
        $this->assertFalse($config->get('auto_convert_to_markdown'),
            'Auto-convert should be disabled by default');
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

        $this->assertTrue($cache->isPopulated());
        $this->assertNotNull($cache->get('default_format'));
    }

    /**
     * Test 25: Legacy getCachedConfig returns cached config
     */
    public function testLegacyGetCachedConfigReturnsCache(): void
    {
        $this->plugin->bootstrap();

        $config = MarkdownPlugin::getCachedConfig();

        $this->assertIsArray($config);
        $this->assertArrayHasKey('default_format', $config);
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
