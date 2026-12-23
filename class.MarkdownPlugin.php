<?php

/**
 * Markdown Support Plugin for osTicket 1.18.0–1.18.5
 *
 * Adds Markdown formatting support for ticket threads using a reflection-based
 * approach that doesn't require core file modifications.
 *
 * Features:
 * - Markdown-to-HTML rendering with Parsedown
 * - 2-layer XSS protection (Parsedown SafeMode + Format::safe_html())
 * - Email/PDF export support
 * - Search indexing support
 * - No core file modifications needed (except one minimal patch)
 *
 * Architecture:
 * - ConfigCache: Singleton for config caching (solves Signal callback issue)
 * - CorePatcher: Handles Reflection and core file patching
 * - AssetInjector: CSS/JS injection into pages
 * - LegacyFiles: Removes files and rules of earlier versions
 * - PreviewController: Live preview in osTicket's ajax.php
 * - ThreadEntryHandler: Signal handlers for thread entries
 */

// Only include osTicket classes if they exist (not in test environment)
if (defined('INCLUDE_DIR') && file_exists(INCLUDE_DIR . 'class.plugin.php')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

// Load the service classes. This file, config.php and the files used by the fallback have to
// work with PHP 7.4 (checked in CI): older PHP versions get a message, not a fatal error.
if (MarkdownConfig::getMissingRequirement() === null) {
    require_once __DIR__ . '/vendor/autoload.php';
}

use MarkdownSupport\Config\ConfigCache;
use MarkdownSupport\Core\CorePatcher;
use MarkdownSupport\Asset\AssetInjector;
use MarkdownSupport\Asset\LegacyFiles;
use MarkdownSupport\Signal\ThreadEntryHandler;
use MarkdownSupport\Http\MarkdownPostProcessor;
use MarkdownSupport\Http\PreviewController;

/**
 * Main plugin class
 *
 * Coordinates all plugin components and handles osTicket lifecycle events.
 * Uses dependency injection pattern for better testability.
 */
class MarkdownPlugin extends Plugin
{
    /** @var string Configuration class name */
    public $config_class = 'MarkdownConfig';

    /** @var CorePatcher|null Core patcher instance */
    private ?CorePatcher $corePatcher = null;

    /** @var AssetInjector|null Asset injector instance */
    private ?AssetInjector $assetInjector = null;

    /** @var ThreadEntryHandler|null Thread entry handler instance */
    private ?ThreadEntryHandler $threadEntryHandler = null;

    /** @var MarkdownPostProcessor|null POST pre-processor for email fix */
    private ?MarkdownPostProcessor $postProcessor = null;

    /** @var bool|null Whether osTicket can show Markdown entries; null before the check */
    private ?bool $markdownAvailable = null;

    /** @var string[] Files of earlier versions that could not be cleaned up */
    private array $remainingLegacyFiles = [];

    /**
     * Only one instance of this plugin makes sense
     */
    public function isSingleton(): bool
    {
        return true;
    }

    /**
     * Called by osTicket on each request, even if the plugin is disabled
     *
     * Existing Markdown entries have to stay readable in that case.
     */
    public function init(): void
    {
        $this->prepareCore();

        Signal::connect('model.deleted', [$this, 'onModelDeleted'], 'Plugin');

        if (self::hasDependencies()) {
            Signal::connect('threadentry.created', [$this->threadEntryHandler, 'keepSourceOfEditedEntry']);
        }
    }

    /**
     * Bootstrap plugin - called when osTicket initializes an active instance
     */
    public function bootstrap(): void
    {
        // Not logged by init(), which also runs if the plugin is disabled
        if (!self::hasDependencies()) {
            error_log('[Markdown-Support] ' . (MarkdownConfig::getMissingRequirement() === 'php'
                ? 'PHP 8.2 or newer is required, this is PHP ' . PHP_VERSION . '. '
                : 'vendor/autoload.php not found. Run `composer install --no-dev` in the plugin folder. ')
                . 'The plugin stays inactive.');
            return;
        }

        $this->prepareCore();
        $this->populateConfigCache();
        $this->checkVersion();

        // Without support in osTicket, new Markdown entries could not be opened
        if (!$this->isEnabled() || !$this->markdownAvailable) {
            return;
        }

        $this->preprocessMarkdownPost();
        $this->registerSignalHandlers();
        $this->setupAssetInjection();
    }

    /**
     * Enable osTicket to show Markdown entries and clean up after earlier versions
     */
    private function prepareCore(): void
    {
        if ($this->markdownAvailable !== null) {
            return;
        }

        if (self::hasDependencies()) {
            $this->initializeServices();
            $this->remainingLegacyFiles = (new LegacyFiles(__DIR__, dirname($this->getIncludeDir())))->remove();
        } else {
            // Existing Markdown entries could not be opened without the core patch
            require_once __DIR__ . '/src/File/AtomicFile.php';
            require_once __DIR__ . '/src/Core/CorePatcher.php';
            $this->corePatcher = new CorePatcher($this->getIncludeDir());
        }

        $this->markdownAvailable = $this->extendCoreClasses();
    }

    /**
     * Whether the service classes and Parsedown can be used
     */
    private static function hasDependencies(): bool
    {
        return MarkdownConfig::getMissingRequirement() === null;
    }

    private function getIncludeDir(): string
    {
        return defined('INCLUDE_DIR') ? rtrim(INCLUDE_DIR, '/') : __DIR__ . '/mocks';
    }

    /**
     * Initialize service instances
     */
    private function initializeServices(): void
    {
        $pluginUrl = $this->getPluginUrl();

        $this->corePatcher = new CorePatcher($this->getIncludeDir());
        // osTicket loads its own configuration after the plugins
        $isRichTextEnabled = static function (): bool {
            return !class_exists('OsticketConfig') || (bool) (new \OsticketConfig())->isRichTextEnabled();
        };
        $this->assetInjector = new AssetInjector(
            $pluginUrl,
            ConfigCache::getInstance(),
            static function (string $text): string {
                [$translate] = \MarkdownConfig::translate();
                return (string) $translate($text);
            },
            $isRichTextEnabled
        );
        $this->postProcessor = new MarkdownPostProcessor($isRichTextEnabled);
        $this->threadEntryHandler = new ThreadEntryHandler(
            ConfigCache::getInstance(),
            $this->createMarkdownDetector(),
            $this->postProcessor
        );
    }

    /**
     * Populate config cache for Signal callbacks
     *
     * Signal callbacks receive new plugin instances without proper config.
     * We cache config values statically to work around this osTicket limitation.
     */
    private function populateConfigCache(): void
    {
        $config = $this->getConfig();

        ConfigCache::getInstance()->populate([
            'default_format' => $config->get('default_format') ?? 'markdown',
            'allow_format_switch' => $config->get('allow_format_switch') ?? true,
            'show_toolbar' => $config->get('show_toolbar') ?? true,
            'installed_version' => $config->get('installed_version') ?? '',
            'auto_convert_to_markdown' => $config->get('auto_convert_to_markdown') ?? false,
            'auto_detect_threshold' => \MarkdownDetector::DEFAULT_THRESHOLD,
        ]);
    }

    /**
     * Check if plugin is enabled
     */
    private function isEnabled(): bool
    {
        return (bool) $this->getConfig()->get('enabled');
    }

    /**
     * Extend core osTicket classes
     *
     * @return bool True if osTicket can show Markdown entries
     */
    private function extendCoreClasses(): bool
    {
        // Add 'markdown' to ThreadEntryBody::$types via Reflection
        $extended = $this->corePatcher->extendThreadEntryTypes();

        // Load MarkdownThreadEntryBody class
        $this->registerMarkdownBodyClass();

        // Patch class.thread.php for fromFormattedText() support
        return $this->corePatcher->patchFromFormattedText()
            && $extended
            && class_exists('MarkdownThreadEntryBody');
    }

    /**
     * Register Signal handlers
     */
    private function registerSignalHandlers(): void
    {
        // Asset injection when viewing tickets
        Signal::connect('object.view', [$this, 'onObjectView']);

        // Source and format of messages from API requests
        Signal::connect('ticket.create.before', [$this, 'onTicketCreateBefore']);

        // Format correction after thread entry creation
        Signal::connect('threadentry.created', [$this, 'onThreadEntryCreated']);

        // Live preview for agents and clients
        Signal::connect('ajax.scp', static function ($dispatcher): void {
            self::addPreviewRoute($dispatcher, 'forAgent');
        });
        Signal::connect('ajax.client', static function ($dispatcher): void {
            self::addPreviewRoute($dispatcher, 'forClient');
        });
    }

    private static function addPreviewRoute(object $dispatcher, string $method): void
    {
        $dispatcher->append(url_post('^/' . PreviewController::ROUTE . '$', [new PreviewController(), $method]));
    }

    /**
     * Setup asset injection via output buffering
     */
    private function setupAssetInjection(): void
    {
        // Skip AJAX requests
        if ($this->assetInjector->isAjaxRequest()) {
            return;
        }

        // Only inject on editor pages
        if ($this->assetInjector->isEditorPage()) {
            ob_start([$this->assetInjector, 'injectAssetsIntoOutput']);
        }
    }

    /**
     * Pre-process Markdown POST data for correct email rendering.
     *
     * Converts Markdown to HTML in $_POST so emails contain rendered HTML.
     * A shutdown function restores the original Markdown in the database
     * after the entire request (including email sending) is complete.
     */
    private function preprocessMarkdownPost(): void
    {
        $this->postProcessor->preProcess();
    }

    /**
     * Store the current version, which is part of the asset URLs
     */
    private function checkVersion(): void
    {
        $pluginFile = $this->getPluginPhpPath();

        if (!file_exists($pluginFile)) {
            return;
        }

        $pluginInfo = include($pluginFile);
        $currentVersion = $pluginInfo['version'] ?? '0.0.0';
        $installedVersion = $this->getConfig()->get('installed_version') ?? '';

        if (!$installedVersion || version_compare($installedVersion, $currentVersion, '<')) {
            $this->getConfig()->set('installed_version', $currentVersion);

            foreach ($this->remainingLegacyFiles as $file) {
                error_log('[Markdown-Support] Cannot clean up, please check the upgrade notes in README.md: ' . $file);
            }
        }
    }

    /**
     * Register MarkdownThreadEntryBody class
     */
    private function registerMarkdownBodyClass(): void
    {
        $bodyFile = __DIR__ . (self::hasDependencies() ? '/markdown-body.php' : '/markdown-body-fallback.php');

        if (!file_exists($bodyFile)) {
            error_log('[Markdown-Support] Warning: ' . basename($bodyFile) . ' not found');
            return;
        }

        require_once $bodyFile;
    }

    /**
     * Create MarkdownDetector instance for auto-detection
     */
    private function createMarkdownDetector(): ?object
    {
        $detectorFile = __DIR__ . '/MarkdownDetector.php';

        if (!file_exists($detectorFile)) {
            return null;
        }

        require_once $detectorFile;

        if (!class_exists('MarkdownDetector')) {
            return null;
        }

        return new \MarkdownDetector();
    }

    /**
     * Get path to plugin.php
     */
    private function getPluginPhpPath(): string
    {
        if (defined('INCLUDE_DIR')) {
            return INCLUDE_DIR . 'plugins/' . basename(__DIR__) . '/plugin.php';
        }

        return __DIR__ . '/plugin.php';
    }

    /**
     * Get plugin base URL
     */
    public function getPluginUrl(): string
    {
        $pluginDir = basename(__DIR__);
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : '/';

        return $rootPath . 'include/plugins/' . $pluginDir;
    }

    // =========================================================================
    // Plugin Lifecycle Methods (called by osTicket)
    // =========================================================================

    /**
     * Called when plugin is enabled in admin panel
     */
    public function enable()
    {
        $errors = [];

        // Auto-create instance for singleton plugin
        if ($this->isSingleton() && $this->getNumInstances() === 0) {
            $vars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance',
            ];

            if (!$this->addInstance($vars, $errors)) {
                error_log(sprintf(
                    '[Markdown-Support] Failed to auto-create instance: %s',
                    json_encode($errors)
                ));
                return $errors;
            }
        }

        // Save current version
        $pluginFile = $this->getPluginPhpPath();
        if (file_exists($pluginFile)) {
            $pluginInfo = include($pluginFile);
            $this->getConfig()->set('installed_version', $pluginInfo['version'] ?? '1.0.0');
        }

        return empty($errors) ? true : $errors;
    }

    /**
     * Clean up when this plugin is deleted in the admin panel
     *
     * osTicket does not call uninstall methods of the plugin class then.
     * Markdown entries become text entries, because osTicket cannot open them
     * without the plugin. Their content stays the same.
     *
     * @param object $model The deleted plugin
     */
    public function onModelDeleted($model): void
    {
        if (!($model instanceof Plugin) || (int) $model->getId() !== (int) $this->getId()) {
            return;
        }

        $sql = 'UPDATE ' . THREAD_ENTRY_TABLE
            . ' SET format = ' . db_input('text')
            . ' WHERE format = ' . db_input('markdown');

        if (!db_query($sql)) {
            error_log('[Markdown-Support] Failed to convert Markdown entries to text entries');
            return;
        }

        $this->corePatcher->removePatch();
    }

    // =========================================================================
    // Signal Handlers
    // =========================================================================

    /**
     * Signal handler for object.view
     *
     * Injects Markdown editor assets when viewing tickets.
     *
     * @param object $object The object being viewed (Ticket, Task, etc.)
     */
    public function onObjectView($object): void
    {
        if (!($object instanceof Ticket)) {
            return;
        }

        $this->assetInjector->injectAssets();
    }

    /**
     * Signal handler for ticket.create.before
     *
     * @param mixed $object Always null
     * @param mixed $vars Ticket data
     */
    public function onTicketCreateBefore($object, $vars): void
    {
        $this->threadEntryHandler->onTicketCreateBefore($object, $vars);
    }

    /**
     * Signal handler for threadentry.created
     *
     * Delegates to ThreadEntryHandler for format detection and correction.
     *
     * @param object $entry The created thread entry
     */
    public function onThreadEntryCreated($entry): void
    {
        $this->threadEntryHandler->onThreadEntryCreated($entry);
    }

    // =========================================================================
    // Backward Compatibility
    // =========================================================================

    /**
     * Debug logging function (deprecated)
     *
     * @deprecated Debug logging has been removed from production code
     */
    public static function debugLog(string $message, string $level = 'DEBUG', array $context = []): void
    {
        // No-op: Kept for backward compatibility
    }

    /**
     * Legacy static config cache access
     *
     * @deprecated Use ConfigCache::getInstance() instead
     */
    public static function getCachedConfig(): array
    {
        return ConfigCache::getInstance()->all();
    }
}
